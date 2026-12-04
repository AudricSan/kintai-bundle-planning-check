<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck\Tests;

use Kintai\Bundles\PlanningCheck\Destinataires;

final class DestinatairesTest extends TestCase
{
    public function test_les_gerants_sont_limites_au_magasin_membres_et_actifs(): void
    {
        foreach ([1, 2, 3, 4, 5, 6] as $id) {
            $this->utilisateur($id, "U{$id}", $id !== 5);
        }
        $this->droits(1, ['planning_check.confirm'], 10);
        $this->droits(2, ['planning_check.confirm'], 11);
        $this->droits(3, ['planning_check.confirm']);
        $this->droits(4, ['planning_check.confirm'], 10);
        $this->droits(5, ['planning_check.confirm'], 10);
        $this->droits(6, ['planning_check.view'], 10);
        $this->affecter(1, 10);
        $this->affecter(2, 11);
        $this->affecter(3, 10);
        $this->affecter(4, 10, false);
        $this->affecter(5, 10);
        $this->affecter(6, 10);

        // 2 : autre magasin ; 3 : rôle global ; 4 : appartenance inactive ; 5 : compte désactivé ; 6 : autre permission.
        $this->assertSame([1], Destinataires::gerants('planning_check.confirm', 10));
        $this->assertSame([2], Destinataires::gerants('planning_check.confirm', 11));
    }

    public function test_les_responsables_incluent_les_roles_globaux_pas_les_autres_magasins(): void
    {
        foreach ([1, 2, 3, 4] as $id) {
            $this->utilisateur($id, "U{$id}", $id !== 4);
        }
        $this->droits(1, ['planning_check.receive'], 10);
        $this->droits(2, ['planning_check.receive'], 11);
        $this->droits(3, ['planning_check.receive']);
        $this->droits(4, ['planning_check.receive']);

        $this->assertSame([1, 3], Destinataires::responsables('planning_check.receive', 10));
        $this->assertSame([2, 3], Destinataires::responsables('planning_check.receive', 11));
    }
}
