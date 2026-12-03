<?php

namespace B2BMarket\ForumCore\Http;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;

/** Browser storage is permitted, but every use must pass authorization again. */
final class RevalidatingImageResponse extends BinaryFileResponse
{
    public function __construct(string $file, Request $request)
    {
        parent::__construct($file, headers: [
            'Content-Type' => 'image/png', 'Cache-Control' => 'private, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], public: false, autoEtag: true);
        $this->isNotModified($request);
    }
}
