<?php

use App\Services\PdtImageService;
use App\Services\PropertyImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\PdtFixtures as F;

/*
 * Property pictures (visual representation): uploaded by admins on the server, keyed by the
 * dictionary GUID, shown where a template uses the property with visual representation on.
 * Also: the picture step of "Create a new template".
 */

beforeEach(function () {
    $this->propDir = storage_path('framework/testing/prop-images-' . uniqid());
    $this->pdtDir = storage_path('framework/testing/pdt-images-' . uniqid());
    app()->instance(PropertyImageService::class, new PropertyImageService($this->propDir));
    app()->instance(PdtImageService::class, new PdtImageService($this->pdtDir));

    $this->tpl = F::pdt([2]);
    $this->dict = $this->tpl['dicts'][0];
    $this->ctx = collect($this->tpl['ctx'])->flatten(1)->firstWhere('propertyId', $this->dict->Id);
    DB::table('properties')->where('Id', $this->ctx->Id)->update(['visualRepresentation' => 'TRUE']);
});

afterEach(function () {
    File::deleteDirectory($this->propDir);
    File::deleteDirectory($this->pdtDir);
});

test('an admin uploads a property picture, keyed by the dictionary GUID', function () {
    $this->actingAs(F::admin())
        ->post(route('admin.propertyImages.store', $this->dict->Id), ['image' => UploadedFile::fake()->image('p.png', 30, 30)])
        ->assertRedirect()->assertSessionHas('success');

    expect(File::exists($this->propDir . '/' . $this->dict->GUID . '.png'))->toBeTrue();
});

test('non-admins cannot upload property pictures', function () {
    $this->actingAs(F::user())
        ->post(route('admin.propertyImages.store', $this->dict->Id), ['image' => UploadedFile::fake()->image('p.png', 30, 30)]);

    expect(File::exists($this->propDir . '/' . $this->dict->GUID . '.png'))->toBeFalse();
});

