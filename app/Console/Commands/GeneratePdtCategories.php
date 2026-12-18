<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * The one generator for the PDT category list.
 *
 * pdt_categories.csv (repository root: code, label_en, label_pt, scope) is the source of
 * truth. This command copies it verbatim into config/pdt_categories.php, the file the app
 * reads. Edit the CSV, then run:
 *
 *     php artisan pdt:categories-generate
 *
 * `--check` writes nothing and fails when the config no longer matches the CSV (the test
 * suite runs the same comparison, so the two cannot drift unnoticed).
 */
class GeneratePdtCategories extends Command
{
    protected $signature = 'pdt:categories-generate {--check : Only report whether config/pdt_categories.php matches the CSV}';

    protected $description = 'Generate config/pdt_categories.php from pdt_categories.csv';

    public const SCOPES = ['general', 'cpr', 'platform'];

    public static function csvPath(): string
    {
        return base_path('pdt_categories.csv');
    }

    public static function configPath(): string
    {
        return config_path('pdt_categories.php');
    }

    /**
     * Parse the CSV into code => ['en' => ..., 'pt' => ..., 'scope' => ...], sorted by code.
     *
     * @return array<string, array{en: string, pt: string, scope: string}>
     */
    public static function parse(string $path): array
    {
        if (!is_file($path)) {
            throw new \RuntimeException("{$path} not found.");
        }
        $fh = fopen($path, 'r');
        $header = fgetcsv($fh);
        if ($header !== false && isset($header[0])) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]); // tolerate a UTF-8 BOM
        }
        if ($header !== ['code', 'label_en', 'label_pt', 'scope']) {
            fclose($fh);
            throw new \RuntimeException('pdt_categories.csv must have the columns code,label_en,label_pt,scope.');
        }

        $out = [];
        $line = 1;
        while (($row = fgetcsv($fh)) !== false) {
            $line++;
            if ($row === [null] || $row === ['']) {
                continue; // blank line
            }
            [$code, $en, $pt, $scope] = array_pad($row, 4, '');
            if (!preg_match('/^\d{2}$/', $code)) {
                throw new \RuntimeException("Line {$line}: code '{$code}' is not two digits.");
            }
            if (isset($out[$code])) {
                throw new \RuntimeException("Line {$line}: code {$code} appears twice.");
            }
            if (trim($en) === '' || trim($pt) === '') {
                throw new \RuntimeException("Line {$line}: code {$code} needs both an English and a Portuguese label.");
            }
            if (!in_array($scope, self::SCOPES, true)) {
                throw new \RuntimeException("Line {$line}: scope '{$scope}' must be one of " . implode(', ', self::SCOPES) . '.');
            }
            $out[$code] = ['en' => $en, 'pt' => $pt, 'scope' => $scope];
        }
        fclose($fh);
        ksort($out, SORT_STRING);

        return $out;
    }

    /** The PHP source of config/pdt_categories.php for a parsed list. */
    public static function render(array $categories): string
    {
        $q = fn(string $s) => "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $s) . "'";
        $php = "<?php\n\n"
            . "// GENERATED from pdt_categories.csv by `php artisan pdt:categories-generate`.\n"
            . "// Do not edit by hand: change the CSV and run the command again.\n"
            . "//\n"
            . "// 00 is reserved for the Master PDT; 01-36 are the product families of Annex VII of\n"
            . "// Regulation (EU) 2024/3110 (CPR); 37-40 are platform categories for templates\n"
            . "// outside the CPR. productdatatemplates.categoryCode stores the code.\n\n"
            . "return [\n";
        foreach ($categories as $code => $c) {
            $php .= '    ' . $q((string) $code) . ' => ['
                . "'en' => " . $q($c['en']) . ', '
                . "'pt' => " . $q($c['pt']) . ', '
                . "'scope' => " . $q($c['scope']) . "],\n";
        }

        return $php . "];\n";
    }

    /**
     * Whether a config file's contents are what render() makes. Line endings are ignored:
     * a Windows checkout (core.autocrlf) turns the committed LF file into CRLF.
     */
    public static function matches(?string $current, string $expected): bool
    {
        return $current !== null && str_replace("\r\n", "\n", $current) === $expected;
    }

    public function handle(): int
    {
        try {
            $expected = self::render(self::parse(self::csvPath()));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $current = is_file(self::configPath()) ? file_get_contents(self::configPath()) : null;
        if ($this->option('check')) {
            if (self::matches($current, $expected)) {
                $this->info('config/pdt_categories.php matches pdt_categories.csv.');

                return self::SUCCESS;
            }
            $this->error('config/pdt_categories.php is out of date: run php artisan pdt:categories-generate.');

            return self::FAILURE;
        }

        file_put_contents(self::configPath(), $expected);
        $this->info('Wrote config/pdt_categories.php (' . substr_count($expected, "'scope'") . ' categories).');
        $this->line('If the config is cached, run php artisan config:clear.');

        return self::SUCCESS;
    }
}
