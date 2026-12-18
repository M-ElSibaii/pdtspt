<?php

use App\Console\Commands\GeneratePdtCategories;
use App\Models\EntityRelationship;
use App\Models\productdatatemplates;
use App\Support\PdtCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PdtFixtures as F;

/*
 * The controlled, bilingual PDT category list: codes 00-40 in productdatatemplates.categoryCode,
 * labels from config/pdt_categories.php (generated from pdt_categories.csv).
 */

function categoryCsv(array $lines): string
{
    $path = storage_path('framework/testing/categories-' . uniqid() . '.csv');
    File::ensureDirectoryExists(dirname($path));
    file_put_contents($path, implode("\n", $lines) . "\n");

    return $path;
}

// ------------------------------------------------------------------ list and labels

test('config/pdt_categories.php is exactly what the generator makes from pdt_categories.csv', function () {
    $expected = GeneratePdtCategories::render(GeneratePdtCategories::parse(GeneratePdtCategories::csvPath()));

    expect(str_replace("\r\n", "\n", file_get_contents(GeneratePdtCategories::configPath())))->toBe($expected);
    expect(GeneratePdtCategories::matches(file_get_contents(GeneratePdtCategories::configPath()), $expected))->toBeTrue();
    $this->artisan('pdt:categories-generate --check')->assertSuccessful();
});

test('the list runs 00 to 40 with labels in both languages and the three scopes', function () {
    $all = PdtCategory::all();

    expect(array_map('strval', array_keys($all)))->toBe(array_map(fn($i) => sprintf('%02d', $i), range(0, 40)));
    expect($all['00']['scope'])->toBe('general');
    expect(collect(range(1, 36))->every(fn($i) => $all[sprintf('%02d', $i)]['scope'] === 'cpr'))->toBeTrue();
    expect(collect(range(37, 40))->every(fn($i) => $all[(string) $i]['scope'] === 'platform'))->toBeTrue();
    expect(PdtCategory::label('24', 'en'))->toBe('Aggregates')
        ->and(PdtCategory::label('24', 'pt'))->toBe('Agregados');
});

test('options() gives "code – label" sorted by code; isValid() accepts only the codes', function () {
    $opts = PdtCategory::options('en');

    expect(array_keys($opts)[0])->toBe('00')
        ->and((string) array_keys($opts)[40])->toBe('40')
        ->and($opts['00'])->toBe('00 – General')
        ->and($opts['07'])->toBe('07 – Gypsum products');
    expect(PdtCategory::isValid('07'))->toBeTrue()
        ->and(PdtCategory::isValid('40'))->toBeTrue()
        ->and(PdtCategory::isValid('41'))->toBeFalse()
        ->and(PdtCategory::isValid('7'))->toBeFalse()
        ->and(PdtCategory::isValid('Construção'))->toBeFalse()
        ->and(PdtCategory::isValid(''))->toBeFalse();
    expect(array_keys(PdtCategory::groupedOptions('pt')))->toBe(['00 Geral', '01–36 Famílias de produtos do RPC', '37–40 Outras categorias da plataforma']);
});

test('the category_label accessor follows the app locale', function () {
    $pdt = productdatatemplates::find(F::pdt([1], ['categoryCode' => '24'])['pdt']->Id);

    app()->setLocale('pt');
    expect($pdt->category_label)->toBe('Agregados');
    app()->setLocale('en');
    expect($pdt->category_label)->toBe('Aggregates');
    app()->setLocale('fr');
    expect($pdt->category_label)->toBe('Aggregates');
});

test('the API keeps category as the code and adds both labels', function () {
    $pdt = F::pdt([1], ['categoryCode' => '24'])['pdt'];

    $row = collect($this->getJson('/api/productDataTemplates')->assertOk()->json())->firstWhere('Id', $pdt->Id);
    expect($row['category'])->toBe('24')
        ->and($row['category_label_en'])->toBe('Aggregates')
        ->and($row['category_label_pt'])->toBe('Agregados');

    expect($row)->not->toHaveKey('categoryCode');

    // /api/{id} (ISO 23387 structure) carries the code in its raw database record.
    $one = $this->getJson("/api/{$pdt->Id}")->assertOk()->getContent();
    expect($one)->toMatch('/"categoryCode":\s*"24"/');
});

