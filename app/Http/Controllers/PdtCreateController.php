<?php

namespace App\Http\Controllers;

use App\Models\EntityRelationship;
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
 * CREATE mode: a new PDT begins from a Construction Object (select an existing one or
 * create a new one with full attributes), then the PDT itself with full attributes. Both
 * land at status = Preview (a draft) and the admin continues in the Preview editor to add
 * GOPs and properties, then publishes. Mandatory attributes are enforced server-side via
 * {@see SchemaAttributeService} (mirrored by the form's inline blocking); system/lineage
 * fields (GUID, version, dates, status) are auto-managed, never user-supplied.
 */
class PdtCreateController extends Controller
{
    private const CO  = 'constructionobjects';
    private const PDT = 'productdatatemplates';

    public function create(SchemaAttributeService $schema)
    {
        return view('admin.create-pdt', [
            'coFields'    => $schema->describe(self::CO),
            'pdtFields'   => $schema->describe(self::PDT),
            'existingCos' => DB::table(self::CO)->where('status', 'Active')
                ->orderBy('constructionObjectNameEn')
                ->get(['GUID', 'constructionObjectNameEn', 'constructionObjectNamePt']),
            'parentPdts'  => $this->parentChoices(),
        ]);
    }

    /**
     * Templates a new PDT can be a subtype of: the current version of every lineage
     * (latest version that is not InActive, see Lineage::inheritableHead), with the
     * category the form prefills from.
     */
    private function parentChoices()
    {
        return DB::table(self::PDT)->where('status', '<>', 'InActive')->get()
            ->groupBy('GUID')
            ->map(fn($rows) => $rows->sort(fn($a, $b) => [$b->versionNumber, $b->revisionNumber, Lineage::statusRank($a)]
                <=> [$a->versionNumber, $a->revisionNumber, Lineage::statusRank($b)])->first())
            ->sortBy(fn($p) => mb_strtolower((string) ($p->pdtNamePt ?: $p->pdtNameEn)))
            ->values();
    }

    public function store(Request $request, SchemaAttributeService $schema)
    {
        $coMode = $request->input('co_mode', 'existing');
        $coInput = (array) $request->input('co', []);
        $pdtInput = (array) $request->input('pdt', []);

        // ---- validate mandatory (server-side guard) ----
        $errors = [];
        if ($coMode === 'new') {
            foreach ($schema->missingMandatory(self::CO, $coInput) as $f) {
                $errors[] = "Object Type: '{$f}' is required.";
            }
        } else {
            $coGuid = $request->input('constructionObjectGUID');
            if (!$coGuid || !DB::table(self::CO)->where('GUID', $coGuid)->exists()) {
                $errors[] = 'Please select an existing Object Type (or create a new one).';
            }
        }
        foreach ($schema->missingMandatory(self::PDT, $pdtInput) as $f) {
            $errors[] = "PDT: '{$f}' is required.";
        }

        // Optional IsSubtypeOf parent. Its current version's category is the default:
        // the form prefills it, and a blank/General choice takes it here too.
        $parentGuid = trim((string) $request->input('subtype_of', ''));
        $parent = $parentGuid !== '' ? Lineage::inheritableHead($parentGuid) : null;
        if ($parentGuid !== '' && !$parent) {
            $errors[] = 'The chosen parent template (subtype of) does not exist.';
        }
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

        $newPdtId = DB::transaction(function () use ($coMode, $coInput, $pdtInput, $request, $schema, $today, $parent) {
            // ---- construction object ----
            if ($coMode === 'new') {
                $coGuid = GuidGenerator::generateUnique();
                $coVals = array_intersect_key($coInput, array_flip($schema->editable(self::CO)));
                $coVals['referenceDocumentGUID'] = $coVals['referenceDocumentGUID'] ?? null ?: null;
                DB::table(self::CO)->insert(array_merge($coVals, [
                    'GUID' => $coGuid, 'status' => 'Preview',
                    'versionNumber' => 1, 'revisionNumber' => 0,
                    'dateOfRevision' => $today, 'dateOfVersion' => $today,
                    'created_at' => $today, 'updated_at' => $today,
                ]));
            } else {
                $coGuid = $request->input('constructionObjectGUID');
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
