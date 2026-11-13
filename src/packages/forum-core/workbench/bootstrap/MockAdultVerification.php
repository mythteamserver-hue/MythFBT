<?php

namespace B2BMarket\ForumCore\Workbench;

use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Plugins\AdultVerificationProvider;
use B2BMarket\ForumCore\Plugins\AdultVerificationResult;
use B2BMarket\ForumCore\Plugins\ConfigurablePlugin;
use B2BMarket\ForumCore\Plugins\PluginManifest;

final class MockAdultVerification implements AdultVerificationProvider, ConfigurablePlugin
{
    public function manifest(): PluginManifest
    {
        return new PluginManifest('workbench/adult-verification', '1.0.0', '^0.1');
    }

    public function fields(): array
    {
        return ['result' => ['label' => '模擬結果（verified／failed／revoked）', 'rules' => ['required', 'in:verified,failed,revoked']]];
    }

    public function adultVerification(ForumActor $member, array $settings): AdultVerificationResult
    {
        return match ($settings['result'] ?? null) {
            'verified' => AdultVerificationResult::Verified,
            'revoked' => AdultVerificationResult::Revoked,
            default => AdultVerificationResult::Failed,
        };
    }
}