test('the PDT page shows "code – label" and the list filter offers the label', function () {
    $pdt = F::pdt([1], ['categoryCode' => '24'])['pdt'];

    $page = parse_url(\App\Services\UriService::build(\App\Services\UriService::DATA_TEMPLATE, productdatatemplates::find($pdt->Id)), PHP_URL_PATH);

    $this->get($page . '?lang=en')->assertOk()->assertSee('24 – Aggregates');
    $this->get('/dashboard?lang=pt')->assertOk()->assertSee('24 – Agregados')->assertSee('>Agregados</div>', false);
});

// ------------------------------------------------------------------ create / update validation

test('creating a PDT accepts a valid code', function () {
    $this->actingAs(F::admin());
    $this->post(route('admin.pdt.create.store'), [
        'co_mode' => 'existing', 'constructionObjectGUID' => F::constructionObject(),
        'pdt' => ['pdtNameEn' => 'Aggregate x', 'pdtNamePt' => 'Agregado x', 'descriptionEn' => 'd', 'descriptionPt' => 'd', 'categoryCode' => '24'],
    ])->assertRedirect()->assertSessionHas('success');

    expect(DB::table('productdatatemplates')->where('pdtNameEn', 'Aggregate x')->value('categoryCode'))->toBe('24');
});

test('creating a PDT refuses an invalid code, and an old Portuguese name, with a clear message', function (string $bad) {
    $this->actingAs(F::admin());
    $this->post(route('admin.pdt.create.store'), [
        'co_mode' => 'existing', 'constructionObjectGUID' => F::constructionObject(),
        'pdt' => ['pdtNameEn' => 'Bad cat', 'pdtNamePt' => 'Cat má', 'descriptionEn' => 'd', 'descriptionPt' => 'd', 'categoryCode' => $bad],
    ])->assertRedirect()->assertSessionHas('createErrors', fn($errors) => str_contains(implode(' ', $errors), 'is not a valid PDT category'));

    expect(DB::table('productdatatemplates')->where('pdtNameEn', 'Bad cat')->exists())->toBeFalse();
})->with(['41', '7', 'Construção', 'xx']);

test('a new PDT with an IsSubtypeOf parent takes the category of the parent\'s current version', function () {
    $this->actingAs(F::admin());
    $parent = F::pdt([1], ['categoryCode' => '17'])['pdt'];
    // An older InActive version with another category must not be used.
    DB::table('productdatatemplates')->insert(array_merge((array) $parent, ['Id' => null, 'status' => 'InActive', 'versionNumber' => 1, 'categoryCode' => '05']));

    $this->post(route('admin.pdt.create.store'), [
        'co_mode' => 'existing', 'constructionObjectGUID' => F::constructionObject(), 'subtype_of' => $parent->GUID,
        'pdt' => ['pdtNameEn' => 'Child', 'pdtNamePt' => 'Filho', 'descriptionEn' => 'd', 'descriptionPt' => 'd', 'categoryCode' => '00'],
    ])->assertRedirect()->assertSessionHas('success');

    $child = DB::table('productdatatemplates')->where('pdtNameEn', 'Child')->first();
    expect($child->categoryCode)->toBe('17');
    expect(EntityRelationship::where([
        'sourceEntityType' => 'pdt', 'sourceGuid' => $child->GUID, 'relationType' => 'IsSubtypeOf', 'targetGuid' => $parent->GUID,
    ])->exists())->toBeTrue();

    // The form lists the parent with its category, for the client-side prefill.
    $this->get(route('admin.pdt.create'))->assertOk()
        ->assertSee('data-category="17"', false)
        ->assertSee('<optgroup label="01–36', false);
});

test('a parent does not override a category the admin chose', function () {
    $this->actingAs(F::admin());
    $parent = F::pdt([1], ['categoryCode' => '17'])['pdt'];

    $this->post(route('admin.pdt.create.store'), [
        'co_mode' => 'existing', 'constructionObjectGUID' => F::constructionObject(), 'subtype_of' => $parent->GUID,
        'pdt' => ['pdtNameEn' => 'Own choice', 'pdtNamePt' => 'Escolha', 'descriptionEn' => 'd', 'descriptionPt' => 'd', 'categoryCode' => '33'],
    ])->assertRedirect()->assertSessionHas('success');

    expect(DB::table('productdatatemplates')->where('pdtNameEn', 'Own choice')->value('categoryCode'))->toBe('33');
});

