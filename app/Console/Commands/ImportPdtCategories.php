<?php

namespace App\Console\Commands;

use App\Support\PdtCategory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Import the reviewed category of each PDT from a CSV.
 *
 *     php artisan pdt:import-categories docs/pdt_categories_and_mapping.csv --dry-run
 *     php artisan pdt:import-categories docs/pdt_categories_and_mapping.csv
 *
 * The CSV (comma or semicolon separated, as Excel saves it) needs a header row with:
 *   - "Id" (one productdatatemplates row) or "GUID" (every version of that PDT), and
 *   - the category in "edit: your code" (used when filled in), else "new code", "code"
 *     or "category".
 * The PDTs sheet of docs/pdtspt_categories_and_mapping.xlsx, saved as CSV, has this shape.
 *
 * A category is a code 00-40 (a leading zero dropped by a spreadsheet is put back), or,
 * for backward compatibility, an old Portuguese category name, converted with the old
 * mapping. Anything else is rejected. All rows are checked first: if any row is wrong,
 * nothing is written. Only categoryCode is changed (never the old category column).
 */
class ImportPdtCategories extends Command
{
    protected $signature = 'pdt:import-categories {file : CSV file} {--dry-run : Check and report, write nothing}';

    protected $description = 'Import the reviewed category code of each PDT from a CSV';

    private const CODE_COLUMNS = ['edit: your code', 'new code', 'categorycode', 'code', 'category'];

    public function handle(): int
    {
        $path = $this->argument('file');
        if (!is_file($path) && is_file(base_path($path))) {
            $path = base_path($path);
        }

        try {
            [$updates, $errors] = self::plan($path);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($errors) {
            foreach ($errors as $e) {
                $this->error($e);
            }
            $this->error(count($errors) . ' row(s) rejected; nothing was written.');

            return self::FAILURE;
        }

        $changes = self::changes($updates);
        foreach ($changes as $c) {
            $this->line(sprintf('  Id %-6s %-40s %s -> %s', $c['Id'], mb_strimwidth($c['name'], 0, 40, '…'), $c['from'], $c['to']));
        }
        $this->info(count($changes) . ' row(s) ' . ($this->option('dry-run') ? 'would change' : 'changed')
            . ', ' . (self::rowCount($updates) - count($changes)) . ' already up to date.');

        if (!$this->option('dry-run') && $changes) {
            self::apply($changes);
        }

        return self::SUCCESS;
    }

    /**
     * Read and validate the CSV.
     *
     * @return array{0: array<int, array{key: string, value: string, code: string}>, 1: string[]}
     *               [updates keyed by line, errors]
     */
    public static function plan(string $path): array
    {
        if (!is_file($path)) {
            throw new \RuntimeException("{$path} not found.");
        }
        $fh = fopen($path, 'r');
        $first = (string) fgets($fh);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(fn($h) => mb_strtolower(trim((string) $h)), str_getcsv(rtrim($first, "\r\n"), $delim));

        $idCol = array_search('id', $header, true);
        $guidCol = array_search('guid', $header, true);
        if ($idCol === false && $guidCol === false) {
            fclose($fh);
            throw new \RuntimeException('The CSV needs an "Id" or a "GUID" column.');
        }
        $codeCols = [];
        foreach (self::CODE_COLUMNS as $name) {
            $i = array_search($name, $header, true);
            if ($i !== false) {
                $codeCols[] = $i;
            }
        }
        if (!$codeCols) {
            fclose($fh);
            throw new \RuntimeException('The CSV needs a category column: one of "' . implode('", "', self::CODE_COLUMNS) . '".');
        }

        $updates = [];
        $errors = [];
        $line = 1;
        while (($row = fgetcsv($fh, 0, $delim)) !== false) {
            $line++;
            if ($row === [null] || count(array_filter($row, fn($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $raw = '';
            foreach ($codeCols as $i) {
                if (trim((string) ($row[$i] ?? '')) !== '') {
                    $raw = trim((string) $row[$i]);
                    break;
                }
            }
            $id = $idCol !== false ? trim((string) ($row[$idCol] ?? '')) : '';
            [$key, $value] = $id !== '' ? ['Id', $id] : ['GUID', trim((string) ($row[$guidCol] ?? ''))];

            if ($value === '' || ($key === 'Id' && !ctype_digit($value))) {
                $errors[] = "Line {$line}: no valid Id or GUID.";
                continue;
            }
            if ($raw === '') {
                $errors[] = "Line {$line} ({$key} {$value}): no category given.";
                continue;
            }
            try {
                $code = PdtCategory::normaliseImported($raw);
            } catch (\RuntimeException $e) {
                $errors[] = "Line {$line} ({$key} {$value}): " . $e->getMessage();
                continue;
            }
            if (!DB::table('productdatatemplates')->where($key, $value)->exists()) {
                $errors[] = "Line {$line}: no PDT with {$key} {$value}.";
                continue;
            }
            $updates[$line] = ['key' => $key, 'value' => $value, 'code' => $code];
        }
        fclose($fh);

        return [$updates, $errors];
    }

    /** The rows whose category actually changes. */
    public static function changes(array $updates): array
    {
        $out = [];
        foreach ($updates as $u) {
            foreach (DB::table('productdatatemplates')->where($u['key'], $u['value'])->get(['Id', 'pdtNameEn', 'categoryCode']) as $r) {
                if ((string) $r->categoryCode !== $u['code']) {
                    $out[$r->Id] = ['Id' => $r->Id, 'name' => (string) $r->pdtNameEn, 'from' => (string) $r->categoryCode, 'to' => $u['code']];
                }
            }
        }

        return array_values($out);
    }

    public static function apply(array $changes): void
    {
        DB::transaction(function () use ($changes) {
            foreach ($changes as $c) {
                DB::table('productdatatemplates')->where('Id', $c['Id'])->update(['categoryCode' => $c['to']]);
            }
        });
    }

    private static function rowCount(array $updates): int
    {
        $n = 0;
        foreach ($updates as $u) {
            $n += DB::table('productdatatemplates')->where($u['key'], $u['value'])->count();
        }

        return $n;
    }
}
