<?php

namespace B2BMarket\ForumCore;

use Illuminate\Support\Str;

class ForumMarkdown
{
    public function render(string $source, bool $allowImages = true): string
    {
        return Str::markdown($source, [
            'html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20,
        ], $allowImages ? [] : [new ForumTextOnlyMarkdown]);
    }
}
