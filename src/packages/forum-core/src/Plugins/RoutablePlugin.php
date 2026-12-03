<?php

namespace B2BMarket\ForumCore\Plugins;

interface RoutablePlugin extends ForumPlugin
{
    /** @return list<array{name:string,path:string,audience:string,methods:list<string>,action:array{class-string,string},permission?:string}> */
    public function routes(): array;
}
