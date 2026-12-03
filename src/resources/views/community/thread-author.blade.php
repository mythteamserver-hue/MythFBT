@if(isset($authorCards[$post->user_id]))@include('community.author-card', ['card'=>$authorCards[$post->user_id]])@endif
