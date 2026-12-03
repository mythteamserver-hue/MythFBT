@foreach(app(\B2BMarket\ForumCore\Plugins\PluginSurfaces::class)->items($surfaceHook, $pluginProfileUserId ?? null) as $pluginSurface)
@if(in_array($surfaceHook, [\B2BMarket\ForumCore\Plugins\ForumHook::PublicNavigation, \B2BMarket\ForumCore\Plugins\ForumHook::MemberNavigation, \B2BMarket\ForumCore\Plugins\ForumHook::AdminNavigation], true))
<a href="{{ $pluginSurface['url'] }}">{{ $pluginSurface['label'] }}</a>
@else
<section class="panel"><h2 class="panel-title">{{ $pluginSurface['label'] }}</h2><div class="panel-body">
@if($pluginSurface['text'] !== '')<p>{{ $pluginSurface['text'] }}</p>@endif
<a href="{{ $pluginSurface['url'] }}">查看詳情</a>
</div></section>
@endif
@endforeach
