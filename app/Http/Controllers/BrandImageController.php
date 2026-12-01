<?php

namespace App\Http\Controllers;

use App\Support\Branding;
use Illuminate\Support\Facades\Storage;

/**
 * W03: the administrator's own logo and banner (storage/app/brand), for every visitor: the first page is the sign-in
 * page. Only the known file names (the route's pattern); the address carries the version (?v=), so a browser keeps a
 * file for a year and asks again only after a new upload.
 */
class BrandImageController extends Controller
{
    public function __invoke(string $file)
    {
        $path = Branding::STORE.'/'.$file;
        abort_unless(Storage::exists($path), 404);

        return response(Storage::get($path), 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
