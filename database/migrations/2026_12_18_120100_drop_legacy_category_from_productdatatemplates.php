<?php

use App\Support\PdtCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration B: drop the old free-text ENUM column productdatatemplates.category, now that
 * every row has its code in categoryCode (migration A).
 *
 * Guards: does nothing if the column is already gone; refuses, changing nothing, while any
 * row has no valid two-digit categoryCode.
 *
 * down() re-creates the ENUM exactly as 2024_11_05_135200_add_category_to_productdatatemplates
 * created it (34 values, NULL, default 'Construção', after status) and fills it back from
 * categoryCode: each code becomes the first old value mapped to it, or 'Construção'.
 */
return new class extends Migration
{
    private const TABLE = 'productdatatemplates';

    /** The original ENUM values, in their original order. */
    private const ENUM = [
        'Construção', 'Material de Construção', 'Obras Geotécnicas', 'Escavação e Estabilização',
        'Fundação e Estacas', 'Estruturas de Retenção de Terra', 'Betão', 'Aço', 'Estruturas de Madeira',
        'Alvenaria e Tijolo', 'Materiais Compostos e Especializados', 'Paredes', 'Telhados', 'Revestimento',
        'Isolamento', 'Janelas', 'Portas', 'Divisórias', 'Tetos', 'Pisos', 'Tinta', 'Revestimentos de Parede',
        'Sanitário', 'Cozinha', 'Ferrovias', 'Vias Rodoviárias', 'Sistemas de HVAC', 'Sistemas Elétricos',
        'Plumbing', 'Proteção Contra Incêndio', 'Serviços Civis e de Utilidade', 'Infraestrutura de TI',
        'Obras e Paisagismo', 'Sistemas de Segurança e Proteção',
    ];

    public function up()
    {
        $t = self::TABLE;
        if (!Schema::hasColumn($t, 'category')) {
            return; // already dropped
        }
        if (!Schema::hasColumn($t, 'categoryCode')) {
            throw new \RuntimeException(
                "{$t}.categoryCode does not exist: run migration A (add_category_code_to_productdatatemplates) first. Nothing was changed."
            );
        }

        $bad = DB::table($t)->whereNull('categoryCode')->orWhereRaw("`categoryCode` NOT REGEXP '^[0-9]{2}$'")->pluck('Id');
        if ($bad->isNotEmpty()) {
            throw new \RuntimeException(sprintf(
                "Refusing to drop %s.category: %d row(s) have no valid two-digit categoryCode (Id %s). Fill them in, then migrate again. Nothing was changed.",
                $t, $bad->count(), $bad->take(20)->implode(', ') . ($bad->count() > 20 ? ', …' : '')
            ));
        }

        DB::statement("ALTER TABLE `{$t}` DROP COLUMN `category`");
    }

    public function down()
    {
        $t = self::TABLE;
        if (Schema::hasColumn($t, 'category')) {
            return;
        }

        $values = implode(',', array_map(fn($v) => DB::getPdo()->quote($v), self::ENUM));
        DB::statement("ALTER TABLE `{$t}` ADD COLUMN `category` ENUM({$values}) NULL DEFAULT 'Construção' AFTER `status`");

        // Reverse mapping: first old value listed for each code.
        $back = [];
        foreach (PdtCategory::LEGACY as $old => $code) {
            $back[$code] = $back[$code] ?? $old;
        }
        foreach ($back as $code => $old) {
            DB::update("UPDATE `{$t}` SET `category` = ? WHERE `categoryCode` = ?", [$old, (string) $code]);
        }
        $codes = array_keys($back);
        DB::update(
            "UPDATE `{$t}` SET `category` = 'Construção' WHERE `categoryCode` IS NULL OR `categoryCode` NOT IN ("
            . implode(',', array_fill(0, count($codes), '?')) . ')',
            array_map('strval', $codes)
        );
    }
};