test('a background upload answers with the re-rendered picture box', function () {
    $res = $this->actingAs(F::admin())
        ->post(route('admin.propertyImages.store', $this->dict->Id),
            ['image' => UploadedFile::fake()->image('p.png', 30, 30)], ['Accept' => 'application/json'])
        ->assertOk()->assertJson(['ok' => true]);

    expect($res->json('html'))->toContain('propertyimg-' . $this->dict->Id)
        ->toContain('img/property-uploads/' . $this->dict->GUID . '.png?v=');

    $this->post(route('admin.propertyImages.store', $this->dict->Id),
        ['image' => UploadedFile::fake()->createWithContent('x.png', 'not an image')], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonValidationErrors('image');
});

test('the PDT page shows the picture only where visual representation is TRUE', function () {
    $other = $this->tpl['dicts'][1];
    $svc = app(PropertyImageService::class);
    $this->actingAs(F::admin());
    foreach ([$this->dict, $other] as $d) {
        $this->post(route('admin.propertyImages.store', $d->Id), ['image' => UploadedFile::fake()->image('p.png', 30, 30)]);
    }
    auth()->logout();

    $page = $this->get(route('pdtsdownload', ['pdtID' => $this->tpl['pdt']->Id]))->assertOk();
    $page->assertSee($svc->url($this->dict), false);
    $page->assertDontSee($svc->url($other), false); // its visual representation is not TRUE here
});

test('the editors carry a picture box per property, open while visual representation is TRUE', function () {
    $this->actingAs(F::admin());
    $draft = F::pdt([2], ['status' => 'Preview', 'versionNumber' => 1, 'revisionNumber' => 0]);
    $on = collect($draft['ctx'])->flatten(1)->first();
    DB::table('properties')->where('Id', $on->Id)->update(['visualRepresentation' => 'TRUE']);

    $html = $this->get(route('admin.previews.editor', ['pdt' => $draft['pdt']->Id]))->assertOk()->getContent();
    foreach ($draft['dicts'] as $d) {
        expect($html)->toContain(route('admin.propertyImages.store', $d->Id));
    }
    // Hidden for the property whose visual representation is off.
    preg_match_all('/<div class="js-vr-img[^"]*"[^>]*>/', $html, $boxes);
    expect($boxes[0])->toHaveCount(2);
    expect(collect($boxes[0])->filter(fn($tag) => preg_match('/\shidden\b/', $tag))->count())->toBe(1);

    $this->get(route('admin.pdt.activeEdit', ['pdt' => $this->tpl['pdt']->Id]))->assertOk()
        ->assertSee(route('admin.propertyImages.store', $this->dict->Id), false);
});

test('the property images page lists properties with visual representation on', function () {
    $this->actingAs(F::admin())->get(route('admin.propertyImages'))->assertOk()
        ->assertSee($this->dict->nameEn)
        ->assertSee(route('admin.propertyImages.store', $this->dict->Id), false)
        ->assertDontSee(route('admin.propertyImages.store', $this->tpl['dicts'][1]->Id), false);
});

test('creating a template can include its picture', function () {
    $this->actingAs(F::admin());
    $co = F::constructionObject();

    $this->post(route('admin.pdt.create.store'), [
        'co_mode' => 'existing', 'constructionObjectGUID' => $co,
        'pdt' => ['pdtNameEn' => 'Pictured thing', 'pdtNamePt' => 'Coisa com imagem', 'descriptionEn' => 'd', 'descriptionPt' => 'd', 'categoryCode' => '00'],
        'image' => UploadedFile::fake()->image('new.jpg', 50, 40),
    ])->assertRedirect()->assertSessionHas('success');

    $pdt = DB::table('productdatatemplates')->where('pdtNameEn', 'Pictured thing')->first();
    expect($pdt)->not->toBeNull();
    expect(File::exists($this->pdtDir . '/' . $pdt->GUID . '.jpg'))->toBeTrue();
});

test('creating a template refuses a bad picture before creating anything', function () {
    $this->actingAs(F::admin());
    $this->post(route('admin.pdt.create.store'), [
        'co_mode' => 'existing', 'constructionObjectGUID' => F::constructionObject(),
        'pdt' => ['pdtNameEn' => 'Bad picture', 'pdtNamePt' => 'Imagem má', 'descriptionEn' => 'd', 'descriptionPt' => 'd', 'categoryCode' => '00'],
        'image' => UploadedFile::fake()->createWithContent('x.png', 'not an image'),
    ])->assertSessionHasErrors('image');

    expect(DB::table('productdatatemplates')->where('pdtNameEn', 'Bad picture')->exists())->toBeFalse();
});

test('the repository picture of a property is found by GUID in public/img/property', function () {
    $repoDir = storage_path('framework/testing/prop-repo-' . uniqid());
    File::ensureDirectoryExists($repoDir);
    try {
        $svc = new PropertyImageService($this->propDir, $repoDir);
        expect($svc->url($this->dict))->toBeNull();

        $src = UploadedFile::fake()->image('p.png', 10, 10);
        File::copy($src->getRealPath(), $repoDir . '/' . $this->dict->GUID . '.png');
        expect($svc->info($this->dict)['source'])->toBe('repository');
        expect($svc->url($this->dict))->toContain('img/property/' . $this->dict->GUID . '.png');
        expect($svc->repoPath($this->dict))->toBe('img/property/' . $this->dict->GUID . '.png');
    } finally {
        File::deleteDirectory($repoDir);
    }
});

test('every committed repository picture is named after a GUID', function () {
    foreach (['pdt', 'property'] as $folder) {
        $files = File::files(public_path('img/' . $folder));
        expect($files)->not->toBeEmpty();
        foreach ($files as $f) {
            expect($f->getFilename())->toMatch('/^[0-9a-f]{32}\.png$/');
        }
    }
});
