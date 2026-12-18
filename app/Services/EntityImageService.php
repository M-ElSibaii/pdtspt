<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Intervention\Image\Facades\Image;

/**
 * A picture for a record (template, dictionary property). Two sources, checked in this
 * order, both named after the record's GUID:
 *   1. an upload made from the admin pages on the live server: public/<URL_DIR>/<GUID>.png|jpg.
 *      The folder is git-ignored, so `git pull` on the server never touches these files;
 *   2. the image in the repository: public/<REPO_DIR>/<GUID>.png, committed and deployed
 *      by `git pull`.
 *
 * The GUID is shared by every version of the record, so one picture serves the whole
 * lineage and survives a rename. An admin can hide the repository image without deleting a
 * tracked file: a <GUID>.hidden marker in the upload folder.
 */
abstract class EntityImageService
{
    /** Upload folder under public/, git-ignored. */
    public const URL_DIR = '';
    /** Repository folder under public/, committed: <GUID>.png. */
    public const REPO_DIR = '';
    public const MAX_SIDE = 1600;
    private const EXTS = ['png', 'jpg'];

    private string $dir;
    private string $repoDir;

    public function __construct(?string $dir = null, ?string $repoDir = null)
    {
        $this->dir = $dir ?? public_path(static::URL_DIR);
        $this->repoDir = $repoDir ?? public_path(static::REPO_DIR);
    }

    /** Where the repository image of this record lives, relative to public/ (for admin hints). */
    public function repoPath(object $row): ?string
    {
        $key = $this->key($row);

        return $key === null ? null : static::REPO_DIR . '/' . $key . '.png';
    }

    /** The image URL to show for this record, or null when it has none. */
    public function url(object $row): ?string
    {
        $info = $this->info($row);

        return $info['url'];
    }

    /**
     * Where the current image comes from: 'upload', 'repository' or null, its URL, and
     * whether a repository image exists underneath (shown again if the upload is removed).
     */
    public function info(object $row): array
    {
        $key = $this->key($row);
        $repoFile = $this->repoFile($row);
        $hidden = $key !== null && is_file($this->dir . '/' . $key . '.hidden');

        if ($upload = $this->uploadFile($row)) {
            return ['source' => 'upload', 'url' => $this->versioned(static::URL_DIR . '/' . basename($upload), $upload),
                    'repository' => $repoFile !== null, 'hidden' => $hidden];
        }
        if ($repoFile && !$hidden) {
            return ['source' => 'repository', 'url' => $this->versioned(static::REPO_DIR . '/' . basename($repoFile), $repoFile),
                    'repository' => true, 'hidden' => false];
        }

        return ['source' => null, 'url' => null, 'repository' => $repoFile !== null, 'hidden' => $hidden];
    }

    /**
     * Save an uploaded picture as this record's image, replacing any earlier upload.
     * The file is decoded and re-encoded, so only real pixels reach the web root (no
     * scripts hidden in an image, no metadata), and scaled down to MAX_SIDE.
     */
    public function store(object $row, UploadedFile $file): void
    {
        $key = $this->keyOrFail($row);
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
    public function remove(object $row, bool $hideRepository = false): void
    {
        $key = $this->keyOrFail($row);
        foreach (self::EXTS as $ext) {
            File::delete($this->dir . '/' . $key . '.' . $ext);
        }
        if ($hideRepository && $this->repoFile($row)) {
            File::ensureDirectoryExists($this->dir);
            File::put($this->dir . '/' . $key . '.hidden', '');
        }
    }

    /** Show the repository image again after it was hidden. */
    public function unhide(object $row): void
    {
        File::delete($this->dir . '/' . $this->keyOrFail($row) . '.hidden');
    }

    private function uploadFile(object $row): ?string
    {
        $key = $this->key($row);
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

    private function repoFile(object $row): ?string
    {
        $key = $this->key($row);
        if ($key === null) {
            return null;
        }
        $f = $this->repoDir . '/' . $key . '.png';

        return is_file($f) ? $f : null;
    }

    /** The file-name key: the GUID, restricted to characters safe in a path and a URL. */
    private function key(object $row): ?string
    {
        $key = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($row->GUID ?? ''));

        return $key === '' ? null : $key;
    }

    private function keyOrFail(object $row): string
    {
        $key = $this->key($row);
        if ($key === null) {
            throw new \InvalidArgumentException('This record has no GUID to key its image by.');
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
