<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Object types (constructionobjects, EN ISO 23387 ObjectType) for the shared
 * constructionObjectGUID dropdown.
 *
 * ISO 23387:2025 model A: one object type is shared by many PDTs, so a PDT picks an
 * existing one. Only Active object types are offered; unused ones are InActive and stay
 * out of the list. label() still names any object type, so a PDT whose object type is
 * not Active shows it rather than a bare GUID.
 */
class ConObjs
{
    private static ?array $cache = null;

    /** @var array<string,string>|null GUID => label, every status */
    private static ?array $labels = null;

    /** @return array<int,object> {GUID, label, nameEn, namePt} of the Active object types, sorted by label. */
    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = DB::table('constructionobjects')->where('status', 'Active')
                ->get(['GUID', 'constructionObjectNameEn', 'constructionObjectNamePt'])
                ->groupBy('GUID')->map->first()->values()
                ->map(fn($r) => (object) [
                    'GUID' => $r->GUID,
                    'label' => self::makeLabel($r),
                    'nameEn' => (string) $r->constructionObjectNameEn,
                    'namePt' => (string) $r->constructionObjectNamePt,
                ])
                ->sortBy(fn($o) => mb_strtolower($o->label))->values()->all();
        }
        return self::$cache;
    }

    public static function isActive(?string $guid): bool
    {
        return $guid !== null && $guid !== ''
            && DB::table('constructionobjects')->where('GUID', $guid)->where('status', 'Active')->exists();
    }

    /** "PT name / EN name" of any object type (any status); null when unknown. */
    public static function label(?string $guid): ?string
    {
        if ($guid === null || $guid === '') {
            return null;
        }
        if (self::$labels === null) {
            self::$labels = DB::table('constructionobjects')
                ->get(['GUID', 'constructionObjectNameEn', 'constructionObjectNamePt'])
                ->mapWithKeys(fn($r) => [$r->GUID => self::makeLabel($r)])->all();
        }
        return self::$labels[$guid] ?? null;
    }

    public static function flush(): void
    {
        self::$cache = null;
        self::$labels = null;
    }

    private static function makeLabel(object $r): string
    {
        return trim(($r->constructionObjectNamePt ?: '') . ($r->constructionObjectNameEn ? ' / ' . $r->constructionObjectNameEn : '')) ?: $r->GUID;
    }
}