test('the draft editor saves a valid code and refuses an invalid one', function () {
    $this->actingAs(F::admin());
    $pdt = F::pdt([1], ['status' => 'Preview', 'versionNumber' => 1, 'revisionNumber' => 0])['pdt'];
    $url = route('admin.previews.editPdt', ['pdt' => $pdt->Id]);

    $this->postJson($url, ['attrs' => ['categoryCode' => '30']])->assertOk();
    expect(DB::table('productdatatemplates')->where('Id', $pdt->Id)->value('categoryCode'))->toBe('30');

    $this->postJson($url, ['attrs' => ['categoryCode' => 'Betão']])->assertStatus(422)->assertJsonFragment(['ok' => false]);
    expect(DB::table('productdatatemplates')->where('Id', $pdt->Id)->value('categoryCode'))->toBe('30');
});

test('a new draft from the drafts page refuses an invalid code', function () {
    $this->actingAs(F::admin());
    $this->from(route('admin.previews'))->post(route('admin.previews.create'), [
        'pdt' => ['pdtNameEn' => 'Draft bad', 'pdtNamePt' => 'Rascunho', 'categoryCode' => '99'],
    ])->assertRedirect()->assertSessionHas('error', fn($m) => str_contains($m, 'is not a valid PDT category'));

    expect(DB::table('productdatatemplates')->where('pdtNameEn', 'Draft bad')->exists())->toBeFalse();
});

// ------------------------------------------------------------------ importer

test('the importer takes codes, restores a dropped leading zero, and converts an old Portuguese name', function () {
    $a = F::pdt([1])['pdt'];
    $b = F::pdt([1])['pdt'];
    $c = F::pdt([1])['pdt'];
    $csv = categoryCsv([
        'Id;GUID;PDT (EN);new code;edit: your code',
        "{$a->Id};{$a->GUID};A;24;",
        "{$b->Id};{$b->GUID};B;24;7",          // the edit column wins; '7' => '07'
        "{$c->Id};{$c->GUID};C;Alvenaria e Tijolo;",
    ]);

    $this->artisan('pdt:import-categories', ['file' => $csv])->assertSuccessful();

    expect(DB::table('productdatatemplates')->whereIn('Id', [$a->Id, $b->Id, $c->Id])->orderBy('Id')->pluck('categoryCode')->all())
        ->toBe(['24', '07', '17']);
});

test('the importer rejects an unknown value and then writes nothing', function () {
    $a = F::pdt([1])['pdt'];
    $b = F::pdt([1])['pdt'];
    $csv = categoryCsv([
        'Id,code',
        "{$a->Id},24",
        "{$b->Id},Cozinhas modernas",
    ]);

    $this->artisan('pdt:import-categories', ['file' => $csv])
        ->expectsOutputToContain("'Cozinhas modernas' is neither a category code (00-40) nor an old category name")
        ->assertFailed();

    expect(DB::table('productdatatemplates')->whereIn('Id', [$a->Id, $b->Id])->pluck('categoryCode')->unique()->all())->toBe(['00']);
});

test('the importer by GUID sets every version; --dry-run writes nothing', function () {
    $a = F::pdt([1])['pdt'];
    DB::table('productdatatemplates')->insert(array_merge((array) $a, ['Id' => null, 'status' => 'InActive', 'versionNumber' => 1]));
    $csv = categoryCsv(['GUID,code', "{$a->GUID},Telhados"]);

    $this->artisan('pdt:import-categories', ['file' => $csv, '--dry-run' => true])->assertSuccessful();
    expect(DB::table('productdatatemplates')->where('GUID', $a->GUID)->pluck('categoryCode')->unique()->all())->toBe(['00']);

    $this->artisan('pdt:import-categories', ['file' => $csv])->assertSuccessful();
    expect(DB::table('productdatatemplates')->where('GUID', $a->GUID)->pluck('categoryCode')->unique()->all())->toBe(['22']);
});

// ------------------------------------------------------------------ new version / revision

