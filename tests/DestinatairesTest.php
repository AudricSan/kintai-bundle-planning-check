<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck\Tests;

use Kintai\Bundles\PlanningCheck\Destinataires;

final class DestinatairesTest extends TestCase
{
    public function test_les_gerants_sont_les_detenteurs_membres_actifs_du_magasin(): void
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

        // 2 : autre magasin ; 3 : rôle global, mais membre actif (écart assumé, voir ci-dessous) ; 4 : appartenance inactive ;
        // 5 : compte désactivé ; 6 : autre permission.
        $this->assertSame([1, 3], Destinataires::gerants('planning_check.confirm', 10));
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

    public function test_un_detenteur_non_membre_ou_membre_inactif_n_est_pas_gerant(): void
    {
        foreach ([1, 2, 3] as $id) {
            $this->utilisateur($id, "U{$id}");
        }
        $this->droits(1, ['planning_check.confirm'], 10);
        $this->droits(2, ['planning_check.confirm'], 10);
        $this->droits(3, ['planning_check.confirm'], 10);
        $this->affecter(1, 11);
        $this->affecter(2, 10, false);
        $this->affecter(3, 10);

        $this->assertSame([3], Destinataires::gerants('planning_check.confirm', 10));
        $this->assertSame([1, 2, 3], Destinataires::responsables('planning_check.confirm', 10));
    }

    public function test_un_role_global_membre_actif_du_magasin_recoit_les_rappels(): void
    {
        $this->utilisateur(1, 'Gérant');
        $this->utilisateur(2, 'Propriétaire');
        $this->utilisateur(3, 'Propriétaire hors magasin');
        $this->droits(1, ['planning_check.confirm'], 10);
        $this->droits(2, ['planning_check.confirm']);
        $this->droits(3, ['planning_check.confirm']);
        $this->affecter(1, 10);
        $this->affecter(2, 10);

        // Écart assumé : le rôle global est gérant des magasins où il est membre actif, et d'eux seuls.
        $this->assertSame([1, 2], Destinataires::gerants('planning_check.confirm', 10));
        $this->assertSame([], Destinataires::gerants('planning_check.confirm', 11));
    }
}
