<?php

namespace App\Http\Controllers;

use App\Services\EntityImageService;
use App\Services\PropertyImageService;
use App\Support\Lineage;
use Illuminate\Support\Facades\DB;

/**
 * Admin: the visual representation of dictionary properties. One picture per dictionary
 * GUID, shown wherever a template uses the property with visual representation on.
 * See EntityImageController / PropertyImageService.
 */
class PropertyImageController extends EntityImageController
{
    protected function kind(): string
    {
        return 'property';
    }

    protected function table(): string
    {
        return 'propertiesdatadictionaries';
    }

    protected function images(): EntityImageService
    {
        return app(PropertyImageService::class);
    }

    /**
     * Properties that call for a picture (visual representation on, in the dictionary or in
     * any template's use of it) or that already have one; one row per GUID lineage.
     */
    public function index()
    {
        $images = $this->images();
        $flaggedInUse = DB::table('properties')->whereRaw("UPPER(visualRepresentation) = 'TRUE'")
            ->distinct()->pluck('GUID')->flip();
        $useCount = DB::table('properties')->selectRaw('GUID, COUNT(DISTINCT pdtID) n')->groupBy('GUID')->pluck('n', 'GUID');

        $properties = DB::table('propertiesdatadictionaries')->get()->groupBy('GUID')
            ->map(fn($rows) => Lineage::publicHead($rows))
            ->filter()
            ->map(function ($p) use ($images, $flaggedInUse, $useCount) {
                $p->image = $images->info($p);
                $p->flagged = strtoupper((string) $p->visualRepresentation) === 'TRUE' || isset($flaggedInUse[$p->GUID]);
                $p->usedBy = (int) ($useCount[$p->GUID] ?? 0);

                return $p;
            })
            ->filter(fn($p) => $p->flagged || $p->image['source'] !== null || $p->image['hidden'])
            ->sortBy(fn($p) => mb_strtolower((string) ($p->nameEnSc ?: $p->nameEn)))
            ->values();

        return view('admin.property-images', ['properties' => $properties]);
    }
}
