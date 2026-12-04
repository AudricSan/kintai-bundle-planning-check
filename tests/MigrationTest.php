<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck\Tests;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MigrationTest extends TestCase
{
    public function test_les_tables_ont_les_colonnes_attendues(): void
    {
        $this->assertEqualsCanonicalizing(
            ['store_id', 'actif', 'heure_rappel', 'heure_limite', 'jours', 'created_at', 'updated_at'],
            Schema::getColumnListing('planning_check_reglages'),
        );
        $this->assertEqualsCanonicalizing(
            [
                'id', 'store_id', 'date_cible', 'statut', 'vide_confirme', 'nb_shifts', 'empreinte', 'confirme_par', 'confirme_le',
                'en_retard', 'rappel_le', 'escalade_le', 'created_at', 'updated_at',
            ],
            Schema::getColumnListing('planning_check_validations'),
        );
    }

    public function test_une_seule_validation_par_magasin_et_par_jour(): void
    {
        DB::table('planning_check_validations')->insert(['store_id' => 10, 'date_cible' => '2027-03-11']);
        DB::table('planning_check_validations')->insert(['store_id' => 11, 'date_cible' => '2027-03-11']);

        $this->expectException(QueryException::class);
        DB::table('planning_check_validations')->insert(['store_id' => 10, 'date_cible' => '2027-03-11']);
    }

    public function test_les_migrations_sont_prefixees_par_le_slug(): void
    {
        foreach (glob(dirname(__DIR__).'/database/migrations/*.php') ?: [] as $fichier) {
            $this->assertMatchesRegularExpression('/^\d{4}_\d{2}_\d{2}_\d{6}_planning_check_.+\.php$/', basename($fichier));
        }
    }

    public function test_la_migration_se_defait(): void
    {
        foreach (glob(dirname(__DIR__).'/database/migrations/*.php') ?: [] as $fichier) {
            (require $fichier)->down();
        }

        $this->assertFalse(Schema::hasTable('planning_check_validations'));
        $this->assertFalse(Schema::hasTable('planning_check_reglages'));
    }
}
