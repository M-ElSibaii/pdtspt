<?php

use App\Models\EntityRelationship;
use App\Services\ConObjs;
use App\Services\UriService;
use Illuminate\Support\Facades\DB;
use Tests\Support\PdtFixtures as F;

/*
 * Object types (constructionobjects) follow EN ISO 23387:2025 model A: one object type is
 * shared by many PDTs. A new PDT picks an existing Active one (or an admin creates one on
 * purpose); new versions and revisions keep their template's object type; the object
 * type page lists every PDT that uses it.
 */

beforeEach(function () {
    ConObjs::flush();
    $this->backups = glob(storage_path('app/*_backup_*.json')) ?: [];
});

afterEach(function () {
    foreach (array_diff(glob(storage_path('app/*_backup_*.json')) ?: [], $this->backups) as $f) {
        @unlink($f);
    }
});

function objectTypeCount(): int
{
    return DB::table('constructionobjects')->count();
}

function createPdt($test, array $post)
{
    return $test->from(route('admin.pdt.create'))->post(route('admin.pdt.create.store'), array_merge_recursive([
        'pdt' => ['descriptionEn' => 'd', 'descriptionPt' => 'd'],
    ], $post));
}

// ------------------------------------------------------------------ create form

test('the create form offers only Active object types, searchable, and the admin-only "create new" action', function () {
    $this->actingAs(F::admin());
    $active = F::constructionObject('Active');
    $inactive = F::constructionObject('InActive');
    DB::table('constructionobjects')->where('GUID', $active)->update(['constructionObjectNameEn' => 'Brick', 'constructionObjectNamePt' => 'Tijolo']);
    DB::table('constructionobjects')->where('GUID', $inactive)->update(['constructionObjectNameEn' => 'Unused thing', 'constructionObjectNamePt' => 'Coisa sem uso']);

    $this->get(route('admin.pdt.create'))->assertOk()
        ->assertSee('<datalist id="objecttype-list">', false)
        ->assertSee('value="Tijolo / Brick" data-guid="' . $active . '"', false)
        ->assertDontSee('Coisa sem uso')
        ->assertDontSee($inactive)
        ->assertSee('Create a new object type')
        // The object type is chosen in step 1 only, not again among the PDT attributes.
        ->assertDontSee('name="pdt[constructionObjectGUID]"', false);
});

test('a new PDT uses the chosen existing object type and creates none', function () {
    $this->actingAs(F::admin());
    $co = F::constructionObject();
    $before = objectTypeCount();

    createPdt($this, ['constructionObjectGUID' => $co, 'pdt' => ['pdtNameEn' => 'Shared one', 'pdtNamePt' => 'Partilhado']])
        ->assertRedirect()->assertSessionHas('success');
    createPdt($this, ['constructionObjectGUID' => $co, 'pdt' => ['pdtNameEn' => 'Shared two', 'pdtNamePt' => 'Partilhado 2']])
        ->assertRedirect()->assertSessionHas('success');

    expect(objectTypeCount())->toBe($before);
    expect(DB::table('productdatatemplates')->whereIn('pdtNameEn', ['Shared one', 'Shared two'])->pluck('constructionObjectGUID')->unique()->all())
        ->toBe([$co]);
});

test('the object type is required, and must be Active', function (?string $status, string $message) {
    $this->actingAs(F::admin());
    $guid = $status ? F::constructionObject($status) : '';
    $before = objectTypeCount();

    createPdt($this, ['constructionObjectGUID' => $guid, 'pdt' => ['pdtNameEn' => 'No type', 'pdtNamePt' => 'Sem tipo']])
        ->assertRedirect(route('admin.pdt.create'))
        ->assertSessionHas('createErrors', fn($e) => in_array($message, $e, true));

    expect(DB::table('productdatatemplates')->where('pdtNameEn', 'No type')->exists())->toBeFalse();
    expect(objectTypeCount())->toBe($before);
})->with([
    'none' => [null, 'Please choose an object type.'],
    'InActive' => ['InActive', 'Please choose an Active object type from the list.'],
    'Preview (not yet published)' => ['Preview', 'Please choose an Active object type from the list.'],
]);

test('choosing a parent prefills its object type, and the subtype relation is created', function () {
    $this->actingAs(F::admin());
    $co = F::constructionObject();
    $parent = F::pdt([1], ['constructionObjectGUID' => $co])['pdt'];

    $this->get(route('admin.pdt.create'))->assertOk()
        ->assertSee('value="' . $parent->GUID . '" data-co="' . $co . '"', false);

    createPdt($this, ['subtype_of' => $parent->GUID, 'constructionObjectGUID' => '',
        'pdt' => ['pdtNameEn' => 'Child type', 'pdtNamePt' => 'Filho']])->assertRedirect()->assertSessionHas('success');

    $child = DB::table('productdatatemplates')->where('pdtNameEn', 'Child type')->first();
    expect($child->constructionObjectGUID)->toBe($co);
    expect(EntityRelationship::where(['sourceEntityType' => 'pdt', 'sourceGuid' => $child->GUID,
        'relationType' => 'IsSubtypeOf', 'targetGuid' => $parent->GUID])->exists())->toBeTrue();
});

