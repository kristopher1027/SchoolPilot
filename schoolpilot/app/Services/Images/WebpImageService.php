<?php

namespace App\Services\Images;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class WebpImageService
{
    public function convert(UploadedFile $file, int $maxDimension = 1800, int $quality = 82): string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            throw new RuntimeException('The GD extension with WebP support is required to process uploaded images.');
        }

        $sourceBytes = file_get_contents($file->getRealPath());
        if ($sourceBytes === false || $sourceBytes === '') {
            throw ValidationException::withMessages(['image' => 'The uploaded image could not be read.']);
        }

        $image = @imagecreatefromstring($sourceBytes);
        if ($image === false) {
            throw ValidationException::withMessages(['image' => 'The uploaded file is not a supported image.']);
        }

        try {
            $width = imagesx($image);
            $height = imagesy($image);
            if ($width < 1 || $height < 1 || ($width * $height) > 40000000) {
                throw ValidationException::withMessages(['image' => 'The image dimensions are too large. Please upload a smaller image.']);
            }

            $scale = min(1, $maxDimension / max($width, $height));
            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));
            $output = imagecreatetruecolor($targetWidth, $targetHeight);

            if ($output === false) {
                throw new RuntimeException('Unable to allocate image conversion memory.');
            }

            try {
                imagealphablending($output, false);
                imagesavealpha($output, true);
                $transparent = imagecolorallocatealpha($output, 0, 0, 0, 127);
                imagefill($output, 0, 0, $transparent);

                if (! imagecopyresampled($output, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height)) {
                    throw new RuntimeException('Unable to resize the uploaded image.');
                }

                ob_start();
                $encoded = imagewebp($output, null, max(50, min(95, $quality)));
                $webpBytes = ob_get_clean();

                if (! $encoded || ! is_string($webpBytes) || $webpBytes === '') {
                    throw new RuntimeException('The uploaded image could not be converted to WebP.');
                }

                return $webpBytes;
            } finally {
                imagedestroy($output);
            }
        } finally {
            imagedestroy($image);
        }
    }
}
