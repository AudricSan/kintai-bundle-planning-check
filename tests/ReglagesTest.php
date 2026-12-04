<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Kintai\Bundles\PlanningCheck\PlanningCheckBundle;
use Kintai\Bundles\PlanningCheck\Reglages;
use Kintai\Bundles\PlanningCheck\VerifierPlannings;
use Kintai\Contract\Cron\TenantContext;
use PHPUnit\Framework\Attributes\DataProvider;

final class ReglagesTest extends TestCase
{
    public function test_un_magasin_sans_ligne_n_est_pas_active_et_a_les_valeurs_par_defaut(): void
    {
        $this->assertSame(['actif' => false, 'heure_rappel' => '08:00', 'heure_limite' => '12:00', 'jours' => [1, 2, 3, 4, 5, 6, 7]], Reglages::pour(10));
    }

    public function test_enregistrement_et_valeurs_conservees(): void
    {
        Reglages::enregistrer(10, ['actif' => true, 'heure_rappel' => '09:30', 'heure_limite' => '11:00', 'jours' => ['5', '1', '1']]);
        Reglages::enregistrer(10, ['actif' => false]);

        $this->assertSame(['actif' => false, 'heure_rappel' => '09:30', 'heure_limite' => '11:00', 'jours' => [1, 5]], Reglages::pour(10));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalides(): array
    {
        return [
            'heure invalide' => [['heure_limite' => '25:00'], 'heure_limite'],
            'format libre' => [['heure_rappel' => '8h'], 'heure_rappel'],
            'rappel après la limite' => [['heure_rappel' => '12:00', 'heure_limite' => '12:00'], 'heure_rappel'],
            'aucun jour' => [['jours' => []], 'jours'],
            'jour inconnu' => [['jours' => ['1', '8']], 'jours'],
        ];
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    #[DataProvider('invalides')]
    public function test_les_valeurs_invalides_sont_refusees_sans_rien_ecrire(array $donnees, string $champ): void
    {
        try {
            Reglages::enregistrer(10, $donnees);
            $this->fail('Réglage invalide accepté.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($champ, $e->errors());
        }

        $this->assertFalse(Reglages::pour(10)['actif']);
    }

    public function test_la_tache_cron_utilise_le_controle(): void
    {
        $this->magasin(10, 'America/New_York');
        $this->utilisateur(1, 'Gérant');
        $this->droits(1, ['planning_check.confirm'], 10);
        $this->affecter(1, 10);
        Reglages::enregistrer(10, ['actif' => true, 'heure_rappel' => '00:00', 'heure_limite' => '23:59']);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-10 15:00:00', 'UTC'));

        try {
            (new VerifierPlannings)->executer(new TenantContext('1', 'alpha'));
        } finally {
            CarbonImmutable::setTestNow();
        }

        $this->assertCount(1, $this->notifications->envois);
        $this->assertSame('planning-check:rappel', $this->notifications->envois[0]['type']);
        $this->assertSame('verifier', (new PlanningCheckBundle)->tachesCron()[0]->cle());
    }
}