test('a chosen object type wins over the parent\'s', function () {
    $this->actingAs(F::admin());
    $parent = F::pdt([1], ['constructionObjectGUID' => F::constructionObject()])['pdt'];
    $other = F::constructionObject();

    createPdt($this, ['subtype_of' => $parent->GUID, 'constructionObjectGUID' => $other,
        'pdt' => ['pdtNameEn' => 'Own type', 'pdtNamePt' => 'Tipo próprio']])->assertRedirect()->assertSessionHas('success');

    expect(DB::table('productdatatemplates')->where('pdtNameEn', 'Own type')->value('constructionObjectGUID'))->toBe($other);
});

test('an admin can create a new object type explicitly, with names, description and reference document', function () {
    $this->actingAs(F::admin());
    F::base();
    DB::table('referencedocuments')->insert(['GUID' => 'r0000000000000000000000000000001', 'rdName' => 'EN 771-1', 'status' => 'Active',
        'created_at' => '2024-01-01', 'updated_at' => '2024-01-01']);
    $before = objectTypeCount();

    createPdt($this, ['co_mode' => 'new', 'co' => [
        'constructionObjectNameEn' => 'Clay block', 'constructionObjectNamePt' => 'Bloco cerâmico',
        'descriptionEn' => 'A block', 'descriptionPt' => 'Um bloco', 'referenceDocumentGUID' => 'r0000000000000000000000000000001',
        'status' => 'Active', 'GUID' => 'ffffffffffffffffffffffffffffffff', // never taken from the form
    ], 'pdt' => ['pdtNameEn' => 'Clay block PDT', 'pdtNamePt' => 'Bloco']])->assertRedirect()->assertSessionHas('success');

    expect(objectTypeCount())->toBe($before + 1);
    $pdt = DB::table('productdatatemplates')->where('pdtNameEn', 'Clay block PDT')->first();
    $co = DB::table('constructionobjects')->where('GUID', $pdt->constructionObjectGUID)->first();
    expect($co)
        ->constructionObjectNameEn->toBe('Clay block')
        ->constructionObjectNamePt->toBe('Bloco cerâmico')
        ->descriptionEn->toBe('A block')
        ->referenceDocumentGUID->toBe('r0000000000000000000000000000001')
        ->status->toBe('Preview');
    expect($co->GUID)->not->toBe('ffffffffffffffffffffffffffffffff');
});

test('a new object type needs both names', function () {
    $this->actingAs(F::admin());
    $before = objectTypeCount();

    createPdt($this, ['co_mode' => 'new', 'co' => ['constructionObjectNameEn' => 'Only EN'],
        'pdt' => ['pdtNameEn' => 'Half', 'pdtNamePt' => 'Meio']])
        ->assertSessionHas('createErrors', fn($e) => in_array('New object type: Name (PT) is required.', $e, true));

    expect(objectTypeCount())->toBe($before);
});

test('non-admins cannot reach the create flow at all', function () {
    $this->actingAs(F::user());
    $before = objectTypeCount();

    $this->get(route('admin.pdt.create'))->assertRedirect('/');
    $this->post(route('admin.pdt.create.store'), ['co_mode' => 'new', 'co' => ['constructionObjectNameEn' => 'X', 'constructionObjectNamePt' => 'X'],
        'pdt' => ['pdtNameEn' => 'X', 'pdtNamePt' => 'X']])->assertRedirect('/');

    expect(objectTypeCount())->toBe($before);
});

// ------------------------------------------------------------------ new version / revision

