<?php

namespace App\Services;

use App\Support\SeoMeta;

class OgShareImage
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    public const MAX_BYTES = 550000;

    /**
     * @param  array<string, mixed>  $detail
     * @return array{path: string, url: string, mime: string, width: int, height: int, extension: string, version: string}
     */
    public function ensure(array $detail): array
    {
        $source = SeoMeta::localPathFromUrl($detail['image'] ?? null)
            ?: SeoMeta::localPathFromUrl(SeoMeta::fallbackImage());

        abort_unless($source && is_file($source), 404);

        $generated = $this->generate($source);
        $extension = $generated['extension'];
        $version = $generated['version'];
        $route = ($detail['source_type'] ?? '') === 'produk'
            ? route('services.produk.og', ['saleTransaction' => $detail['source_id'], 'ext' => $extension])
            : route('services.jasa.og', ['project' => $detail['source_id'], 'ext' => $extension]);

        return [
            'path' => $generated['path'],
            'url' => $route.'?v='.$version,
            'mime' => $generated['mime'],
            'width' => $generated['width'],
            'height' => $generated['height'],
            'extension' => $extension,
            'version' => $version,
        ];
    }

    /**
     * @return array{path: string, mime: string, width: int, height: int, extension: string, version: string}
     */
    public function generate(string $source): array
    {
        $version = substr(sha1($source.'|'.filemtime($source).'|'.filesize($source).'|'.self::WIDTH.'x'.self::HEIGHT.'|v4'), 0, 16);
        $dir = $this->cacheDir();

        $base = $dir.'/'.sha1($source).'-'.$version;
        foreach (['jpg', 'png'] as $extension) {
            $cached = $base.'.'.$extension;
            if (is_file($cached) && filesize($cached) > 0) {
                $info = @getimagesize($cached) ?: [];

                return [
                    'path' => $cached,
                    'mime' => $extension === 'jpg' ? 'image/jpeg' : 'image/png',
                    'width' => (int) ($info[0] ?? self::WIDTH),
                    'height' => (int) ($info[1] ?? self::HEIGHT),
                    'extension' => $extension,
                    'version' => $version,
                ];
            }
        }

        $canvas = $this->renderCanvas($source);
        if ($canvas) {
            $saved = $this->saveCanvas($canvas, $base);
            imagedestroy($canvas);
            if ($saved) {
                return $saved + ['version' => $version];
            }
        }

        return $this->copyOriginalIfShareable($source, $base, $version);
    }

    /**
     * @return \GdImage|false
     */
    private function renderCanvas(string $source)
    {
        $image = $this->load($source);
        if (! $image) {
            return false;
        }

        $srcW = imagesx($image);
        $srcH = imagesy($image);
        if ($srcW < 1 || $srcH < 1) {
            imagedestroy($image);

            return false;
        }

        $targetRatio = self::WIDTH / self::HEIGHT;
        $srcRatio = $srcW / $srcH;
        if ($srcRatio > $targetRatio) {
            $cropH = $srcH;
            $cropW = (int) max(1, round($srcH * $targetRatio));
            $srcX = (int) max(0, ($srcW - $cropW) / 2);
            $srcY = 0;
        } else {
            $cropW = $srcW;
            $cropH = (int) max(1, round($srcW / $targetRatio));
            $srcX = 0;
            $srcY = (int) max(0, ($srcH - $cropH) / 2);
        }

        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, self::WIDTH, self::HEIGHT, $white);
        imagecopyresampled(
            $canvas,
            $image,
            0,
            0,
            $srcX,
            $srcY,
            self::WIDTH,
            self::HEIGHT,
            $cropW,
            $cropH
        );
        imagedestroy($image);

        return $canvas;
    }

    /**
     * @param  \GdImage  $canvas
     * @return array{path: string, mime: string, width: int, height: int, extension: string}|null
     */
    private function saveCanvas($canvas, string $base): ?array
    {
        if (function_exists('imagejpeg')) {
            $path = $base.'.jpg';
            foreach ([82, 74, 66, 58, 50] as $quality) {
                @imagejpeg($canvas, $path, $quality);
                if (is_file($path) && filesize($path) <= self::MAX_BYTES) {
                    return $this->savedMeta($path, 'image/jpeg', 'jpg');
                }
            }
            if (is_file($path) && filesize($path) > 0 && filesize($path) <= self::MAX_BYTES) {
                return $this->savedMeta($path, 'image/jpeg', 'jpg');
            }
        }

        $path = $base.'.png';
        @imagepng($canvas, $path, 9);
        if (is_file($path) && filesize($path) <= self::MAX_BYTES) {
            return $this->savedMeta($path, 'image/png', 'png');
        }

        $palette = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagecopy($palette, $canvas, 0, 0, 0, 0, self::WIDTH, self::HEIGHT);
        imagetruecolortopalette($palette, false, 256);
        @imagepng($palette, $path, 9);
        imagedestroy($palette);

        if (is_file($path) && filesize($path) > 0 && filesize($path) <= self::MAX_BYTES) {
            return $this->savedMeta($path, 'image/png', 'png');
        }

        foreach ([[1000, 525], [800, 420], [600, 315]] as [$width, $height]) {
            $small = imagecreatetruecolor($width, $height);
            imagecopyresampled($small, $canvas, 0, 0, 0, 0, $width, $height, self::WIDTH, self::HEIGHT);
            imagetruecolortopalette($small, false, 256);
            @imagepng($small, $path, 9);
            imagedestroy($small);
            if (is_file($path) && filesize($path) > 0 && filesize($path) <= self::MAX_BYTES) {
                return $this->savedMeta($path, 'image/png', 'png');
            }
        }

        return is_file($path) && filesize($path) > 0
            ? $this->savedMeta($path, 'image/png', 'png')
            : null;
    }

    /**
     * @return array{path: string, mime: string, width: int, height: int, extension: string, version: string}
     */
    private function copyOriginalIfShareable(string $source, string $base, string $version): array
    {
        $info = @getimagesize($source);
        abort_unless($info, 404);

        $mime = (string) ($info['mime'] ?? 'image/jpeg');
        $extension = match ($mime) {
            'image/png' => 'png',
            'image/gif' => 'jpg',
            default => 'jpg',
        };

        if ($mime === 'image/gif' && function_exists('imagecreatefromgif')) {
            $gif = @imagecreatefromgif($source);
            if ($gif) {
                $canvas = imagecreatetruecolor(imagesx($gif), imagesy($gif));
                $white = imagecolorallocate($canvas, 255, 255, 255);
                imagefilledrectangle($canvas, 0, 0, imagesx($gif), imagesy($gif), $white);
                imagecopy($canvas, $gif, 0, 0, 0, 0, imagesx($gif), imagesy($gif));
                $path = $base.'.png';
                imagepng($canvas, $path, 9);
                imagedestroy($gif);
                imagedestroy($canvas);

                return $this->savedMeta($path, 'image/png', 'png') + ['version' => $version];
            }
        }

        $path = $base.'.'.$extension;
        copy($source, $path);

        return [
            'path' => $path,
            'mime' => $extension === 'png' ? 'image/png' : 'image/jpeg',
            'width' => (int) $info[0],
            'height' => (int) $info[1],
            'extension' => $extension,
            'version' => $version,
        ];
    }

    /**
     * @return array{path: string, mime: string, width: int, height: int, extension: string}
     */
    private function savedMeta(string $path, string $mime, string $extension): array
    {
        $info = @getimagesize($path) ?: [self::WIDTH, self::HEIGHT];

        return [
            'path' => $path,
            'mime' => $mime,
            'width' => (int) $info[0],
            'height' => (int) $info[1],
            'extension' => $extension,
        ];
    }

    private function cacheDir(): string
    {
        foreach ([
            storage_path('app/public/og-share'),
            storage_path('app/og-share'),
            rtrim(sys_get_temp_dir(), '/').'/og-share',
        ] as $dir) {
            if (! is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            if (is_dir($dir)) {
                @chmod($dir, 0777);
            }
            if (is_dir($dir) && is_writable($dir)) {
                return $dir;
            }
        }

        abort(500, 'Share image cache is not writable.');
    }

    /**
     * @return \GdImage|false
     */
    private function load(string $path)
    {
        $info = @getimagesize($path);
        $mime = (string) ($info['mime'] ?? '');

        return match ($mime) {
            'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
            'image/gif' => function_exists('imagecreatefromgif') ? @imagecreatefromgif($path) : false,
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            'image/bmp' => function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($path) : false,
            default => false,
        };
    }
}
