<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck\Tests;

use Kintai\Bundles\PlanningCheck\Acces;
use Kintai\Contract\Droits\DroitsMagasin;

/**
 * Le bundle lit ses droits dans le service `DroitsMagasin` du contrat (faux ici, même sémantique que le noyau) :
 * périmètre nul = rôle global, liste = magasins du rôle, liste vide = aucun droit.
 */
final class DroitsTest extends TestCase
{
    public function test_global_par_magasin_et_aucun_droit(): void
    {
        $this->droits(1, ['planning_check.view']);
        $this->droits(2, ['planning_check.view'], 10);

        $droits = app(DroitsMagasin::class);

        $this->assertNull($droits->magasinsPour(1, 'planning_check.view'));
        $this->assertTrue($droits->peut(1, 'planning_check.view', 99));
        $this->assertSame([10], $droits->magasinsPour(2, 'planning_check.view'));
        $this->assertTrue($droits->peut(2, 'planning_check.view', 10));
        $this->assertFalse($droits->peut(2, 'planning_check.view', 11));
        $this->assertFalse($droits->peut(2, 'planning_check.confirm', 10));
        $this->assertFalse($droits->peut(3, 'planning_check.view', 10));
        $this->assertSame([], $droits->magasinsPour(3, 'planning_check.view'));
    }

    public function test_le_bundle_se_sert_du_service_lie_au_conteneur(): void
    {
        $this->magasin(10);
        $this->magasin(11);
        $this->droits(1, ['planning_check.view'], 10);

        $this->assertSame([10], array_keys(Acces::magasinsLisibles(1)));

        // Le périmètre vient bien du service lié : un rôle global accordé ensuite élargit tout de suite.
        $this->droits(1, ['planning_check.confirm']);
        $this->assertSame([10, 11], array_keys(Acces::magasinsLisibles(1)));
    }

    public function test_lecture_et_confirmation_s_additionnent_dans_la_liste_des_magasins(): void
    {
        $this->magasin(10);
        $this->magasin(11);
        $this->magasin(12);
        $this->droits(1, ['planning_check.view'], 10);
        $this->droits(1, ['planning_check.confirm'], 11);

        $this->assertSame([10, 11], array_keys(Acces::magasinsLisibles(1)));
    }
}