test('a new version keeps the object type: copied, read-only in the editor, refused if changed, kept on publish', function () {
    $this->actingAs(F::admin());
    $co = F::constructionObject();
    $other = F::constructionObject();
    $live = F::pdt([1], ['constructionObjectGUID' => $co])['pdt'];
    $before = objectTypeCount();

    $this->post(route('admin.pdt.newVersion.create', ['pdt' => $live->Id]))->assertRedirect();
    $draft = DB::table('productdatatemplates')->where('GUID', $live->GUID)->where('status', 'Preview')->first();
    expect($draft->constructionObjectGUID)->toBe($co);

    $this->get(route('admin.previews.editor', ['pdt' => $draft->Id]))->assertOk()
        ->assertDontSee('name="pdt[constructionObjectGUID]"', false)
        ->assertSee('a new version or revision never changes it');

    $this->postJson(route('admin.previews.editPdt', ['pdt' => $draft->Id]), ['attrs' => ['constructionObjectGUID' => $other]])
        ->assertStatus(422)->assertJsonFragment(['error' => 'A new version or revision keeps the object type of its template; it cannot be changed here.']);
    // Re-posting the same value (the editor saves all fields) is fine.
    $this->postJson(route('admin.previews.editPdt', ['pdt' => $draft->Id]), ['attrs' => ['constructionObjectGUID' => $co, 'descriptionEn' => 'clarified']])
        ->assertOk();

    $this->postJson(route('admin.previews.publishApply', ['pdt' => $draft->Id]))->assertOk()->assertJson(['ok' => true]);

    expect(DB::table('productdatatemplates')->where('GUID', $live->GUID)->pluck('constructionObjectGUID')->unique()->all())->toBe([$co]);
    expect(objectTypeCount())->toBe($before);
});

test('the versioning engine ignores a staged object type and creates none', function () {
    $co = F::constructionObject();
    $live = F::pdt([1], ['constructionObjectGUID' => $co])['pdt'];
    $before = objectTypeCount();
    $svc = app(\App\Services\VersioningService::class);

    // Only an object type staged: nothing to version.
    $plan = $svc->planPdtVersion($live->Id, ['pdt' => ['attributes' => ['constructionObjectGUID' => F::constructionObject()]]]);
    expect($plan['ops'])->toBe([]);

    $svc->applyPlan($svc->planPdtVersion($live->Id, ['pdt' => ['attributes' => [
        'descriptionEn' => 'revised', 'constructionObjectGUID' => F::constructionObject(),
    ]]]));

    expect(DB::table('productdatatemplates')->where('GUID', $live->GUID)->pluck('constructionObjectGUID')->unique()->all())->toBe([$co]);
    expect(objectTypeCount())->toBe($before + 2); // only the two fixtures made above
});

test('a brand-new draft may switch to another Active object type, never to an InActive one', function () {
    $this->actingAs(F::admin());
    $draft = F::pdt([1], ['status' => 'Preview', 'versionNumber' => 1, 'revisionNumber' => 0])['pdt'];
    $url = route('admin.previews.editPdt', ['pdt' => $draft->Id]);
    $active = F::constructionObject();
    $inactive = F::constructionObject('InActive');

    $this->postJson($url, ['attrs' => ['constructionObjectGUID' => $inactive]])->assertStatus(422)
        ->assertJsonFragment(['error' => 'Choose an Active object type.']);
    $this->postJson($url, ['attrs' => ['constructionObjectGUID' => $active]])->assertOk();

    expect(DB::table('productdatatemplates')->where('Id', $draft->Id)->value('constructionObjectGUID'))->toBe($active);
});

// ------------------------------------------------------------------ object type page

test('the object type page lists every PDT that uses it, once each', function () {
    $co = F::constructionObject();
    DB::table('constructionobjects')->where('GUID', $co)->update(['constructionObjectNameEn' => 'Wall unit', 'constructionObjectNamePt' => 'Unidade de parede']);
    $a = F::pdt([1], ['constructionObjectGUID' => $co, 'pdtNamePt' => 'Bloco de betão'])['pdt'];
    // An older version of the same PDT: still one entry, at the current version.
    DB::table('productdatatemplates')->insert(array_merge((array) $a, ['Id' => null, 'status' => 'InActive', 'versionNumber' => 1]));
    F::pdt([1], ['constructionObjectGUID' => $co, 'pdtNamePt' => 'Tijolo maciço']);
    F::pdt([1], ['constructionObjectGUID' => $co, 'pdtNamePt' => 'Rascunho novo', 'status' => 'Preview', 'versionNumber' => 1, 'revisionNumber' => 0]);
    F::pdt([1], ['pdtNamePt' => 'Outro objeto']); // another object type

    $page = parse_url(UriService::build(UriService::CONSTRUCTION, DB::table('constructionobjects')->where('GUID', $co)->first()), PHP_URL_PATH);

    $html = $this->get($page . '?lang=pt')->assertOk()
        ->assertSee('Modelos de dados que usam este tipo de objeto (2)')
        ->assertSeeInOrder(['Bloco de betão', 'Tijolo maciço'])
        ->assertSee('V2.1')
        ->assertDontSee('Rascunho novo')
        ->assertDontSee('Outro objeto')
        ->getContent();
    expect(substr_count($html, 'Bloco de betão'))->toBe(1);

    // Admins also see a template that is still only a draft.
    $this->actingAs(F::admin())->get($page . '?lang=pt')->assertOk()
        ->assertSee('Modelos de dados que usam este tipo de objeto (3)')
        ->assertSee('Rascunho novo');
});

