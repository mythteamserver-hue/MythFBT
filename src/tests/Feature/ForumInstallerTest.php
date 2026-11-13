<?php

namespace Tests\Feature;

use App\Services\Forum\ForumInstaller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ForumInstallerTest extends TestCase
{
    use RefreshDatabase;

    public function test_installer_is_disabled_for_marketplace_and_locks_after_creating_one_admin(): void
    {
        $this->get('/install')->assertNotFound();
        $installer = app(ForumInstaller::class);
        $this->assertFalse($installer->pending());
        $token = Str::random(64);
        config(['forum-install.standalone' => true, 'forum-install.token' => $token]);
        $this->assertTrue($installer->pending());
        $data = ['install_token' => $token, 'name' => '測試管理員', 'email' => 'installer@example.test', 'password' => Str::random(24)];
        try {
            $installer->complete(['install_token' => Str::random(64)] + $data);
            $this->fail('Invalid token was accepted');
        } catch (ValidationException) {
            $this->assertDatabaseCount('admins', 0);
        }

        $installer->complete($data);
        $this->assertFalse($installer->pending());
        $this->assertDatabaseHas('admins', ['email' => $data['email'], 'role' => 'super_admin']);
        $this->assertDatabaseCount('forum_boards', 10);
        $this->expectException(NotFoundHttpException::class);
        $installer->complete($data);
    }
}
