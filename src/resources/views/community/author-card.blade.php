@include('community.art-styles')
<div class="member-card">
@if($card['avatar'])<img class="member-card-avatar" src="{{ $card['avatar'] }}" width="80" height="80" loading="lazy" alt="{{ $card['name'] }}的頭像">@else<span class="member-card-avatar member-card-placeholder" aria-hidden="true">{{ mb_substr($card['name'], 0, 1) }}</span>@endif
<strong>@if($card['url'])<a href="{{ $card['url'] }}">{{ $card['name'] }}</a>@else{{ $card['name'] }}@endif</strong>
<span class="member-identity">{{ $card['group'] }}</span>
<span class="member-level">Lv. {{ $card['level'] }}</span>
<div class="member-decorations">@foreach($card['decorations'] as $decoration)
<span class="member-decoration member-decoration-{{ $decoration['kind'] }}" style="--decoration-ink:{{ $decoration['color'] }};--decoration-bg:{{ $decoration['background'] }}" title="{{ $decoration['name'] }}">
@if($decoration['art'] ?? null)@include('community.art', ['art'=>$decoration['art'],'name'=>$decoration['name'],'width'=>$decoration['display_width'],'height'=>$decoration['display_height']])@elseif($decoration['image'])<img src="{{ $decoration['image'] }}" loading="lazy" alt="{{ $decoration['name'] }}" style="width:{{ $decoration['display_width'] ?? 120 }}px;height:{{ $decoration['display_height'] ?? 60 }}px">@else{{ $decoration['name'] }}@endif
</span>@endforeach</div>
<div class="member-bars">@foreach($card['bars'] as $key=>$bar)
<div class="member-bar" style="--bar-color:{{ $bar['color'] }}"><span>{{ strtoupper($key) }}</span><progress aria-label="{{ strtoupper($key) }}" value="{{ $bar['value'] }}" max="{{ $bar['max'] }}">{{ $bar['value'] }}/{{ $bar['max'] }}</progress><small>{{ $bar['value'] }}/{{ $bar['max'] }}</small></div>
@endforeach</div>
</div>
