<?php

namespace App\Http\Controllers;

use App\Services\Portal\PortalContent;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class PortalController
{
    public function __invoke(PortalContent $content): View
    {
        return view('portal', $content->load(Route::has('forum.index')));
    }
}
