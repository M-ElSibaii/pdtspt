<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Intervention\Image\Facades\Image;

/**
 * The picture shown for a product data template, which admins can now change on the live
 * server without a commit.
 *
 * There are two sources, checked in this order:
 *   1. an upload made from the admin pages: public/img/pdt-uploads/<GUID>.png|jpg. The
 *      folder is git-ignored, so `git pull` on the server never touches these files and
 *      they never clash with the repository;
 *   2. the image in the repository, public/img/<pdtNameEn>.png (the original way).
 *
 * Images are keyed by GUID, which every version of a template shares, so one picture
 * serves the whole lineage and survives a rename. An admin can also hide the repository
 * image without deleting a tracked file: a <GUID>.hidden marker in the upload folder.
 */
class PdtImageService
{
    public const URL_DIR = 'img/pdt-uploads';
    public const MAX_SIDE = 1600;
    private const EXTS = ['png', 'jpg'];

    private string $dir;

    public function __construct(?string $dir = null)
    {
        $this->dir = $dir ?? public_path(self::URL_DIR);
    }

    /** The image URL to show for this template, or null when it has none. */
    public function url(object $pdt): ?string
    {
        $info = $this->info($pdt);

        return $info['url'];
    }

    /**
     * Where the current image comes from: 'upload', 'repository' or null, its URL, and
     * whether a repository image exists underneath (shown again if the upload is removed).
     */
    public function info(object $pdt): array
    {
        $key = $this->key($pdt);
        $repoFile = $this->repoFile($pdt);
        $hidden = $key !== null && is_file($this->dir . '/' . $key . '.hidden');

        if ($upload = $this->uploadFile($pdt)) {
            return ['source' => 'upload', 'url' => $this->versioned(self::URL_DIR . '/' . basename($upload), $upload),
                    'repository' => $repoFile !== null, 'hidden' => $hidden];
        }
        if ($repoFile && !$hidden) {
            return ['source' => 'repository', 'url' => $this->versioned('img/' . basename($repoFile), $repoFile),
                    'repository' => true, 'hidden' => false];
        }

        return ['source' => null, 'url' => null, 'repository' => $repoFile !== null, 'hidden' => $hidden];
    }

    /**
     * Save an uploaded picture as this template's image, replacing any earlier upload.
     * The file is decoded and re-encoded, so only real pixels reach the web root (no
     * scripts hidden in an image, no metadata), and scaled down to MAX_SIDE.
     */
    public function store(object $pdt, UploadedFile $file): void
    {
        $key = $this->keyOrFail($pdt);
        File::ensureDirectoryExists($this->dir);

        $img = Image::make($file->getRealPath());
        try {
            $img->orientate(); // turn phone photos upright; needs PHP's exif extension
        } catch (\Throwable $e) {
            // without exif the picture is kept as it was taken
        }
        $img->resize(self::MAX_SIDE, self::MAX_SIDE, function ($c) {
            $c->aspectRatio();
            $c->upsize();
        });

        // Photos stay JPEG (small); anything that may carry transparency becomes PNG.
        $ext = in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg'], true)
            || $file->getMimeType() === 'image/jpeg' ? 'jpg' : 'png';

        $target = $this->dir . '/' . $key . '.' . $ext;
        $img->save($target, $ext === 'jpg' ? 85 : null, $ext);

        foreach (self::EXTS as $other) {
            if ($other !== $ext) {
                File::delete($this->dir . '/' . $key . '.' . $other);
            }
        }
        File::delete($this->dir . '/' . $key . '.hidden');
    }

    /**
     * Take the image away. An upload is deleted; if a repository image would then show,
     * $hideRepository also hides it (the tracked file itself is left alone).
     */
    public function remove(object $pdt, bool $hideRepository = false): void
    {
        $key = $this->keyOrFail($pdt);
        foreach (self::EXTS as $ext) {
            File::delete($this->dir . '/' . $key . '.' . $ext);
        }
        if ($hideRepository && $this->repoFile($pdt)) {
            File::ensureDirectoryExists($this->dir);
            File::put($this->dir . '/' . $key . '.hidden', '');
        }
    }

    /** Show the repository image again after it was hidden. */
    public function unhide(object $pdt): void
    {
        File::delete($this->dir . '/' . $this->keyOrFail($pdt) . '.hidden');
    }

    private function uploadFile(object $pdt): ?string
    {
        $key = $this->key($pdt);
        if ($key === null) {
            return null;
        }
        foreach (self::EXTS as $ext) {
            $f = $this->dir . '/' . $key . '.' . $ext;
            if (is_file($f)) {
                return $f;
            }
        }

        return null;
    }

    private function repoFile(object $pdt): ?string
    {
        $name = (string) ($pdt->pdtNameEn ?? '');
        if ($name === '' || str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, '..')) {
            return null;
        }
        $f = public_path('img/' . $name . '.png');

        return is_file($f) ? $f : null;
    }

    /** The file-name key: the GUID, restricted to characters safe in a path and a URL. */
    private function key(object $pdt): ?string
    {
        $key = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($pdt->GUID ?? ''));

        return $key === '' ? null : $key;
    }

    private function keyOrFail(object $pdt): string
    {
        $key = $this->key($pdt);
        if ($key === null) {
            throw new \InvalidArgumentException('This template has no GUID to key its image by.');
        }

        return $key;
    }

    /** A cache-busting URL, so a replaced image shows at once instead of the browser's old copy. */
    private function versioned(string $relative, string $file): string
    {
        $parts = array_map('rawurlencode', explode('/', $relative));

        return asset(implode('/', $parts)) . '?v=' . filemtime($file);
    }
}
