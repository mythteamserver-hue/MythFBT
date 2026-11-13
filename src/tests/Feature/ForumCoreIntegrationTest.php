<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use B2BMarket\ForumCore\Identity\ForumRole;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumCoreIntegrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_has_no_forum_actor(): void
    {
        $identity = $this->app->make(ForumIdentity::class);

        $this->assertNull($identity->member());
        $this->assertNull($identity->administrator());
    }

    public function test_member_and_administrator_with_the_same_id_own_only_their_respective_content(): void
    {
        $member = $this->member();
        $admin = $this->admin('super_admin', id: $member->getKey());
        $this->assertSame($member->getKey(), $admin->getKey());

        $this->actingAs($member, 'web');
        $this->actingAs($admin, 'admin');

        $identity = $this->app->make(ForumIdentity::class);
        $memberActor = $identity->member();
        $adminActor = $identity->administrator();
        $memberId = $member->getKey();
        $adminId = $admin->getKey();

        $this->assertSame(ForumRole::Member, $memberActor->role);
        $this->assertSame(ForumRole::SuperAdmin, $adminActor->role);
        $this->assertTrue($memberActor->owns($memberId, null));
        $this->assertFalse($memberActor->owns(null, $adminId));
        $this->assertFalse($memberActor->owns($memberId + 1, null));
        $this->assertFalse($memberActor->owns($memberId, $adminId));
        $this->assertTrue($adminActor->owns(null, $adminId));
        $this->assertFalse($adminActor->owns($memberId, null));
        $this->assertFalse($adminActor->owns(null, $adminId + 1));
        $this->assertFalse($adminActor->owns($memberId, $adminId));
    }

    public function test_inactive_accounts_cannot_act_in_the_forum(): void
    {
        $this->actingAs($this->member('suspended'), 'web');
        $this->actingAs($this->admin('super_admin', 'suspended'), 'admin');

        $identity = $this->app->make(ForumIdentity::class);

        $this->assertNull($identity->member());
        $this->assertNull($identity->administrator());
    }

    public function test_admin_guard_maps_only_recognized_roles_without_creating_a_member_actor(): void
    {
        $identity = $this->app->make(ForumIdentity::class);
        $admin = $this->admin('moderator');
        $this->actingAs($admin, 'admin');

        $this->assertNull($identity->member());
        $this->assertSame(ForumRole::Moderator, $identity->administrator()->role);

        $admin->update(['role' => 'admin']);
        $this->assertSame(ForumRole::Admin, $identity->administrator()->role);

        $admin->update(['role' => 'unrecognized']);
        $this->assertNull($identity->administrator());
    }

    private function member(string $status = 'active'): User
    {
        return User::query()->create([
            'name' => '論壇測試會員',
            'email' => 'forum-member@example.test',
            'password' => Str::random(32),
            'status' => $status,
        ]);
    }

    private function admin(string $role, string $status = 'active', ?int $id = null): Admin
    {
        $admin = new Admin([
            'name' => '論壇測試管理員',
            'email' => 'forum-admin@example.test',
            'password' => Str::random(32),
            'role' => $role,
            'status' => $status,
        ]);
        if ($id !== null) {
            $admin->setAttribute($admin->getKeyName(), $id);
        }
        $admin->save();

        return $admin;
    }
}