test('a new version copies categoryCode from the previous version, and publishing keeps the edited code', function () {
    $this->actingAs(F::admin());
    $live = F::pdt([1], ['categoryCode' => '17'])['pdt'];

    $this->post(route('admin.pdt.newVersion.create', ['pdt' => $live->Id]))->assertRedirect();
    $draft = DB::table('productdatatemplates')->where('GUID', $live->GUID)->where('status', 'Preview')->first();
    expect($draft->categoryCode)->toBe('17');

    // The draft editor shows the copied code selected.
    $this->get(route('admin.previews.editor', ['pdt' => $draft->Id]))->assertOk()
        ->assertSee('name="pdt[categoryCode]"', false)
        ->assertSee('<option value="17" selected>', false);

    $this->postJson(route('admin.previews.editPdt', ['pdt' => $draft->Id]), ['attrs' => ['categoryCode' => '24']])->assertOk();
    $this->postJson(route('admin.previews.publishApply', ['pdt' => $draft->Id]))->assertOk()->assertJson(['ok' => true]);

    expect(DB::table('productdatatemplates')->where('Id', $draft->Id)->first())
        ->status->toBe('Active')
        ->categoryCode->toBe('24');
    expect(DB::table('productdatatemplates')->where('Id', $live->Id)->value('categoryCode'))->toBe('17');
});

test('the versioning engine copies categoryCode into the cloned PDT row', function () {
    $backups = glob(storage_path('app/*_backup_*.json')) ?: [];
    $live = F::pdt([1], ['categoryCode' => '33'])['pdt'];
    $svc = app(\App\Services\VersioningService::class);

    $svc->applyPlan($svc->planPdtVersion($live->Id, ['pdt' => ['attributes' => ['descriptionEn' => 'changed']]]));

    $rows = DB::table('productdatatemplates')->where('GUID', $live->GUID)->orderBy('Id')->get();
    expect($rows)->toHaveCount(2)->and($rows->pluck('categoryCode')->all())->toBe(['33', '33']);
    foreach (array_diff(glob(storage_path('app/*_backup_*.json')) ?: [], $backups) as $f) {
        @unlink($f);
    }
});

// ------------------------------------------------------------------ migrations A and B
//
// The test database is fully migrated: categoryCode exists and the old `category` column
// is gone. These tests roll migration B back (and sometimes drop categoryCode) to
// recreate the production states. DDL commits implicitly in MySQL, so rows inserted
// between DDL statements outlive the test transaction: restoreCategorySchema() deletes
// them and puts the schema back to fully migrated.

function migrationA()
{
    return require database_path('migrations/2026_12_18_120000_add_category_code_to_productdatatemplates.php');
}

function migrationB()
{
    return require database_path('migrations/2026_12_18_120100_drop_legacy_category_from_productdatatemplates.php');
}

function pdtColumn(string $name): ?object
{
    return DB::selectOne('SHOW COLUMNS FROM productdatatemplates WHERE Field = ?', [$name]);
}

function insertMigrationRow(int $i, array $over): int
{
    return DB::table('productdatatemplates')->insertGetId(array_merge([
        'GUID' => F::guid(), 'pdtNameEn' => "Migration {$i}", 'pdtNamePt' => "Migração {$i}",
        'status' => 'Active', 'versionNumber' => 1, 'revisionNumber' => 0,
        'dateOfRevision' => '2024-01-01', 'dateOfVersion' => '2024-01-01', 'created_at' => '2024-01-01', 'updated_at' => '2024-01-01',
    ], $over), 'Id');
}

function restoreCategorySchema(array $ids): void
{
    if ($ids) {
        DB::table('productdatatemplates')->whereIn('Id', $ids)->delete();
    }
    migrationA()->up();
    migrationB()->up();
    DB::statement('ALTER TABLE productdatatemplates AUTO_INCREMENT = 1'); // back to MAX(Id)+1
}

const OLD_CATEGORY_ENUM = "enum('Construção','Material de Construção','Obras Geotécnicas','Escavação e Estabilização',"
    . "'Fundação e Estacas','Estruturas de Retenção de Terra','Betão','Aço','Estruturas de Madeira','Alvenaria e Tijolo',"
    . "'Materiais Compostos e Especializados','Paredes','Telhados','Revestimento','Isolamento','Janelas','Portas','Divisórias',"
    . "'Tetos','Pisos','Tinta','Revestimentos de Parede','Sanitário','Cozinha','Ferrovias','Vias Rodoviárias','Sistemas de HVAC',"
    . "'Sistemas Elétricos','Plumbing','Proteção Contra Incêndio','Serviços Civis e de Utilidade','Infraestrutura de TI',"
    . "'Obras e Paisagismo','Sistemas de Segurança e Proteção')";