// ------------------------------------------------------------------ category and object type together

test('a parent prefills both the object type and the category, and creates one subtype link', function () {
    $this->actingAs(F::admin());
    $co = F::constructionObject();
    $parent = F::pdt([1], ['constructionObjectGUID' => $co, 'categoryCode' => '17'])['pdt'];

    $this->get(route('admin.pdt.create'))->assertOk()
        ->assertSee('data-co="' . $co . '" data-co-label="Objeto / ', false)
        ->assertSee('data-category="17"', false)
        ->assertSee('name="pdt[categoryCode]"', false);

    createPdt($this, ['subtype_of' => $parent->GUID, 'constructionObjectGUID' => '',
        'pdt' => ['pdtNameEn' => 'Both prefilled', 'pdtNamePt' => 'Ambos', 'categoryCode' => '']])
        ->assertRedirect()->assertSessionHas('success');

    $child = DB::table('productdatatemplates')->where('pdtNameEn', 'Both prefilled')->first();
    expect($child)->constructionObjectGUID->toBe($co)->categoryCode->toBe('17');
    expect(EntityRelationship::where(['sourceEntityType' => 'pdt', 'sourceGuid' => $child->GUID, 'relationType' => 'IsSubtypeOf'])->count())->toBe(1);
});

test('explicit choices win over the parent for both the object type and the category', function () {
    $this->actingAs(F::admin());
    $parent = F::pdt([1], ['constructionObjectGUID' => F::constructionObject(), 'categoryCode' => '17'])['pdt'];
    $mine = F::constructionObject();

    createPdt($this, ['subtype_of' => $parent->GUID, 'constructionObjectGUID' => $mine,
        'pdt' => ['pdtNameEn' => 'Both mine', 'pdtNamePt' => 'Meus', 'categoryCode' => '33']])
        ->assertRedirect()->assertSessionHas('success');

    expect(DB::table('productdatatemplates')->where('pdtNameEn', 'Both mine')->first())
        ->constructionObjectGUID->toBe($mine)->categoryCode->toBe('33');
});

test('a new version copies the category (editable, validated) and keeps the object type (read-only)', function () {
    $this->actingAs(F::admin());
    $co = F::constructionObject();
    $live = F::pdt([1], ['constructionObjectGUID' => $co, 'categoryCode' => '17'])['pdt'];

    $this->post(route('admin.pdt.newVersion.create', ['pdt' => $live->Id]))->assertRedirect();
    $draft = DB::table('productdatatemplates')->where('GUID', $live->GUID)->where('status', 'Preview')->first();
    expect($draft)->categoryCode->toBe('17')->constructionObjectGUID->toBe($co);

    $this->get(route('admin.previews.editor', ['pdt' => $draft->Id]))->assertOk()
        ->assertSee('<option value="17" selected>', false)
        ->assertDontSee('name="pdt[constructionObjectGUID]"', false);

    $url = route('admin.previews.editPdt', ['pdt' => $draft->Id]);
    $this->postJson($url, ['attrs' => ['categoryCode' => '99']])->assertStatus(422);
    $this->postJson($url, ['attrs' => ['categoryCode' => '24', 'constructionObjectGUID' => F::constructionObject()]])->assertStatus(422);
    $this->postJson($url, ['attrs' => ['categoryCode' => '24', 'constructionObjectGUID' => $co]])->assertOk();
    $this->postJson(route('admin.previews.publishApply', ['pdt' => $draft->Id]))->assertOk()->assertJson(['ok' => true]);

    expect(DB::table('productdatatemplates')->where('Id', $draft->Id)->first())
        ->status->toBe('Active')->categoryCode->toBe('24')->constructionObjectGUID->toBe($co);
});

test('the versioning engine copies the category and keeps the object type', function () {
    $co = F::constructionObject();
    $live = F::pdt([1], ['constructionObjectGUID' => $co, 'categoryCode' => '33'])['pdt'];
    $svc = app(\App\Services\VersioningService::class);

    $svc->applyPlan($svc->planPdtVersion($live->Id, ['pdt' => ['attributes' => [
        'descriptionEn' => 'revised', 'constructionObjectGUID' => F::constructionObject(),
    ]]]));

    $rows = DB::table('productdatatemplates')->where('GUID', $live->GUID)->get();
    expect($rows)->toHaveCount(2);
    expect($rows->pluck('categoryCode')->unique()->all())->toBe(['33'])
        ->and($rows->pluck('constructionObjectGUID')->unique()->all())->toBe([$co]);
});
