<?php

namespace App\Http\Controllers;

use App\Models\EventSetting;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The one public object: the configured event banner. Nothing else is reachable through this route. */
class BannerController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        $key = EventSetting::current()->banner_object_key;
        $disk = Storage::disk(config('filesystems.objects'));

        abort_if(blank($key) || ! $disk->exists($key), 404);

        return $disk->response($key, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Banner URL with a version so browsers fetch a replaced banner immediately. */
    public static function url(EventSetting $settings): ?string
    {
        return blank($settings->banner_object_key)
            ? null
            : route('banner', ['v' => substr(md5($settings->banner_object_key), 0, 8)]);
    }
}
