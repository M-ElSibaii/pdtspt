<?php

use App\Models\EntityRelationship;
use App\Services\DraftVersionService;
use App\Services\PdtInheritanceService;
use App\Services\PreviewService;
use App\Services\RelationshipService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PdtFixtures as F;

/*
 * IsSubtypeOf inheritance passes through ancestors that are not published yet: each
 * ancestor resolves to its latest version that is not InActive (Active or Preview).
 * Mirrors the live chain 77 H section -> 76 Hot-rolled section -> 75 Steel (Preview).
 */

function subtypeOf(object $child, object $parent): void
{
    app(RelationshipService::class)->relate(
        EntityRelationship::TYPE_PDT, $child->GUID, EntityRelationship::REL_IS_SUBTYPE_OF,
        EntityRelationship::TYPE_PDT, $parent->GUID
    );
}

/** Dictionary GUIDs of every property in a PDT's effective groups. */
function inheritedPropertyGuids(object $pdt): array
{
    $gopIds = (new PdtInheritanceService())->groups($pdt)->pluck('Id');

    return DB::table('properties')->whereIn('gopID', $gopIds)->pluck('GUID')->all();
}

function propertyGuids(array $fixture): array
{
    return collect($fixture['dicts'])->pluck('GUID')->all();
}

/** The bSDD export's group resolver (private), as the export calls it. */
function bsddGroupIds(object $pdt): array
{
    $m = new ReflectionMethod(\App\Http\Controllers\ProductdatatemplatesController::class, 'resolvePdtGroups');
    $m->setAccessible(true);

    return collect($m->invoke(new \App\Http\Controllers\ProductdatatemplatesController(), $pdt))
        ->map(fn($g) => (int) (is_array($g) ? $g['Id'] : $g->Id))->all();
}

beforeEach(function () {
    // The chain as on the live site: Steel is still a Preview, its subtypes are published.
    $this->steel = F::pdt([2, 2], ['pdtNameEn' => 'Steel', 'status' => 'Preview', 'versionNumber' => 1, 'revisionNumber' => 1]);
    $this->hotRolled = F::pdt([2], ['pdtNameEn' => 'Hot-rolled structural steel section']);
    $this->hSection = F::pdt([1], ['pdtNameEn' => 'H section']);
    subtypeOf($this->hotRolled['pdt'], $this->steel['pdt']);
    subtypeOf($this->hSection['pdt'], $this->hotRolled['pdt']);
});

test('H section inherits the properties of Hot-rolled section and of the Preview Steel', function () {
    $guids = inheritedPropertyGuids($this->hSection['pdt']);

    expect($guids)->toContain(...propertyGuids($this->hSection))
        ->toContain(...propertyGuids($this->hotRolled))
        ->toContain(...propertyGuids($this->steel));
    // Hot-rolled section itself now shows Steel's properties too.
    expect(inheritedPropertyGuids($this->hotRolled['pdt']))->toContain(...propertyGuids($this->steel));
});

test('the PDT page filter lists both ancestors, and the page shows their properties', function () {
    // Unique, recognisable names for the ancestors' properties.
    $names = [];
    foreach ([$this->hotRolled, $this->steel] as $ancestor) {
        foreach ($ancestor['dicts'] as $d) {
            $name = 'InheritedProp' . substr($d->GUID, 0, 10);
            DB::table('propertiesdatadictionaries')->where('Id', $d->Id)
                ->update(['nameEn' => $name, 'namePt' => $name, 'nameEnSc' => $name, 'namePtSc' => $name]);
            $names[] = $name;
        }
    }

    $res = $this->get(route('pdtsdownload', ['pdtID' => $this->hSection['pdt']->Id]))->assertOk();

    $keys = collect($res->viewData('originFilter')['origins'])->pluck('key')->all();
    expect($keys)->toBe(['own', $this->hotRolled['pdt']->GUID, $this->steel['pdt']->GUID]);
    foreach ($names as $name) {
        $res->assertSee($name);
    }
});

test('the API and the bSDD export carry the Preview ancestor\'s groups', function () {
    $json = $this->getJson('/api/' . $this->hSection['pdt']->Id)->assertOk()->getContent();
    $undashed = str_replace('-', '', $json);
    foreach (array_merge(propertyGuids($this->hotRolled), propertyGuids($this->steel)) as $guid) {
        expect($undashed)->toContain($guid);
    }

    $expected = collect([$this->hSection, $this->hotRolled, $this->steel])
        ->flatMap(fn($f) => collect($f['gops'])->pluck('Id'))->map(fn($id) => (int) $id)->sort()->values()->all();
    expect(collect(bsddGroupIds($this->hSection['pdt']))->sort()->values()->all())->toBe($expected);
});

test('a Preview PDT under a Preview parent inherits its properties', function () {
    $parent = F::pdt([2], ['status' => 'Preview', 'versionNumber' => 1, 'revisionNumber' => 0]);
    $child = F::pdt([1], ['status' => 'Preview', 'versionNumber' => 1, 'revisionNumber' => 0]);
    subtypeOf($child['pdt'], $parent['pdt']);

    expect(inheritedPropertyGuids($child['pdt']))
        ->toContain(...propertyGuids($child))
        ->toContain(...propertyGuids($parent));
});

test('an ancestor with a new-version draft in progress still passes down its published groups', function () {
    // The draft shares the lineage GUID and the live version numbers until it is published.
    $draftId = app(DraftVersionService::class)->startDraft($this->hotRolled['pdt']->Id)['draftId'];
    app(PreviewService::class)->addGop($draftId, ['gopNameEn' => 'Draft only', 'gopNamePt' => 'Só rascunho']);
    $draftGopIds = DB::table('groupofproperties')->where('pdtId', $draftId)->pluck('Id')->all();

    $groupIds = (new PdtInheritanceService())->groups($this->hSection['pdt'])->pluck('Id')->all();
    expect($groupIds)->toContain(...collect($this->hotRolled['gops'])->pluck('Id')->all());
    expect(array_intersect($groupIds, $draftGopIds))->toBeEmpty();
});

test('an ancestor that only has InActive versions is still skipped', function () {
    DB::table('productdatatemplates')->where('Id', $this->steel['pdt']->Id)->update(['status' => 'InActive']);

    $guids = inheritedPropertyGuids($this->hSection['pdt']);
    expect($guids)->toContain(...propertyGuids($this->hotRolled));
    expect(array_intersect($guids, propertyGuids($this->steel)))->toBeEmpty();
});
