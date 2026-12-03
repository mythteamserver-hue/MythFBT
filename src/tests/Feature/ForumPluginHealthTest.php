<?php

namespace Tests\Feature;

use App\Models\Admin;
use B2BMarket\ForumCore\Plugins\PluginHealth;
use B2BMarket\ForumCore\Plugins\PluginHealthCheck;
use B2BMarket\ForumCore\Plugins\PluginManifest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumPluginHealthTest extends TestCase
{
    use RefreshDatabase;

    public function beforeRefreshingDatabase(): void
    {
        if (env('FORUM_P1_PG_TEST')) {
            $this->assertSame('pgsql', DB::getDriverName());
            $this->assertSame('b2bmarket_p1_test_20261126', DB::connection()->getDatabaseName());
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['forum.plugins' => [HealthySdkPlugin::class]]);
        DB::table('forum_plugins')->insert(['id' => 'test/health', 'version' => '1.0.0', 'enabled' => true, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_plugin_checks_run_in_a_bounded_child_process_and_store_a_snapshot(): void
    {
        $this->assertArrayHasKey('forum:plugins:check', Artisan::all());
        Process::preventStrayProcesses();
        Process::fake(['*' => Process::result(output: json_encode(['status' => 'pass', 'detail' => '服務可用']))]);
        $this->artisan('forum:plugins:check')->assertSuccessful();
        $this->assertDatabaseHas('forum_plugin_health', ['plugin_id' => 'test/health', 'status' => 'pass', 'detail' => '服務可用']);
        Process::assertRan(fn ($process) => is_array($process->command) && $process->command[2] === 'forum:plugin-probe' && $process->timeout === 8);
    }

    public function test_dashboard_reads_health_snapshots_without_executing_plugin_checks(): void
    {
        config(['forum-dashboard.snapshot_store' => 'array']);
        Process::preventStrayProcesses();
        $admin = Admin::create(['name' => '健康狀態測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => 'super_admin', 'status' => 'active']);
        $response = $this->actingAs($admin, 'admin')->get('/admin/dashboard')->assertOk();
        $system = $response->viewData('system');
        $this->assertArrayHasKey('health', $system['plugins']['items'][0]);
        $this->assertSame('unknown', $system['plugins']['items'][0]['health']['status']);
        Process::assertNothingRan();
    }

    public function test_settings_changes_and_stale_timestamps_invalidate_old_healthy_snapshots(): void
    {
        $health = app(PluginHealth::class);
        Process::fake(['*' => Process::result(output: '{"status":"pass","detail":"正常"}')]);
        $this->artisan('forum:plugins:check')->assertSuccessful();
        $states = DB::table('forum_plugins')->get()->keyBy('id');
        $this->assertSame('pass', $health->snapshot($states)['test/health']['status']);
        DB::table('forum_plugin_health')->update(['checked_at' => now()->subHours(3)]);
        $this->assertSame('unknown', $health->snapshot($states)['test/health']['status']);
        DB::table('forum_plugin_health')->update(['checked_at' => now()]);
        DB::table('forum_plugins')->update(['settings' => '{"changed":true}']);
        $this->assertSame('unknown', $health->snapshot(DB::table('forum_plugins')->get()->keyBy('id'))['test/health']['status']);
    }

    public function test_failed_or_invalid_probes_never_become_healthy_or_expose_raw_process_output(): void
    {
        Process::fake(['*' => Process::result(output: 'private-credential-from-plugin', exitCode: 1)]);
        $this->artisan('forum:plugins:check')->assertFailed();
        $row = DB::table('forum_plugin_health')->sole();
        $this->assertSame('fail', $row->status);
        $this->assertStringNotContainsString('private-credential', $row->detail);
    }

    public function test_probe_command_uses_plugin_interface_and_returns_only_valid_json(): void
    {
        Artisan::call('forum:plugin-probe', ['plugin' => 'test/health']);
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('pass', $result['status']);
        DB::table('forum_plugins')->update(['enabled' => false]);
        Artisan::call('forum:plugin-probe', ['plugin' => 'test/health']);
        $this->assertSame('unknown', json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['status']);
    }

    public function test_results_are_discarded_if_plugin_configuration_changes_during_the_probe(): void
    {
        Process::fake(function () {
            DB::table('forum_plugins')->update(['settings' => '{"new":true}']);

            return Process::result(output: '{"status":"pass","detail":"舊設定結果"}');
        });
        $this->artisan('forum:plugins:check')->assertSuccessful();
        $this->assertDatabaseCount('forum_plugin_health', 0);
    }
}

class HealthySdkPlugin implements PluginHealthCheck
{
    public function manifest(): PluginManifest
    {
        return new PluginManifest('test/health', '1.0.0', '^0.1');
    }

    public function health(array $settings): array
    {
        return ['status' => 'pass', 'detail' => '服務可用'];
    }
}
