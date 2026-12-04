<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kintai\Bundles\PlanningCheck\Controle;
use Kintai\Bundles\PlanningCheck\Reglages;
use RuntimeException;

/**
 * Rappel au gérant, escalade au responsable et confirmation. Instant de référence : 2027-03-10 14:00 UTC, soit 09:00 à
 * New York (magasin 11, jour visé le 11) et 23:00 à Tokyo (magasin 10, après midi, jour visé le 11).
 */
final class ControleTest extends TestCase
{
    private const INSTANT = '2027-03-10 14:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->magasin(10, 'Asia/Tokyo');
        $this->magasin(11, 'America/New_York');
        foreach ([1 => 'Gérant Tokyo', 2 => 'Gérant New York', 3 => 'Responsable Tokyo', 4 => 'Responsable New York', 5 => 'Propriétaire'] as $id => $nom) {
            $this->utilisateur($id, $nom);
        }
        $this->droits(1, ['planning_check.view', 'planning_check.confirm'], 10);
        $this->droits(2, ['planning_check.view', 'planning_check.confirm'], 11);
        $this->droits(3, ['planning_check.view', 'planning_check.receive'], 10);
        $this->droits(4, ['planning_check.view', 'planning_check.receive'], 11);
        $this->droits(5, ['planning_check.view', 'planning_check.confirm', 'planning_check.receive']);
        $this->affecter(1, 10);
        $this->affecter(2, 11);

