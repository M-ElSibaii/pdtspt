<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The controlled, bilingual PDT category list (productdatatemplates.categoryCode).
 *
 * The list lives in config/pdt_categories.php, generated from pdt_categories.csv by
 * `php artisan pdt:categories-generate`. A category is stored as its two-character code:
 * 00 = General (reserved for the Master PDT), 01-36 = CPR Annex VII product families,
 * 37-40 = platform categories for templates outside the CPR.
 *
 * Note: PHP turns the config keys '10'..'40' into integers; everything here hands codes
 * back as two-character strings.
 */
class PdtCategory
{
    public const DEFAULT = '00';

    /** The column holding the code. */
    public const COLUMN = 'categoryCode';

    /**
     * The old free-text ENUM column. Dropped by migration B; until then it may still exist,
     * and the code must neither read nor write it (see withoutLegacy()).
     */
    public const LEGACY_COLUMN = 'category';

    /**
     * The old ENUM vocabulary (Portuguese names) => code. Used by the importer to accept
     * an old name for backward compatibility. The migration keeps its own copy, as a
     * migration must not depend on code that can change later.
     */
    public const LEGACY = [
        'Construção' => '00',
        'Material de Construção' => '00',
        'Obras Geotécnicas' => '40',
        'Escavação e Estabilização' => '40',
        'Fundação e Estacas' => '40',
        'Estruturas de Retenção de Terra' => '40',
        'Betão' => '01',
        'Aço' => '20',
        'Estruturas de Madeira' => '13',
        'Alvenaria e Tijolo' => '17',
        'Materiais Compostos e Especializados' => '00',
        'Paredes' => '37',
        'Telhados' => '22',
        'Revestimento' => '21',
        'Isolamento' => '04',
        'Janelas' => '02',
        'Portas' => '02',
        'Divisórias' => '21',
        'Tetos' => '21',
        'Pisos' => '19',
        'Tinta' => '21',
        'Revestimentos de Parede' => '21',
        'Sanitário' => '11',
        'Cozinha' => '11',
        'Ferrovias' => '39',
        'Vias Rodoviárias' => '23',
        'Sistemas de HVAC' => '27',
        'Sistemas Elétricos' => '31',
        'Plumbing' => '38',
        'Proteção Contra Incêndio' => '10',
        'Serviços Civis e de Utilidade' => '18',
        'Infraestrutura de TI' => '31',
        'Obras e Paisagismo' => '39',
        'Sistemas de Segurança e Proteção' => '10',
    ];

    /** Dropdown groups: heading => scope. */
    public const GROUPS = [
        'general'  => ['en' => '00 General', 'pt' => '00 Geral'],
        'cpr'      => ['en' => '01–36 CPR product families', 'pt' => '01–36 Famílias de produtos do RPC'],
        'platform' => ['en' => '37–40 Other platform categories', 'pt' => '37–40 Outras categorias da plataforma'],
    ];

    /** @return array<string, array{en: string, pt: string, scope: string}> code => entry, sorted by code */
    public static function all(): array
    {
        $out = [];
        foreach ((array) config('pdt_categories', []) as $code => $entry) {
            $out[self::pad($code)] = $entry;
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /** @return string[] every valid code, as two-character strings */
    public static function codes(): array
    {
        return array_map('strval', array_keys(self::all()));
    }

    public static function isValid($code): bool
    {
        return is_string($code) && preg_match('/^\d{2}$/', $code) === 1 && isset(self::all()[$code]);
    }

    /** 'pt' for Portuguese, otherwise 'en'. Defaults to the app's current locale. */
    public static function locale(?string $locale = null): string
    {
        $locale = strtolower((string) ($locale ?? app()->getLocale()));

        return str_starts_with($locale, 'pt') ? 'pt' : 'en';
    }

    /** The label of a code in a language; null for an unknown code. */
    public static function label($code, ?string $locale = null): ?string
    {
        $entry = self::all()[self::pad($code)] ?? null;

        return $entry[self::locale($locale)] ?? null;
    }

    /** "code – label", or the raw value when the code is unknown. */
    public static function display($code, ?string $locale = null): string
    {
        $label = self::label($code, $locale);

        return $label === null ? (string) $code : self::pad($code) . ' – ' . $label;
    }

    /** @return array<string, string> code => "code – label", sorted by code */
    public static function options(?string $locale = null): array
    {
        $out = [];
        foreach (array_keys(self::all()) as $code) {
            $out[(string) $code] = self::display((string) $code, $locale);
        }

        return $out;
    }

    /** @return array<string, array<string, string>> group heading => [code => "code – label"] */
    public static function groupedOptions(?string $locale = null): array
    {
        $lang = self::locale($locale);
        $out = [];
        foreach (self::all() as $code => $entry) {
            $heading = self::GROUPS[$entry['scope']][$lang] ?? $entry['scope'];
            $out[$heading][(string) $code] = self::display((string) $code, $lang);
        }

        return $out;
    }

    /** The code for an old Portuguese category name (exact, then case/accent-insensitive). */
    public static function fromLegacy($name): ?string
    {
        $name = trim((string) $name);
        if (isset(self::LEGACY[$name])) {
            return self::LEGACY[$name];
        }
        $fold = fn(string $s) => mb_strtolower(\Illuminate\Support\Str::ascii($s));
        foreach (self::LEGACY as $old => $code) {
            if ($fold($old) === $fold($name)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * A productdatatemplates row about to be copied (new version, revision) without the old
     * ENUM column, so the copy never writes it while it still exists.
     */
    public static function withoutLegacy(array $row): array
    {
        unset($row[self::LEGACY_COLUMN]);

        return $row;
    }

    /** Validation rule for a code. */
    public static function rule(): \Illuminate\Validation\Rules\In
    {
        return Rule::in(self::codes());
    }

    public static function invalidMessage($value): string
    {
        return "'{$value}' is not a valid PDT category: use a two-digit code from 00 to 40 (see pdt_categories.csv).";
    }

    /**
     * Validate a code (create/update). Throws a RuntimeException with a clear message.
     */
    public static function assertValid($code): string
    {
        $v = Validator::make(['category' => $code], ['category' => ['required', 'string', self::rule()]]);
        if ($v->fails()) {
            throw new \RuntimeException(self::invalidMessage(is_scalar($code) ? $code : json_encode($code)));
        }

        return (string) $code;
    }

    /**
     * Importer: accept a code, or an old Portuguese category name (converted with the
     * mapping). Anything else throws with a clear message.
     */
    public static function normaliseImported($value): string
    {
        $value = trim((string) $value);
        if (preg_match('/^\d$/', $value)) {
            $value = '0' . $value; // spreadsheets drop the leading zero
        }
        if (self::isValid($value)) {
            return $value;
        }
        $legacy = self::fromLegacy($value);
        if ($legacy !== null) {
            return $legacy;
        }

        throw new \RuntimeException("'{$value}' is neither a category code (00-40) nor an old category name.");
    }

    private static function pad($code): string
    {
        return is_int($code) || ctype_digit((string) $code) ? str_pad((string) (int) $code, 2, '0', STR_PAD_LEFT) : (string) $code;
    }
}
