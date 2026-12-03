<?php

namespace B2BMarket\ForumCore\Plugins;

interface SurfacePlugin extends RoutablePlugin
{
    /** @return list<array{label:string,route:string,parameters?:array,text?:string}> */
    public function surfaces(PluginContext $context, array $settings): array;
}
