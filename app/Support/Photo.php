<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Saves a person's photo as a small JPEG, which also drops hidden data such as where it was taken. */
class Photo
{
    private const LONGEST_SIDE = 700;

    public static function store(UploadedFile $file, string $folder, string $field = 'photo'): string
    {
        $image = @imagecreatefromstring((string) $file->get());

        if ($image === false) {
            throw ValidationException::withMessages([$field => __('This picture cannot be read. Try another one.')]);
        }

        $exif = $file->getMimeType() === 'image/jpeg' ? @exif_read_data($file->getPathname()) : false;
        $turn = match ($exif['Orientation'] ?? 1) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };
        $image = $turn === 0 ? $image : (imagerotate($image, $turn, 0) ?: $image);

        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, self::LONGEST_SIDE / max($width, $height));
        $small = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        imagefill($small, 0, 0, (int) imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $image, 0, 0, 0, 0, imagesx($small), imagesy($small), $width, $height);

        ob_start();
        imagejpeg($small, null, 85);
        $path = $folder.'/'.Str::uuid().'.jpg';
        Storage::put($path, (string) ob_get_clean());

        return $path;
    }
}