test('migration A is a no-op where categoryCode already exists and is filled: codes are kept', function () {
    $ids = [];
    try {
        migrationB()->down(); // production before the deploy: both columns
        $ids[] = insertMigrationRow(1, ['category' => 'Betão', 'categoryCode' => '24']);
        $ids[] = insertMigrationRow(2, ['category' => 'Telhados', 'categoryCode' => '00']);

        migrationA()->up();

        expect(DB::table('productdatatemplates')->whereIn('Id', $ids)->orderBy('Id')->pluck('categoryCode')->all())->toBe(['24', '00']);
        expect(DB::table('productdatatemplates')->whereIn('Id', $ids)->orderBy('Id')->pluck('category')->all())->toBe(['Betão', 'Telhados']);
        expect(pdtColumn('categoryCode'))->Type->toBe('char(2)')->Null->toBe('NO')->Default->toBe('00');
    } finally {
        restoreCategorySchema($ids);
    }
});

test('migration A creates categoryCode after category, indexed, and fills it from the old ENUM', function () {
    $ids = [];
    try {
        migrationB()->down();
        DB::statement('ALTER TABLE productdatatemplates DROP COLUMN categoryCode'); // as before any SQL on production
        expect(pdtColumn('categoryCode'))->toBeNull();

        foreach (['Construção', 'Betão', 'Aço', 'Portas', 'Sistemas de Segurança e Proteção', 'Plumbing', null] as $i => $old) {
            $ids[] = insertMigrationRow($i, ['category' => $old]);
        }

        migrationA()->up();

        expect(pdtColumn('categoryCode'))->Type->toBe('char(2)')->Null->toBe('NO')->Default->toBe('00')->Key->toBe('MUL');
        $fields = collect(DB::select('SHOW COLUMNS FROM productdatatemplates'))->pluck('Field')->all();
        expect($fields[array_search('category', $fields) + 1])->toBe('categoryCode');
        expect(DB::table('productdatatemplates')->whereIn('Id', $ids)->orderBy('Id')->pluck('categoryCode')->all())
            ->toBe(['00', '01', '20', '02', '10', '38', '00']);
        // The old column is untouched.
        expect(DB::table('productdatatemplates')->where('Id', $ids[1])->value('category'))->toBe('Betão');
    } finally {
        restoreCategorySchema($ids);
    }
});

test('migration B refuses while a code is missing, drops the old column otherwise, and its rollback restores the ENUM', function () {
    $ids = [];
    try {
        migrationB()->down();
        expect(pdtColumn('category'))->Type->toBe(OLD_CATEGORY_ENUM)->Null->toBe('YES')->Default->toBe('Construção');

        $ids[] = insertMigrationRow(1, ['categoryCode' => '01']);
        $ids[] = insertMigrationRow(2, ['categoryCode' => '']);   // missing code
        $ids[] = insertMigrationRow(3, ['categoryCode' => '24']); // no old value maps to 24

        expect(fn() => migrationB()->up())->toThrow(RuntimeException::class, 'Refusing to drop productdatatemplates.category: 1 row(s)');
        expect(pdtColumn('category'))->not->toBeNull();

        DB::table('productdatatemplates')->where('Id', $ids[1])->update(['categoryCode' => '38']);
        migrationB()->up();
        expect(pdtColumn('category'))->toBeNull();
        migrationB()->up(); // already dropped: nothing to do

        migrationB()->down();
        expect(pdtColumn('category'))->Type->toBe(OLD_CATEGORY_ENUM)->Default->toBe('Construção');
        $fields = collect(DB::select('SHOW COLUMNS FROM productdatatemplates'))->pluck('Field')->all();
        expect($fields[array_search('status', $fields) + 1])->toBe('category');
        expect(DB::table('productdatatemplates')->whereIn('Id', $ids)->orderBy('Id')->pluck('category')->all())
            ->toBe(['Betão', 'Plumbing', 'Construção']);
    } finally {
        restoreCategorySchema($ids);
    }
});

// ------------------------------------------------------------------ with and without the old column

