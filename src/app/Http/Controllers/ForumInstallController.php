<?php

namespace App\Http\Controllers;

use App\Services\Forum\ForumInstaller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForumInstallController
{
    public function show(ForumInstaller $installer): Response
    {
        abort_unless($installer->pending(), 404);

        return response()->view('forum-install')->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, ForumInstaller $installer): RedirectResponse
    {
        abort_unless($installer->pending(), 404);
        $installer->complete($request->only('install_token', 'name', 'email', 'password'));

        return redirect()->route('admin.login');
    }
}
