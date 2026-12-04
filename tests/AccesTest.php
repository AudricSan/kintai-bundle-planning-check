<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck\Tests;

use Kintai\Bundles\PlanningCheck\Acces;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Périmètre par magasin : 404 hors périmètre (même réponse qu'un magasin inconnu), 403 sans droit d'action. */
final class AccesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->magasin(10);
        $this->magasin(11);
        $this->magasin(12, 'Europe/Paris', '2027-01-01 00:00:00');
        $this->droits(1, ['planning_check.view', 'planning_check.confirm'], 10);
        $this->droits(2, ['planning_check.view'], 10);
        $this->droits(3, ['planning_check.view', 'planning_check.confirm', 'planning_check.settings']);
    }

    public function test_les_magasins_lisibles_sont_ceux_du_perimetre(): void
    {
        $this->assertSame([10], array_keys(Acces::magasinsLisibles(1)));
        $this->assertSame([10, 11], array_keys(Acces::magasinsLisibles(3)), 'global : tous, sauf supprimé');
        $this->assertSame([], Acces::magasinsLisibles(9));
    }

    public function test_hors_perimetre_ou_inconnu_repond_404_sans_distinction(): void
    {
        foreach ([11, 12, 99] as $magasin) {
            try {
                Acces::ouvrir(1, $magasin);
                $this->fail("Magasin {$magasin} ouvert.");
            } catch (NotFoundHttpException $e) {
                $this->assertSame('Introuvable.', $e->getMessage());
            }
        }

        $this->expectException(NotFoundHttpException::class);
        Acces::ouvrir(9, 10);
    }

    public function test_droit_d_action_manquant_dans_un_magasin_lisible_est_403(): void
    {
        $this->assertSame(10, Acces::ouvrir(1, 10, 'confirm')['id']);
        $this->assertSame(11, Acces::ouvrir(3, 11, 'settings')['id']);

        $this->expectException(AccessDeniedHttpException::class);
        Acces::ouvrir(2, 10, 'confirm');
    }

    public function test_un_droit_limite_a_un_autre_magasin_n_ouvre_rien(): void
    {
        $this->droits(4, ['planning_check.confirm'], 11);

        $this->expectException(NotFoundHttpException::class);
        Acces::ouvrir(4, 10, 'confirm');
    }
}