/** Create, edit, new version, publish, list, page and API: the admin and public paths that touch the category. */
function exerciseCategoryFlows($test): void
{
    $test->actingAs(F::admin());

    // Create (with a parent: prefilled from it).
    $parent = F::pdt([1], ['categoryCode' => '17'])['pdt'];
    $test->get(route('admin.pdt.create'))->assertOk()
        ->assertSee('name="pdt[categoryCode]"', false)
        ->assertDontSee('name="pdt[category]"', false);
    $test->post(route('admin.pdt.create.store'), [
        'co_mode' => 'existing', 'constructionObjectGUID' => F::constructionObject(), 'subtype_of' => $parent->GUID,
        'pdt' => ['pdtNameEn' => 'Flow child', 'pdtNamePt' => 'Filho', 'descriptionEn' => 'd', 'descriptionPt' => 'd', 'categoryCode' => ''],
    ])->assertRedirect()->assertSessionHas('success');
    $child = DB::table('productdatatemplates')->where('pdtNameEn', 'Flow child')->first();
    expect($child->categoryCode)->toBe('17');

    // "New draft" form.
    $test->from(route('admin.previews'))->post(route('admin.previews.create'), [
        'pdt' => ['pdtNameEn' => 'Flow draft', 'pdtNamePt' => 'Rascunho', 'categoryCode' => '05'],
    ])->assertRedirect();
    expect(DB::table('productdatatemplates')->where('pdtNameEn', 'Flow draft')->value('categoryCode'))->toBe('05');

    // Draft editor save.
    $test->get(route('admin.previews.editor', ['pdt' => $child->Id]))->assertOk()->assertDontSee('name="pdt[category]"', false);
    $test->postJson(route('admin.previews.editPdt', ['pdt' => $child->Id]), ['attrs' => ['categoryCode' => '30']])->assertOk();
    expect(DB::table('productdatatemplates')->where('Id', $child->Id)->value('categoryCode'))->toBe('30');

    // New version from the live parent, then publish.
    $test->post(route('admin.pdt.newVersion.create', ['pdt' => $parent->Id]))->assertRedirect();
    $draft = DB::table('productdatatemplates')->where('GUID', $parent->GUID)->where('status', 'Preview')->first();
    expect($draft->categoryCode)->toBe('17');
    $test->postJson(route('admin.previews.editPdt', ['pdt' => $draft->Id]), ['attrs' => ['categoryCode' => '24']])->assertOk();
    $test->postJson(route('admin.previews.publishApply', ['pdt' => $draft->Id]))->assertOk()->assertJson(['ok' => true]);
    expect(DB::table('productdatatemplates')->where('Id', $draft->Id)->value('categoryCode'))->toBe('24');

    // Public pages and API.
    $test->get('/dashboard?lang=en')->assertOk()->assertSee('24 – Aggregates');
    $test->get(route('pdts.hierarchy'))->assertOk();
    $page = parse_url(\App\Services\UriService::build(\App\Services\UriService::DATA_TEMPLATE, productdatatemplates::find($draft->Id)), PHP_URL_PATH);
    $test->get($page . '?lang=pt')->assertOk()->assertSee('24 – Agregados');
    $row = collect($test->getJson('/api/productDataTemplates')->assertOk()->json())->firstWhere('Id', $draft->Id);
    expect($row['category'])->toBe('24')->and($row['category_label_pt'])->toBe('Agregados');
    expect($row)->not->toHaveKey('categoryCode');
    $test->getJson('/api/' . $draft->Id)->assertOk();
}

test('after migration B the old column is gone and the app runs on categoryCode alone', function () {
    expect(Schema::hasColumn('productdatatemplates', 'category'))->toBeFalse()
        ->and(Schema::hasColumn('productdatatemplates', 'categoryCode'))->toBeTrue();

    exerciseCategoryFlows($this);
});

