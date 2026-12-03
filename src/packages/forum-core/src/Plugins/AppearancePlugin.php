<?php

namespace B2BMarket\ForumCore\Plugins;

use Illuminate\Http\Request;

interface AppearancePlugin extends ForumPlugin
{
    public function appearanceDefaults(): array;

    public function validateAppearance(Request $request): array;
}
