<?php

namespace App\Http\Controllers\Map;

use App\Gis\MapPreview;
use App\Gis\Models\Campus;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class MapPreviewController extends Controller
{
    public function __invoke(Request $request, MapPreview $preview, Campus $campus): Response
    {
        // The address includes the version, so the browser may keep the
        // drawing for good. At an old address it gets the current one.
        $current = $request->query('v') === $preview->version($campus);

        return response($preview->svg($campus), headers: [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => $current ? 'private, max-age=31536000, immutable' : 'private, no-cache',
            // Nothing in it runs or loads, also when someone opens it alone.
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
