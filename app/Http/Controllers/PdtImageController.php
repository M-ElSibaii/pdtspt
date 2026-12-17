<?php

namespace App\Http\Controllers;

use App\Services\PdtImageService;
use App\Support\Lineage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin: add, replace, remove or hide a template's picture on the live server. One image
 * serves every version of the template (it is keyed by GUID), so changing it never needs
 * a new version. See PdtImageService for where the files live.
 */
class PdtImageController extends Controller
{
    public function index(PdtImageService $images)
    {
        $templates = DB::table('productdatatemplates')->get()->groupBy('GUID')
            ->map(fn($rows) => Lineage::publicHead($rows))
            ->filter()
            ->sortBy(fn($p) => mb_strtolower((string) $p->pdtNameEn))
            ->values()
            ->each(function ($p) use ($images) {
                $p->image = $images->info($p);
            });

        return view('admin.pdt-images', ['templates' => $templates]);
    }

    public function store(Request $request, int $pdt, PdtImageService $images)
    {
        $row = $this->pdt($pdt);
        // The file lands in the public web root: real raster images only (no SVG), and it is
        // re-encoded before it is written.
        $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:8192',
                // The bytes themselves must decode as one of those formats, whatever the name says.
                function ($attr, $file, $fail) {
                    $info = @getimagesize($file->getRealPath());
                    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
                        $fail('The file is not a readable PNG, JPG, GIF or WebP image.');
                    }
                }],
        ], [
            'image.max' => 'The image may be at most 8 MB.',
        ]);

        try {
            $images->store($row, $request->file('image'));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'The image could not be saved: ' . $e->getMessage())->withFragment('pdtimg-' . $row->Id);
        }

        return back()->with('success', 'Image updated for "' . $row->pdtNameEn . '".')->with('pdtimg_done', $row->Id)->withFragment('pdtimg-' . $row->Id);
    }

    public function destroy(Request $request, int $pdt, PdtImageService $images)
    {
        $row = $this->pdt($pdt);
        $images->remove($row, $request->boolean('hide_repository'));

        return back()->with('success', 'Image removed for "' . $row->pdtNameEn . '".')->with('pdtimg_done', $row->Id)->withFragment('pdtimg-' . $row->Id);
    }

    public function unhide(int $pdt, PdtImageService $images)
    {
        $row = $this->pdt($pdt);
        $images->unhide($row);

        return back()->with('success', 'The repository image for "' . $row->pdtNameEn . '" is shown again.')->with('pdtimg_done', $row->Id)->withFragment('pdtimg-' . $row->Id);
    }

    private function pdt(int $id): object
    {
        $row = DB::table('productdatatemplates')->where('Id', $id)->first();
        abort_unless($row, 404);

        return $row;
    }
}
