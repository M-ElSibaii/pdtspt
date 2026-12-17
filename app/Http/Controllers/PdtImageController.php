<?php

namespace App\Http\Controllers;

use App\Services\EntityImageService;
use App\Services\PdtImageService;
use App\Support\Lineage;
use Illuminate\Support\Facades\DB;

/**
 * Admin: template pictures. One image serves every version of the template (keyed by GUID),
 * so changing it never needs a new version. See EntityImageController / PdtImageService.
 */
class PdtImageController extends EntityImageController
{
    protected function kind(): string
    {
        return 'pdt';
    }

    protected function table(): string
    {
        return 'productdatatemplates';
    }

    protected function images(): EntityImageService
    {
        return app(PdtImageService::class);
    }

    public function index()
    {
        $images = $this->images();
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
}