test('before migration B the app works with the old column present and never reads or writes it', function () {
    migrationB()->down();
    // The DDL above ended the test transaction; run the rest in a fresh one, rolled back below.
    $pdo = DB::getPdo();
    $pdo->beginTransaction();
    try {
        expect(Schema::hasColumn('productdatatemplates', 'category'))->toBeTrue();

        exerciseCategoryFlows($this);

        // New rows and copies leave the old column at its default: it is never written.
        $child = DB::table('productdatatemplates')->where('pdtNameEn', 'Flow child')->first();
        expect($child->category)->toBe('Construção');
        $live = F::pdt([1], ['categoryCode' => '33'])['pdt'];
        DB::table('productdatatemplates')->where('Id', $live->Id)->update(['category' => 'Betão']);
        $this->post(route('admin.pdt.newVersion.create', ['pdt' => $live->Id]))->assertRedirect();
        $draft = DB::table('productdatatemplates')->where('GUID', $live->GUID)->where('status', 'Preview')->first();
        expect($draft->categoryCode)->toBe('33')->and($draft->category)->toBe('Construção');

        // The API never shows the old value.
        $row = collect($this->getJson('/api/productDataTemplates')->json())->firstWhere('Id', $live->Id);
        expect($row['category'])->toBe('33');
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        restoreCategorySchema([]);
    }
});

test('production state: categoryCode added and filled by hand (idx_pdt_categoryCode), old column present — migrate keeps every code, then drops the old column', function () {
    $migrations = ['2026_12_18_120000_add_category_code_to_productdatatemplates', '2026_12_18_120100_drop_legacy_category_from_productdatatemplates'];
    $indexes = fn() => collect(DB::select("SHOW INDEX FROM productdatatemplates WHERE Column_name = 'categoryCode'"))->pluck('Key_name')->unique()->values()->all();
    $ids = [];
    try {
        // Rebuild the production database as Mohamad leaves it: the old ENUM, plus
        // categoryCode CHAR(2) NULL after it with its own index, filled for every row.
        migrationB()->down();
        DB::statement('ALTER TABLE productdatatemplates DROP COLUMN categoryCode');
        DB::statement('ALTER TABLE productdatatemplates ADD COLUMN categoryCode CHAR(2) NULL AFTER category');
        DB::statement('CREATE INDEX idx_pdt_categoryCode ON productdatatemplates (categoryCode)');
        DB::table('migrations')->whereIn('migration', $migrations)->delete();

        // Reviewed codes that differ from what the old-name mapping would give.
        $ids[] = insertMigrationRow(1, ['category' => 'Betão', 'categoryCode' => '26']);        // mapping: 01
        $ids[] = insertMigrationRow(2, ['category' => 'Construção', 'categoryCode' => '24']);   // mapping: 00
        $ids[] = insertMigrationRow(3, ['category' => 'Telhados', 'categoryCode' => '22']);     // same as mapping
        // A template the old code created after the SQL ran: no code yet.
        $ids[] = insertMigrationRow(4, ['category' => 'Portas', 'categoryCode' => null]);

        $this->artisan('migrate', ['--force' => true, '--realpath' => true, '--path' => array_map(
            fn($m) => database_path("migrations/{$m}.php"), $migrations
        )])->assertSuccessful();

        expect(DB::table('migrations')->whereIn('migration', $migrations)->count())->toBe(2);
        // Existing codes kept; only the NULL one filled (Portas => 02).
        expect(DB::table('productdatatemplates')->whereIn('Id', $ids)->orderBy('Id')->pluck('categoryCode')->all())
            ->toBe(['26', '24', '22', '02']);
        // No second column or index; NOT NULL DEFAULT '00'; the old column dropped.
        expect($indexes())->toBe(['idx_pdt_categoryCode']);
        expect(pdtColumn('categoryCode'))->Type->toBe('char(2)')->Null->toBe('NO')->Default->toBe('00');
        expect(pdtColumn('category'))->toBeNull();

        // Running migrate again changes nothing.
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        expect(DB::table('productdatatemplates')->whereIn('Id', $ids)->orderBy('Id')->pluck('categoryCode')->all())
            ->toBe(['26', '24', '22', '02']);
    } finally {
        foreach ($migrations as $i => $m) {
            if (!DB::table('migrations')->where('migration', $m)->exists()) {
                DB::table('migrations')->insert(['migration' => $m, 'batch' => 1]);
            }
        }
        // Back to the index name a fresh migrate gives.
        if (in_array('idx_pdt_categoryCode', $indexes(), true)) {
            DB::statement('DROP INDEX idx_pdt_categoryCode ON productdatatemplates');
        }
        restoreCategorySchema($ids);
    }
    expect($indexes())->toBe(['productdatatemplates_categorycode_index']);
});
