<?php

use App\Services\DraftVersionService;
use App\Services\PdtImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Support\PdtFixtures as F;

/*
 * Admins upload, replace, remove and hide template pictures on the server. Uploads go to
 * a git-ignored folder keyed by GUID; the repository image (img/<pdtNameEn>.png) is the
 * fallback.
 */

beforeEach(function () {
    $this->dir = storage_path('framework/testing/pdt-images-' . uniqid());
    app()->instance(PdtImageService::class, new PdtImageService($this->dir));
    $this->tpl = F::pdt([1], ['pdtNameEn' => 'No such repo image ' . uniqid()])['pdt'];
});

afterEach(function () {
    File::deleteDirectory($this->dir);
});

function pngUpload(int $w = 40, int $h = 30): UploadedFile
{
    return UploadedFile::fake()->image('pic.png', $w, $h);
}

test('only admins can change a picture', function () {
    $this->actingAs(F::user())
        ->post(route('admin.pdtImages.store', ['pdt' => $this->tpl->Id]), ['image' => pngUpload()]);

    expect(File::exists($this->dir . '/' . $this->tpl->GUID . '.png'))->toBeFalse();
});

test('an admin upload is stored by GUID and shown on the public pages', function () {
    $this->actingAs(F::admin())
        ->post(route('admin.pdtImages.store', ['pdt' => $this->tpl->Id]), ['image' => pngUpload()])
        ->assertRedirect()->assertSessionHas('success');

    expect(File::exists($this->dir . '/' . $this->tpl->GUID . '.png'))->toBeTrue();
    $url = app(PdtImageService::class)->url($this->tpl);
    expect($url)->toContain('img/pdt-uploads/' . $this->tpl->GUID . '.png?v=');

    $this->get('/dashboard')->assertOk()->assertSee($url, false);
    $node = collect($this->get('/dashboard/hierarchy')->viewData('nodes'))->firstWhere('guid', $this->tpl->GUID);
    expect($node['image'])->toBe($url);
});

test('every version of a template shares its picture', function () {
    $this->actingAs(F::admin())
        ->post(route('admin.pdtImages.store', ['pdt' => $this->tpl->Id]), ['image' => pngUpload()]);
    $draftId = app(DraftVersionService::class)->startDraft($this->tpl->Id)['draftId'];
    $draft = DB::table('productdatatemplates')->where('Id', $draftId)->first();

    expect(app(PdtImageService::class)->url($draft))->toBe(app(PdtImageService::class)->url($this->tpl));
});

test('a JPEG replaces an earlier PNG, and large pictures are scaled down', function () {
    $this->actingAs(F::admin());
    $this->post(route('admin.pdtImages.store', ['pdt' => $this->tpl->Id]), ['image' => pngUpload()]);
    $this->post(route('admin.pdtImages.store', ['pdt' => $this->tpl->Id]), ['image' => UploadedFile::fake()->image('photo.jpg', 3200, 1600)]);

    expect(File::exists($this->dir . '/' . $this->tpl->GUID . '.png'))->toBeFalse();
    $jpg = $this->dir . '/' . $this->tpl->GUID . '.jpg';
    expect(File::exists($jpg))->toBeTrue();
    expect(getimagesize($jpg)[0])->toBe(PdtImageService::MAX_SIDE);
});

test('files that are not raster images are refused', function () {
    $this->actingAs(F::admin());
    $svg = UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $fakePng = UploadedFile::fake()->createWithContent('x.png', '<?php echo 1;');

    foreach ([$svg, $fakePng] as $file) {
        $this->post(route('admin.pdtImages.store', ['pdt' => $this->tpl->Id]), ['image' => $file, 'pdtimg_for' => $this->tpl->Id])
            ->assertSessionHasErrors('image');
    }
    expect(File::isDirectory($this->dir) ? File::files($this->dir) : [])->toBeEmpty();
});

test('the repository image is the fallback, and can be hidden and shown again', function () {
    $tpl = F::pdt([1])['pdt'];
    $repoFile = public_path('img/pdt/' . $tpl->GUID . '.png');
    expect(File::exists($repoFile))->toBeFalse();
    File::ensureDirectoryExists(dirname($repoFile));
    $src = pngUpload();
    File::copy($src->getRealPath(), $repoFile);
    try {
        $svc = app(PdtImageService::class);
        $this->actingAs(F::admin());

        // Found by GUID in public/img/pdt, whatever the template is called.
        expect($svc->info($tpl)['source'])->toBe('repository');
        expect($svc->url($tpl))->toContain('img/pdt/' . $tpl->GUID . '.png');
        $tpl->pdtNameEn = 'Renamed ' . uniqid();
        expect($svc->info($tpl)['source'])->toBe('repository');

        $this->post(route('admin.pdtImages.store', ['pdt' => $tpl->Id]), ['image' => pngUpload()]);
        expect($svc->info($tpl)['source'])->toBe('upload');

        // Removing the upload brings the repository image back.
        $this->post(route('admin.pdtImages.remove', ['pdt' => $tpl->Id]));
        expect($svc->info($tpl)['source'])->toBe('repository');

        // Hiding leaves the tracked file alone.
        $this->post(route('admin.pdtImages.remove', ['pdt' => $tpl->Id]), ['hide_repository' => 1]);
        expect($svc->url($tpl))->toBeNull();
        expect(File::exists($repoFile))->toBeTrue();

        $this->post(route('admin.pdtImages.unhide', ['pdt' => $tpl->Id]));
        expect($svc->info($tpl)['source'])->toBe('repository');
    } finally {
        File::delete($repoFile);
    }
});

test('the picture controls appear on the admin pages', function () {
    $this->actingAs(F::admin());
    $draft = F::pdt([1], ['status' => 'Preview', 'versionNumber' => 1, 'revisionNumber' => 0])['pdt'];

    $this->get(route('admin.pdtImages'))->assertOk()->assertSee($this->tpl->pdtNameEn)
        ->assertSee(route('admin.pdtImages.store', ['pdt' => $this->tpl->Id]), false);
    $this->get(route('admin'))->assertOk()->assertSee(route('admin.pdtImages'), false);
    $this->get(route('admin.previews.editor', ['pdt' => $draft->Id]))->assertOk()
        ->assertSee(route('admin.pdtImages.store', ['pdt' => $draft->Id]), false);
    $this->get(route('admin.pdt.activeEdit', ['pdt' => $this->tpl->Id]))->assertOk()
        ->assertSee(route('admin.pdtImages.store', ['pdt' => $this->tpl->Id]), false);
});