        foreach ([10, 11] as $magasin) {
            Reglages::enregistrer($magasin, ['actif' => '1', 'heure_rappel' => '08:00', 'heure_limite' => '12:00', 'jours' => ['1', '2', '3', '4', '5', '6', '7']]);
        }
    }

    private function a(string $instantUtc): CarbonImmutable
    {
        return CarbonImmutable::parse($instantUtc, 'UTC');
    }

    /** @return list<array{destinataires: list<int>, type: string, titre: string, params: array<string, scalar|null>, chemin: string}> */
    private function envois(string $type): array
    {
        return array_values(array_filter($this->notifications->envois, static fn (array $e): bool => $e['type'] === $type));
    }

    public function test_rappel_dans_un_magasin_escalade_dans_l_autre_sans_croisement(): void
    {
        $bilan = Controle::verifier($this->a(self::INSTANT));

        $this->assertSame(['rappels' => 1, 'escalades' => 1], $bilan);

        $rappels = $this->envois('planning-check:rappel');
        $this->assertCount(1, $rappels);
        $this->assertSame([2], $rappels[0]['destinataires'], 'le gérant de New York seul, ni le propriétaire ni le gérant de Tokyo');
        $this->assertSame('2027-03-11', $rappels[0]['params']['date']);
        $this->assertSame('Magasin 11', $rappels[0]['params']['magasin']);
        $this->assertSame('/extensions/planning-check/magasins/11', $rappels[0]['chemin']);

        $escalades = $this->envois('planning-check:escalade');
        $this->assertCount(1, $escalades);
        $this->assertSame([3, 5], $escalades[0]['destinataires'], 'responsable de Tokyo et propriétaire, pas celui de New York');
        $this->assertSame('2027-03-11', $escalades[0]['params']['date']);
        $this->assertSame('/extensions/planning-check/magasins/10', $escalades[0]['chemin']);

        $this->assertSame('escalade', DB::table('planning_check_validations')->where('store_id', 10)->value('statut'));
        $this->assertSame('en_attente', DB::table('planning_check_validations')->where('store_id', 11)->value('statut'));
    }

    public function test_une_double_execution_n_envoie_rien_de_plus(): void
    {
        Controle::verifier($this->a(self::INSTANT));
        $apres = count($this->notifications->envois);

        $this->assertSame(['rappels' => 0, 'escalades' => 0], Controle::verifier($this->a('2027-03-10 14:05:00')));
        $this->assertCount($apres, $this->notifications->envois);
        $this->assertSame(2, DB::table('planning_check_validations')->count());
    }

    public function test_rien_avant_l_heure_du_rappel(): void
    {
        // 12:00 UTC = 07:00 à New York ; Tokyo : 21:00 (escalade).
        $bilan = Controle::verifier($this->a('2027-03-10 12:00:00'));

        $this->assertSame(['rappels' => 0, 'escalades' => 1], $bilan);
        $this->assertNull(DB::table('planning_check_validations')->where('store_id', 11)->first(), 'aucune ligne créée avant le rappel');
    }

    /** @return array{rappels: int, escalades: int} */
    private function verifierA(string $instantUtc): array
    {
        return Controle::verifier($this->a($instantUtc));
    }

    private function desactiver(int $magasinId): void
    {
        DB::table('planning_check_reglages')->where('store_id', $magasinId)->update(['actif' => false]);
    }

    public function test_l_escalade_se_declenche_a_midi_pile_et_apres_un_cron_en_retard(): void
    {
        $this->desactiver(10);

        // New York : 16:59 UTC = 11:59 (rappel), 17:00 UTC = 12:00 pile (escalade, pas de second rappel).
        $this->assertSame(['rappels' => 1, 'escalades' => 0], Controle::verifier($this->a('2027-03-10 16:59:00')));
        $this->assertSame(['rappels' => 0, 'escalades' => 1], Controle::verifier($this->a('2027-03-10 17:00:00')));
        $this->assertCount(1, $this->envois('planning-check:rappel'));
        $this->assertCount(1, $this->envois('planning-check:escalade'));

        // Autre jour, premier passage du cron à 13:30 locales : escalade directe, aucun rappel tardif.
        $this->notifications->envois = [];
        $this->assertSame(['rappels' => 0, 'escalades' => 1], Controle::verifier($this->a('2027-03-11 18:30:00')));
        $this->assertSame([], $this->envois('planning-check:rappel'));
    }

    public function test_jour_non_ouvre_magasin_inactif_ou_supprime_sont_ignores(): void
    {
        // Le 11 mars 2027 est un jeudi (4), le 12 un vendredi (5) : seuls lundi à mercredi sont concernés.
        Reglages::enregistrer(10, ['actif' => '1', 'heure_rappel' => '08:00', 'heure_limite' => '12:00', 'jours' => ['1', '2', '3']]);
        Reglages::enregistrer(11, ['actif' => '1', 'heure_rappel' => '08:00', 'heure_limite' => '12:00', 'jours' => ['1', '2', '3']]);
        $this->assertSame(['rappels' => 0, 'escalades' => 0], Controle::verifier($this->a(self::INSTANT)));

        Reglages::enregistrer(10, ['actif' => '1', 'jours' => ['1', '2', '3', '4', '5', '6', '7']]);
        Reglages::enregistrer(11, ['actif' => '1', 'jours' => ['1', '2', '3', '4', '5', '6', '7']]);
        DB::table('stores')->where('id', 10)->update(['deleted_at' => '2027-01-01 00:00:00']);
        DB::table('stores')->where('id', 11)->update(['actif' => false]);
        $this->assertSame(['rappels' => 0, 'escalades' => 0], $this->verifierA(self::INSTANT));

        $this->assertSame([], $this->notifications->envois);
    }

    public function test_un_magasin_sans_reglage_actif_est_ignore(): void
    {
        $this->desactiver(10);
        $this->desactiver(11);
        $this->magasin(12);

        $this->assertSame(['rappels' => 0, 'escalades' => 0], Controle::verifier($this->a(self::INSTANT)));
    }

    public function test_une_confirmation_arrete_le_rappel_et_l_escalade_et_previent_les_responsables(): void
    {
        $this->utilisateur(7, 'Employé');
        $this->shift(1, 11, 7, '2027-03-11', '2027-03-11 14:00', '2027-03-11 22:00');

        $validation = Controle::confirmer(2, 11, false, $this->a(self::INSTANT));

        $this->assertSame('confirme', $validation['statut']);
        $this->assertSame(1, $validation['nb_shifts']);
        $this->assertFalse((bool) $validation['en_retard']);
        $this->assertSame(2, (int) $validation['confirme_par']);

        $confirmations = $this->envois('planning-check:confirme');
        $this->assertCount(1, $confirmations);
        $this->assertSame([4, 5], $confirmations[0]['destinataires']);
        $this->assertSame('/extensions/planning-check/validations/'.$validation['id'].'/impression', $confirmations[0]['chemin']);

        // Après midi à New York : plus de rappel ni d'escalade pour ce magasin.
        $this->desactiver(10);
        $this->assertSame(['rappels' => 0, 'escalades' => 0], Controle::verifier($this->a('2027-03-10 18:00:00')));
    }

    public function test_sans_shift_il_faut_confirmer_explicitement_aucun_shift(): void
    {
        try {
            Controle::confirmer(2, 11, false, $this->a(self::INSTANT));
            $this->fail('La confirmation sans shift doit être explicite.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('vide', $e->errors());
        }
        $this->assertSame([], $this->envois('planning-check:confirme'));

        $validation = Controle::confirmer(2, 11, true, $this->a(self::INSTANT));

        $this->assertTrue((bool) $validation['vide_confirme']);
        $this->assertSame(0, $validation['nb_shifts']);
    }

    public function test_une_seconde_confirmation_est_refusee_sans_nouvel_envoi(): void
    {
        Controle::confirmer(2, 11, true, $this->a(self::INSTANT));

        try {
            Controle::confirmer(2, 11, true, $this->a(self::INSTANT));
            $this->fail('Deuxième confirmation acceptée.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('statut', $e->errors());
        }

        $this->assertCount(1, $this->envois('planning-check:confirme'));
    }

    public function test_une_confirmation_tardive_apres_escalade_est_marquee_en_retard(): void
    {
        Controle::verifier($this->a(self::INSTANT));
        $this->notifications->envois = [];

        // Tokyo : escaladé pour le 11 ; le gérant confirme ensuite.
        $validation = Controle::confirmer(1, 10, true, $this->a('2027-03-10 14:30:00'));

        $this->assertSame('confirme', $validation['statut']);
        $this->assertTrue((bool) $validation['en_retard']);
        $this->assertNotNull($validation['escalade_le']);
        $this->assertSame([3, 5], $this->envois('planning-check:confirme')[0]['destinataires']);
        $this->assertSame('2027-03-11', $this->envois('planning-check:confirme')[0]['params']['date']);
    }

    public function test_confirmer_un_magasin_desactive_ou_inconnu_est_refuse(): void
    {
        $this->desactiver(11);

        foreach ([11, 99] as $magasin) {
            try {
                Controle::confirmer(2, $magasin, true, $this->a(self::INSTANT));
                $this->fail('Confirmation acceptée.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('magasin', $e->errors());
            }
        }
        $this->assertSame(0, DB::table('planning_check_validations')->count());
    }

    public function test_un_envoi_en_echec_libere_la_reservation_et_sera_retente(): void
    {
        $this->notifications->echoue = true;

        try {
            Controle::verifier($this->a(self::INSTANT));
            $this->fail('L\'échec d\'envoi doit remonter à l\'exécuteur.');
        } catch (RuntimeException) {
            // Attendu.
        }

        $this->assertNull(DB::table('planning_check_validations')->where('store_id', 11)->value('rappel_le'));
        $this->assertSame('en_attente', DB::table('planning_check_validations')->where('store_id', 10)->value('statut'));
        $this->assertNull(DB::table('planning_check_validations')->where('store_id', 10)->value('escalade_le'));

        $this->notifications->echoue = false;
        $this->assertSame(['rappels' => 1, 'escalades' => 1], Controle::verifier($this->a('2027-03-10 14:05:00')));
    }

    public function test_l_echec_d_un_magasin_n_arrete_pas_les_autres_et_le_journal_est_sobre(): void
    {
        DB::table('stores')->where('id', 10)->update(['fuseau' => 'Mars/Olympus']);

        try {
            Controle::verifier($this->a(self::INSTANT));
            $this->fail('L\'échec doit être relevé à la fin.');
        } catch (RuntimeException) {
            // Attendu : relevé pour que l'exécuteur le compte.
        }

        $this->assertCount(1, $this->envois('planning-check:rappel'), 'le magasin 11 est traité malgré le magasin 10');
        $this->assertTrue($this->journal->hasWarningThatContains('magasin #10'));
        $this->assertFalse($this->journal->hasWarningThatContains('Olympus'), 'jamais le message de l\'exception');
        $this->assertTrue($this->journal->hasWarningThatContains('Exception'));
    }

    public function test_une_confirmation_reste_valable_si_la_notification_echoue(): void
    {
        $this->notifications->echoue = true;

        $validation = Controle::confirmer(2, 11, true, $this->a(self::INSTANT));

        $this->assertSame('confirme', $validation['statut']);
        $this->assertTrue($this->journal->hasWarningThatContains('magasin #11'));
    }
}
