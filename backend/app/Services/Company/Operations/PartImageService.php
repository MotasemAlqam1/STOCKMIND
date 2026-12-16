<?php

namespace App\Services\Company\Operations;

use App\Enums\UserRole;
use App\Models\Part;
use App\Services\Company\OperationalWrite;
use ErrorException;
use Illuminate\Http\{Request, UploadedFile};
use Illuminate\Support\Facades\{DB, Log, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class PartImageService
{
    private const DISK = 'part-images';
    private const MAX_BYTES = 2 * 1024 * 1024;
    private const MAX_EDGE = 2048;
    private const FORMATS = [
        'jpg' => ['image/jpeg', IMAGETYPE_JPEG, 'imagejpeg'],
        'png' => ['image/png', IMAGETYPE_PNG, 'imagepng'],
        'webp' => ['image/webp', IMAGETYPE_WEBP, 'imagewebp'],
    ];

    public function __construct(private readonly OperationalWrite $writes, private readonly PartService $parts) {}

    public static function url(Part $part): ?string
    {
        $path = self::managedPath($part);

        return $path === null ? null : route('company.operations.parts.image.show', [
            'part' => $part->id, 'v' => hash('sha256', $path),
        ], false);
    }

    public function show(Request $request, Part $part): StreamedResponse
    {
        $part = $this->parts->get($request->user(), $part);
        $path = self::managedPath($part);
        abort_if($path === null, 404);

        try {
            $stream = Storage::disk(self::DISK)->readStream($path);
        } catch (FilesystemException) {
            abort(404);
        }
        abort_unless(is_resource($stream), 404);
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return response()->stream(function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => self::FORMATS[$extension][0],
            'Content-Disposition' => 'inline; filename="part-image.'.$extension.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function replace(Request $request, Part $part, UploadedFile $upload): Part
    {
        [$extension, $bytes] = $this->normalize($upload);
        $path = $part->company_id.'/'.$part->id.'/'.Str::uuid().'.'.$extension;

        try {
            return $this->change($request, $part, $path, $bytes);
        } catch (Throwable $error) {
            $this->removeIfUnused($path);
            throw $error;
        }
    }

    public function remove(Request $request, Part $part): Part
    {
        return $this->change($request, $part, null);
    }

    private function change(Request $request, Part $part, ?string $path, ?string $bytes = null): Part
    {
        return $this->writes->runForOperations($request, [UserRole::CompanyAdmin], 'company.parts.manage',
            function () use ($part, $path, $bytes) {
                [, $current] = $this->parts->lockWithCategory($part->id);
                $previous = self::managedPath($current);
                if ($current->image === $path) {
                    return $current;
                }
                if ($path !== null) {
                    try {
                        $stored = Storage::disk(self::DISK)->put($path, $bytes);
                    } catch (FilesystemException) {
                        abort(503, 'Image storage is unavailable.');
                    }
                    abort_unless($stored, 503, 'Image storage is unavailable.');
                }
                if (!$current->forceFill(['image' => $path])->save()) {
                    throw new RuntimeException('Could not save the part image reference.');
                }
                if ($previous !== null) {
                    DB::afterCommit(fn () => $this->removeIfUnused($previous));
                }

                return $current;
            });
    }

    private static function managedPath(Part $part): ?string
    {
        $path = $part->image;
        $prefix = preg_quote($part->company_id.'/'.$part->id.'/', '~');

        return is_string($path) && preg_match('~\A'.$prefix.'[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\.(?:jpg|png|webp)\z~', $path)
            ? $path : null;
    }

    private function removeIfUnused(string $path): void
    {
        try {
            if (!Part::query()->where('image', $path)->exists() && !Storage::disk(self::DISK)->delete($path)) {
                Log::warning('An unused product image could not be removed.');
            }
        } catch (Throwable) {
            Log::warning('Product image cleanup could not be completed.');
        }
    }

    /** @return array{string, string} */
    private function normalize(UploadedFile $upload): array
    {
        $extension = strtolower($upload->getClientOriginalExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $format = self::FORMATS[$extension] ?? null;
        if (!$format || $upload->getMimeType() !== $format[0]) {
            $this->invalid('Choose a valid JPEG, PNG, or WebP image with a matching extension.');
        }
        [$mime, $type, $encode] = $format;
        $input = $upload->get();
        $size = @getimagesizefromstring($input);
        if (!$size || $size[2] !== $type || $size['mime'] !== $mime || min($size[0], $size[1]) < 1) {
            $this->invalid('Choose a valid JPEG, PNG, or WebP image with a matching extension.');
        }
        if (max($size[0], $size[1]) > self::MAX_EDGE) {
            $this->invalid('Image dimensions must be at most 2048 by 2048 pixels.');
        }
        abort_unless(function_exists('imagecreatefromstring') && function_exists($encode), 503, 'Image processing is unavailable.');

        // Decode and rewrite the pixels, dropping metadata and any bytes beyond the image.
        ob_start();
        set_error_handler(static fn (int $severity, string $message) => throw new ErrorException($message, 0, $severity));
        try {
            $image = imagecreatefromstring($input);
            if (!$image) {
                $this->invalid('Choose a valid JPEG, PNG, or WebP image with a matching extension.');
            }
            if ($extension !== 'jpg') {
                imagesavealpha($image, true);
            }
            $encoded = $encode($image);
            $bytes = ob_get_contents();
        } catch (ErrorException) {
            $this->invalid('Choose a valid JPEG, PNG, or WebP image with a matching extension.');
        } finally {
            restore_error_handler();
            ob_end_clean();
        }
        if (!$encoded || !$bytes) {
            $this->invalid('Choose a valid JPEG, PNG, or WebP image with a matching extension.');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            $this->invalid('Choose an image no larger than 2 MB.');
        }

        return [$extension, $bytes];
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['image' => $message]);
    }
}
