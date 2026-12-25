<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;

/** Where a phone can open this application, for the window "Use on your phone". */
class PhoneAddress
{
    /** An https address works everywhere. The name of a computer at home means nothing to a phone, so PHONE_URL replaces it. */
    public static function of(Request $request): ?string
    {
        return $request->isSecure() ? $request->root() : config('foundation.phone_url');
    }

    /** The picture to scan. The package came with Fortify, which draws its own codes with it. */
    public static function code(string $address): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd)))->writeString($address);
    }
}
