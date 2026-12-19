<?php

namespace App\Services;

use finfo;
use GdImage;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Converts an image in a site folder to a smaller modern format.
 * The new file is written next to the original, which is never changed.
 */
class ImageConversionService
{
    /** Output format to GD writer function. Only formats built into this PHP are usable. */
    public const OUTPUT_FUNCTIONS = [
        'webp' => 'imagewebp',
        'avif' => 'imageavif',
    ];

    /** Source MIME type to GD reader function. */
    private const SOURCE_FUNCTIONS = [
        'image/jpeg' => 'imagecreatefromjpeg',
        'image/png' => 'imagecreatefrompng',
        'image/gif' => 'imagecreatefromgif',
        'image/webp' => 'imagecreatefromwebp',
        'image/avif' => 'imagecreatefromavif',
    ];

    /** Do not spend memory on very large source files. */
    public const MAX_SOURCE_BYTES = 20971520;

    public function __construct(private string $allowedBase = '/home') {}

    /** Root directory this service may write under. */
    public function allowedBase(): string
    {
        return rtrim($this->allowedBase, '/');
    }

    /** Formats this PHP build can actually write. */
    /** @return array<int, string> */
    public static function supportedFormats(): array
    {
        return array_values(array_filter(
            array_keys(self::OUTPUT_FUNCTIONS),
            fn (string $format): bool => function_exists(self::OUTPUT_FUNCTIONS[$format])
        ));
    }

    /**
     * Write a WebP or AVIF copy next to the source image.
     * Returns the new path, or false when the source or format cannot be used.
     */
    public function convert(string $path, string $format): string|false
    {
        if (! extension_loaded('gd') || ! isset(self::OUTPUT_FUNCTIONS[$format])) {
            return false;
        }

        $writer = self::OUTPUT_FUNCTIONS[$format];
        if (! function_exists($writer)) {
            return false;
        }

        $real = realpath($path) ?: $path;
        if (! str_starts_with($real, rtrim($this->allowedBase, '/').'/')) {
            throw new HttpException(403, 'Access denied: path outside allowed directory.');
        }

        if (! is_file($real) || ! is_readable($real)) {
            return false;
        }

        $size = @filesize($real);
        if ($size === false || $size < 1 || $size > self::MAX_SOURCE_BYTES) {
            return false;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($real);
        if (! is_string($mime) || ! isset(self::SOURCE_FUNCTIONS[$mime])) {
            return false;
        }

        $reader = self::SOURCE_FUNCTIONS[$mime];
        if (! function_exists($reader)) {
            return false;
        }

        $target = dirname($real).'/'.pathinfo($real, PATHINFO_FILENAME).'.'.$format;
        if (file_exists($target)) {
            return false;
        }

        $image = $reader($real);
        if (! $image instanceof GdImage) {
            return false;
        }

        $saved = $writer($image, $target, $format === 'webp' ? 80 : 60);
        imagedestroy($image);

        if (! $saved) {
            @unlink($target);

            return false;
        }

        return $target;
    }
}
