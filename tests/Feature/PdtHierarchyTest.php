<?php

use App\Models\EntityRelationship;
use App\Services\DraftVersionService;
use App\Services\RelationshipService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PdtFixtures as F;

/*
 * The hierarchy explorer (/dashboard/hierarchy) lists the same templates as the dashboard
 * and arranges them by their IsSubtypeOf relations.
 */

function hierarchyNodes($test): array
{
    return collect($test->get('/dashboard/hierarchy')->assertOk()->viewData('nodes'))->keyBy('guid')->all();
}

test('the dashboard links to the hierarchy explorer', function () {
    F::pdt([1]);
    $this->get('/dashboard')->assertOk()->assertSee(route('pdts.hierarchy'), false);
});

test('each template is a node whose parent is the lineage it is a subtype of', function () {
    $parent = F::pdt([1], ['pdtNamePt' => 'Pai'])['pdt'];
    $child = F::pdt([1], ['pdtNamePt' => 'Filho'])['pdt'];
    app(RelationshipService::class)->relate(
        EntityRelationship::TYPE_PDT, $child->GUID, EntityRelationship::REL_IS_SUBTYPE_OF,
        EntityRelationship::TYPE_PDT, $parent->GUID
    );

    $nodes = hierarchyNodes($this);

    expect($nodes[$parent->GUID]['parent'])->toBeNull();
    expect($nodes[$child->GUID]['parent'])->toBe($parent->GUID);
    expect($nodes[$child->GUID]['name'])->toBe('Filho');
    expect($nodes[$child->GUID]['urls']['view'])->toBe(route('pdtsdownload', ['pdtID' => $child->Id]));
    expect($nodes[$child->GUID]['urls']['review'])->toBe(route('pdtssurvey', ['pdtID' => $child->Id]));
});

test('a lineage appears once, as its live version, while a new-version draft is in progress', function () {
    $live = F::pdt([1], ['pdtNamePt' => 'Nome publicado']);
    $draftId = app(DraftVersionService::class)->startDraft($live['pdt']->Id)['draftId'];
    DB::table('productdatatemplates')->where('Id', $draftId)->update(['pdtNamePt' => 'Nome rascunho']);

    $nodes = hierarchyNodes($this);

    expect($nodes)->toHaveCount(1);
    expect($nodes[$live['pdt']->GUID]['id'])->toBe((int) $live['pdt']->Id);
    expect($nodes[$live['pdt']->GUID]['name'])->toBe('Nome publicado');
});
