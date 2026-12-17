<?php

namespace App\Http\Controllers;

use App\Services\EntityImageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin: add, replace, remove or hide the picture of a record (template, dictionary
 * property). One picture per GUID lineage, so changing it never needs a new version.
 *
 * Each action answers a plain form post with a redirect back, and a request that asks for
 * JSON (the upload box's script) with the re-rendered box, so editor pages keep their
 * unsaved edits.
 */
abstract class EntityImageController extends Controller
{
    /** 'pdt' or 'property': picks the service, routes and wording in the shared partial. */
    abstract protected function kind(): string;

    abstract protected function table(): string;

    abstract protected function images(): EntityImageService;

    /** Rules for an upload that lands in the public web root. */
    public static function uploadRules(): array
    {
        return [
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:8192',
                // The bytes themselves must decode as one of those formats, whatever the name says.
                function ($attr, $file, $fail) {
                    $info = @getimagesize($file->getRealPath());
                    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
                        $fail('The file is not a readable PNG, JPG, GIF or WebP image.');
                    }
                }],
        ];
    }

    public static function uploadMessages(): array
    {
        return ['image.max' => 'The image may be at most 8 MB.'];
    }

    public function store(Request $request, int $id)
    {
        $row = $this->record($id);
        $request->validate(self::uploadRules(), self::uploadMessages());

        try {
            $this->images()->store($row, $request->file('image'));
        } catch (\Throwable $e) {
            report($e);

            return $this->respond($request, $row, 'The image could not be saved: ' . $e->getMessage(), false);
        }

        return $this->respond($request, $row, 'Image updated for "' . $this->name($row) . '".');
    }

    public function destroy(Request $request, int $id)
    {
        $row = $this->record($id);
        $this->images()->remove($row, $request->boolean('hide_repository'));

        return $this->respond($request, $row, 'Image removed for "' . $this->name($row) . '".');
    }

    public function unhide(Request $request, int $id)
    {
        $row = $this->record($id);
        $this->images()->unhide($row);

        return $this->respond($request, $row, 'The repository image for "' . $this->name($row) . '" is shown again.');
    }

    protected function record(int $id): object
    {
        $row = DB::table($this->table())->where('Id', $id)->first();
        abort_unless($row, 404);

        return $row;
    }

    protected function name(object $row): string
    {
        return (string) ($this->kind() === 'pdt' ? $row->pdtNameEn : $row->nameEn);
    }

    private function respond(Request $request, object $row, string $message, bool $ok = true)
    {
        $uid = $this->kind() . 'img-' . $row->Id;
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $ok,
                'message' => $message,
                'html' => view('admin.partials._entity-image', [
                    'kind' => $this->kind(), 'record' => $row, 'compact' => $request->boolean('compact'), 'notice' => $message,
                ])->render(),
            ], $ok ? 200 : 500);
        }

        return back()->with($ok ? 'success' : 'error', $message)
            ->with($ok ? 'img_done' : 'img_failed', $uid)->withFragment($uid);
    }
}
