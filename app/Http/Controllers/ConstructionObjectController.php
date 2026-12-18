<?php

namespace App\Http\Controllers;

use App\Models\constructionobjects;
use App\Models\productdatatemplates;
use App\Models\referencedocuments;
use App\Support\Lineage;

/**
 * Public page for a construction object (EN ISO 23387 ObjectType), reached through its
 * identifier: /uri/{dictVersion}/class/{Name}.
 *
 * Construction objects previously had no page at all, which left the ObjectType
 * references the ISO exporter emits pointing at nothing. They now resolve like every
 * other entity in the dictionary.
 */
class ConstructionObjectController extends Controller
{
    public function view(string $guid)
    {
        $object = constructionobjects::where('GUID', $guid)->firstOrFail();

        // Every stored version of this lineage, for the version list.
        $versions = constructionobjects::where('GUID', $guid)
            ->orderByDesc('versionNumber')->orderByDesc('revisionNumber')
            ->get();

        // Every PDT that uses this object type (ISO 23387:2025 model A: one object type,
        // many PDTs). One entry per PDT lineage: the version public pages show (the Active
        // one, else the newest InActive). A draft never published is listed to admins only.
        $isAdmin = (int) (auth()->user()->isAdmin ?? 0) === 1;
        $templates = productdatatemplates::where('constructionObjectGUID', $guid)->get()
            ->groupBy('GUID')
            ->map(fn($rows) => Lineage::publicHead($rows))
            ->filter(fn($p) => $p && ($isAdmin || $p->status !== 'Preview'))
            ->sortBy(fn($p) => mb_strtolower((string) ($p->pdtNamePt ?: $p->pdtNameEn)))
            ->values();

        $referencedocument = $object->referenceDocumentGUID
            ? referencedocuments::where('GUID', $object->referenceDocumentGUID)->first()
            : null;

        return view('constructionobjectview', compact('object', 'versions', 'templates', 'referencedocument'));
    }
}
