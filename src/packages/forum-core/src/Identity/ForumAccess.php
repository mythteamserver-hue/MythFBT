<?php

namespace B2BMarket\ForumCore\Identity;

use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Plugins\AdultVerificationProvider;
use B2BMarket\ForumCore\Plugins\AdultVerificationResult;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use Illuminate\Http\Request;

final readonly class ForumAccess
{
    public function __construct(private ForumIdentity $identity, private Request $request, private PluginRegistry $plugins) {}

    public function member(): ?ForumActor
    {
        return $this->identity->member();
    }

    public function requireMember(): ForumActor
    {
        return $this->member() ?? abort(403);
    }

    public function requireModerator(): ForumActor
    {
        $actor = $this->identity->administrator();
        abort_unless($actor && in_array($actor->role, [ForumRole::Moderator, ForumRole::Admin, ForumRole::SuperAdmin], true), 403);

        return $actor;
    }

    public function boardRoles(): array
    {
        return $this->member() === null ? ['guest'] : ['guest', 'member'];
    }

    public function ageLevels(): array
    {
        $member = $this->member();

        if ($member === null) {
            return ['none'];
        }

        if ($this->adultVerified($member)) {
            return ['none', 'declared', 'verified'];
        }

        return $this->request->hasSession() && $this->request->session()->get('forum.adult_member') === $member->id
            ? ['none', 'declared']
            : ['none'];
    }

    private function adultVerified(ForumActor $member): bool
    {
        $configured = config('forum.adult_verification_plugin');
        if ($configured === null) {
            return $member->adultVerified;
        }

        $provider = $this->plugins->enabledPlugin($configured, AdultVerificationProvider::class);
        if ($provider === null) {
            return false;
        }

        [$plugin, $settings] = $provider;

        return $plugin->adultVerification($member, $settings) === AdultVerificationResult::Verified;
    }

    public function canWrite(ForumBoard $board): bool
    {
        return $this->member() !== null && ! $board->is_read_only;
    }

    public function declareAdult(): void
    {
        $this->request->session()->put('forum.adult_member', $this->requireMember()->id);
    }
}
