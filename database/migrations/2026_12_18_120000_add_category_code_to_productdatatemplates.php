<?php

use App\Support\PdtCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration A: productdatatemplates.categoryCode, the PDT category as a two-character code
 * ('00'..'40', labels in config/pdt_categories.php).
 *
 * Idempotent, because on production the column is created and filled by hand (SQL) before
 * this code is deployed:
 *   - the column is added only when it does not exist (CHAR(2), nullable, after category,
 *     indexed); an existing column only gets the index if it has none;
 *   - only NULL codes are filled: from the old ENUM column `category` with the old-name
 *     mapping (PdtCategory::LEGACY), anything unmapped => '00'. An existing code is never
 *     overwritten;
 *   - then the column becomes NOT NULL DEFAULT '00'.
 *
 * The old `category` column is left alone here; migration B
 * (drop_legacy_category_from_productdatatemplates) removes it.
 */
return new class extends Migration
{
    private const TABLE = 'productdatatemplates';

    public function up()
    {
        $t = self::TABLE;
        $hasLegacy = Schema::hasColumn($t, 'category');

        if (!Schema::hasColumn($t, 'categoryCode')) {
            Schema::table($t, function (Blueprint $table) use ($hasLegacy) {
                $col = $table->char('categoryCode', 2)->nullable();
                $col->after($hasLegacy ? 'category' : 'status');
                $table->index('categoryCode');
            });
        } elseif (!DB::select("SHOW INDEX FROM `{$t}` WHERE Column_name = 'categoryCode'")) {
            Schema::table($t, fn(Blueprint $table) => $table->index('categoryCode'));
        }

        // Fill missing codes only. BINARY: an exact match, not the accent-insensitive collation.
        if ($hasLegacy) {
            foreach (PdtCategory::LEGACY as $old => $code) {
                DB::update(
                    "UPDATE `{$t}` SET `categoryCode` = ? WHERE `categoryCode` IS NULL AND BINARY `category` = BINARY ?",
                    [$code, $old]
                );
            }
        }
        DB::update("UPDATE `{$t}` SET `categoryCode` = '00' WHERE `categoryCode` IS NULL");

        DB::statement("ALTER TABLE `{$t}` MODIFY `categoryCode` CHAR(2) NOT NULL DEFAULT '00'");
    }

    /**
     * Deliberately a no-op. On production the column existed before this migration ran
     * (it was added by hand), so dropping it here could remove data this migration never
     * created. To remove the column on a development database:
     *     ALTER TABLE productdatatemplates DROP COLUMN categoryCode;
     */
    public function down()
    {
    }
};
