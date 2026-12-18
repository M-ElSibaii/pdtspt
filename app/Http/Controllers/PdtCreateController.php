<?php

namespace App\Http\Controllers;

use App\Models\EntityRelationship;
use App\Services\ConObjs;
use App\Services\PdtImageService;
use App\Services\GuidGenerator;
use App\Services\RelationshipService;
use App\Services\SchemaAttributeService;
use App\Support\Lineage;
use App\Support\PdtCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * CREATE mode. Object types follow EN ISO 23387:2025 model A: one object type is shared by
 * many PDTs. A new PDT therefore picks an existing Active object type (required). When an
 * IsSubtypeOf parent is chosen, both the object type and the category (categoryCode) are
 * prefilled from the parent's current version; a value the user picks explicitly wins. An admin may instead create a new object
 * type (name EN/PT, description, reference document); nothing else ever creates one. The
 * PDT lands at status = Preview (a draft) and the admin continues in the Preview editor to
 * add GOPs and properties, then publishes. Mandatory attributes are enforced server-side via
 * {@see SchemaAttributeService} (mirrored by the form's inline blocking); system/lineage
 * fields (GUID, version, dates, status) are auto-managed, never user-supplied.
 */
class PdtCreateController extends Controller
{
    private const CO  = 'constructionobjects';
    private const PDT = 'productdatatemplates';

    /** The fields of a new object type the create form offers. */
    private const NEW_CO_FIELDS = ['constructionObjectNameEn', 'constructionObjectNamePt', 'descriptionEn', 'descriptionPt', 'referenceDocumentGUID'];

    public function create(SchemaAttributeService $schema)
    {
        ConObjs::flush(); // fresh list: an object type may have been published since

        return view('admin.create-pdt', [
            // The object type is chosen in step 1, so it is not repeated among the PDT fields.
            'pdtFields'   => array_values(array_filter($schema->describe(self::PDT), fn($f) => $f['name'] !== 'constructionObjectGUID')),
            'objectTypes' => ConObjs::all(),
            'parentPdts'  => $this->parentChoices(),
            'canCreateObjectType' => $this->isAdmin(),
        ]);
    }

    /**
     * Templates a new PDT can be a subtype of: the current version of every lineage
     * (latest version that is not InActive, see Lineage::inheritableHead), with its object
     * type and category for the prefill.
     */
    private function parentChoices()
    {
        return DB::table(self::PDT)->where('status', '<>', 'InActive')->get()
            ->groupBy('GUID')
            ->map(fn($rows) => $rows->sort(fn($a, $b) => [$b->versionNumber, $b->revisionNumber, Lineage::statusRank($a)]
                <=> [$a->versionNumber, $a->revisionNumber, Lineage::statusRank($b)])->first())
            ->sortBy(fn($p) => mb_strtolower((string) ($p->pdtNamePt ?: $p->pdtNameEn)))
            ->values()
            ->each(fn($p) => $p->objectTypeLabel = ConObjs::label($p->constructionObjectGUID));
    }

    private function isAdmin(): bool
    {
        return (int) (auth()->user()->isAdmin ?? 0) === 1;
    }

    public function store(Request $request, SchemaAttributeService $schema)
    {
        $coMode = $request->input('co_mode') === 'new' ? 'new' : 'existing';
        $coInput = array_intersect_key((array) $request->input('co', []), array_flip(self::NEW_CO_FIELDS));
        $pdtInput = (array) $request->input('pdt', []);
        unset($pdtInput['constructionObjectGUID']); // set from step 1 only

        // Optional IsSubtypeOf parent: its current version's object type is the default.
        $parentGuid = trim((string) $request->input('subtype_of', ''));
        $parent = $parentGuid !== '' ? Lineage::inheritableHead($parentGuid) : null;

        // ---- validate (server-side guard) ----
        $errors = [];
        if ($parentGuid !== '' && !$parent) {
            $errors[] = 'The chosen parent template (subtype of) does not exist.';
        }
        $coGuid = null;
        if ($coMode === 'new') {
            if (!$this->isAdmin()) {
                $errors[] = 'Only an administrator can create a new object type.';
            }
            foreach (['constructionObjectNameEn' => 'Name (EN)', 'constructionObjectNamePt' => 'Name (PT)'] as $f => $label) {
                if (trim((string) ($coInput[$f] ?? '')) === '') {
                    $errors[] = "New object type: {$label} is required.";
                }
            }
        } else {
            $coGuid = trim((string) $request->input('constructionObjectGUID', ''));
            if ($coGuid === '' && $parent) {
                $coGuid = (string) $parent->constructionObjectGUID;
            }
            // An Active object type, or the parent's own (inherited as it is).
            $inherited = $parent && $coGuid !== '' && $coGuid === (string) $parent->constructionObjectGUID
                && DB::table(self::CO)->where('GUID', $coGuid)->exists();
            if ($coGuid === '') {
                $errors[] = 'Please choose an object type.';
            } elseif (!$inherited && !ConObjs::isActive($coGuid)) {
                $errors[] = 'Please choose an Active object type from the list.';
            }
        }
        foreach ($schema->missingMandatory(self::PDT, $pdtInput) as $f) {
            $errors[] = "PDT: '{$f}' is required.";
        }

        // Category: the chosen code; blank or General (00) takes the parent's.
        $category = trim((string) ($pdtInput[PdtCategory::COLUMN] ?? ''));
        if ($parent && ($category === '' || $category === PdtCategory::DEFAULT)) {
            $category = (string) $parent->categoryCode;
        }
        $category = $category === '' ? PdtCategory::DEFAULT : $category;
        if (!PdtCategory::isValid($category)) {
            $errors[] = 'PDT: ' . PdtCategory::invalidMessage($category);
        }
        $pdtInput[PdtCategory::COLUMN] = $category;
        if ($errors) {
            return back()->withInput()->with('createErrors', $errors);
        }
        // Optional picture: checked before anything is created.
        if ($request->hasFile('image')) {
            $request->validate(EntityImageController::uploadRules(), EntityImageController::uploadMessages());
        }

        $today = Carbon::today()->toDateString();

        $newPdtId = DB::transaction(function () use ($coMode, $coInput, $coGuid, $pdtInput, $parent, $schema, $today) {
            // ---- new object type (admins only, explicit choice) ----
            if ($coMode === 'new') {
                $coGuid = GuidGenerator::generateUnique();
                DB::table(self::CO)->insert([
                    'GUID' => $coGuid,
                    'constructionObjectNameEn' => trim($coInput['constructionObjectNameEn']),
                    'constructionObjectNamePt' => trim($coInput['constructionObjectNamePt']),
                    'descriptionEn' => ($coInput['descriptionEn'] ?? '') ?: null,
                    'descriptionPt' => ($coInput['descriptionPt'] ?? '') ?: null,
                    'referenceDocumentGUID' => (($coInput['referenceDocumentGUID'] ?? '') !== '' && $coInput['referenceDocumentGUID'] !== 'n/a')
                        ? $coInput['referenceDocumentGUID'] : null,
                    'status' => 'Preview',
                    'versionNumber' => 1, 'revisionNumber' => 0,
                    'dateOfRevision' => $today, 'dateOfVersion' => $today,
                    'created_at' => $today, 'updated_at' => $today,
                ]);
            }

            // ---- PDT (Preview draft) ----
            $pdtVals = array_intersect_key($pdtInput, array_flip($schema->editable(self::PDT)));
            $pdtVals['referenceDocumentGUID'] = ($pdtVals['referenceDocumentGUID'] ?? '') ?: 'n/a';
            $pdtGuid = GuidGenerator::generateUnique();
            $id = DB::table(self::PDT)->insertGetId(array_merge($pdtVals, [
                'GUID' => $pdtGuid,
                'constructionObjectGUID' => $coGuid,
                'status' => 'Preview', 'versionNumber' => 1, 'revisionNumber' => 0,
                'descriptionEn' => $pdtVals['descriptionEn'] ?? '', 'descriptionPt' => $pdtVals['descriptionPt'] ?? '',
                'dateOfRevision' => $today, 'dateOfVersion' => $today,
                'created_at' => $today, 'updated_at' => $today,
                'depreciationExplanation' => null, 'depreciationDate' => null,
            ]), 'Id');

            if ($parent) {
                app(RelationshipService::class)->relate(
                    EntityRelationship::TYPE_PDT, $pdtGuid, EntityRelationship::REL_IS_SUBTYPE_OF,
                    EntityRelationship::TYPE_PDT, $parent->GUID
                );
            }

            return $id;
        });

        $message = 'Draft PDT created. Add groups and properties, then publish.';
        if ($request->hasFile('image')) {
            try {
                app(PdtImageService::class)->store(DB::table(self::PDT)->where('Id', $newPdtId)->first(), $request->file('image'));
                $message = 'Draft PDT created with its picture. Add groups and properties, then publish.';
            } catch (\Throwable $e) {
                report($e);

                return redirect()->route('admin.previews.editor', ['pdt' => $newPdtId])
                    ->with('success', 'Draft PDT created.')
                    ->with('error', 'The picture could not be saved (' . $e->getMessage() . '); add it from the Picture box below.');
            }
        }

        return redirect()->route('admin.previews.editor', ['pdt' => $newPdtId])->with('success', $message);
    }
}
