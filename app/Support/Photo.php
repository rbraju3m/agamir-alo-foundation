<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The photo of a person. It is saved as a small JPEG, which also drops hidden data such as where it was taken. */
class Photo
{
    private const LONGEST_SIDE = 700;

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=8000,max_height=8000'],
            'remove_photo' => ['boolean'],
        ];
    }

    /**
     * What a form with a photo changes: a new one, none any more, or nothing.
     * An old photo stays on the disk, because the audit log refers to it.
     *
     * @return array{photo_path?: string|null}
     */
    public static function chosen(Request $request, string $folder): array
    {
        $file = $request->file('photo');

        return match (true) {
            $file instanceof UploadedFile => ['photo_path' => self::store($file, $folder)],
            $request->boolean('remove_photo') => ['photo_path' => null],
            default => [],
        };
    }

    public static function response(?string $path): StreamedResponse
    {
        abort_if($path === null || ! Storage::exists($path), 404);

        return Storage::response($path, headers: ['Cache-Control' => 'private, max-age=86400']);
    }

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
