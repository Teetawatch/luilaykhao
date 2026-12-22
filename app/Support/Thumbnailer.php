<?php

namespace App\Support;

use App\Jobs\GeneratePhotoThumbnailJob;

/**
 * Builds downscaled JPEG thumbnails with GD. Decoding a full-resolution photo is
 * slow and memory-hungry, so callers should run this off the request path (see
 * {@see GeneratePhotoThumbnailJob}).
 */
class Thumbnailer
{
    /** Longest side of a generated thumbnail. */
    public const MAX_EDGE = 800;

    public const QUALITY = 82;

    /**
     * Encoded JPEG bytes for a thumbnail of the image at $sourcePath, or null when
     * GD can't read the format (e.g. a HEIC that reached us without conversion).
     */
    public static function fromPath(string $sourcePath, int $maxEdge = self::MAX_EDGE): ?string
    {
        $info = @getimagesize($sourcePath);
        if (! $info) {
            return null;
        }

        $src = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($sourcePath),
            IMAGETYPE_GIF => @imagecreatefromgif($sourcePath),
            default => false,
        };
        if (! $src) {
            return null;
        }

        $src = self::applyExifOrientation($src, $sourcePath, $info[2] ?? null);

        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, $maxEdge / max($w, $h));
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($tw, $th);
        // Flatten transparency onto white so PNGs/WebP get a sane JPEG background.
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $tw, $th, $white);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);

        ob_start();
        imagejpeg($dst, null, self::QUALITY);
        $data = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return $data ?: null;
    }

    /**
     * รูปเดียวหลายความกว้าง ถอดรหัสรูปต้นฉบับครั้งเดียว (รูปใหญ่ถอดรหัสช้าและกินหน่วยความจำ)
     * ความกว้างที่เกินรูปต้นฉบับถูกข้าม — ไม่ขยายรูปเล็กให้ใหญ่ขึ้น (ยกเว้นตัวเล็กสุดที่ได้เสมอ)
     *
     * @param  array<int, int>  $widths
     * @return array{format: string, images: array<int, string>}|null  null = GD อ่านรูปไม่ออก
     */
    public static function widths(string $sourcePath, array $widths, int $quality = 78): ?array
    {
        $info = @getimagesize($sourcePath);
        if (! $info) {
            return null;
        }

        $src = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($sourcePath),
            IMAGETYPE_PNG => @imagecreatefrompng($sourcePath),
            IMAGETYPE_WEBP => @imagecreatefromwebp($sourcePath),
            IMAGETYPE_GIF => @imagecreatefromgif($sourcePath),
            default => false,
        };
        if (! $src) {
            return null;
        }

        $src = self::applyExifOrientation($src, $sourcePath, $info[2] ?? null);
        $w = imagesx($src);
        $h = imagesy($src);

        // WebP เล็กกว่า JPEG ราว 25–35% ที่คุณภาพเท่ากัน — GD ที่ไม่มี WebP ได้ JPEG
        $webp = function_exists('imagewebp') && (gd_info()['WebP Support'] ?? false);
        $format = $webp ? 'webp' : 'jpg';

        sort($widths);
        $images = [];
        foreach (array_values(array_unique($widths)) as $i => $target) {
            if ($i > 0 && $target > $w) {
                break;
            }
            $tw = min($w, $target);
            $th = max(1, (int) round($h * $tw / $w));

            $dst = imagecreatetruecolor($tw, $th);
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $tw, $th, $white);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);

            ob_start();
            $webp ? imagewebp($dst, null, $quality) : imagejpeg($dst, null, $quality);
            $data = ob_get_clean();
            imagedestroy($dst);

            if ($data) {
                $images[$tw] = $data;
            }
        }
        imagedestroy($src);

        return $images ? ['format' => $format, 'images' => $images] : null;
    }

    /** Width/height of an image, without decoding it. */
    public static function dimensions(string $path): array
    {
        $info = @getimagesize($path);
        if (! $info) {
            return [null, null];
        }

        return [$info[0] ?? null, $info[1] ?? null];
    }

    private static function applyExifOrientation(\GdImage $img, string $path, ?int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $img;
        }

        $exif = @exif_read_data($path);
        $orientation = $exif['Orientation'] ?? 0;

        $rotated = match ($orientation) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => null,
        };

        if ($rotated) {
            imagedestroy($img);

            return $rotated;
        }

        return $img;
    }
}
