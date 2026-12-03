<?php

namespace B2BMarket\ForumCore\Plugins;

interface PermissionPlugin extends ForumPlugin
{
    /** @return array<string,array{label:string,audience:string}> */
    public function permissions(): array;
}
