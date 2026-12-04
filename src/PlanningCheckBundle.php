<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck;

use Kintai\Contract\Bundle;
use Kintai\Contract\Navigation;

/**
 * Bundle officiel « validation du planning de demain » (révision 4 du contrat) : avant midi (heure locale du magasin), le
 * gérant confirme les shifts du lendemain ; le responsable reçoit la confirmation avec une page d'impression A4 du planning ;
 * sans confirmation à midi, il est prévenu (escalade). Les shifts sont lus dans la table `shifts` du noyau, jamais écrits.
 * Il ne dépend que du contrat (`Kintai\Contract`) et lit `users`, `stores`, `store_user`, `shifts`, `shift_types` et les
 * rôles du noyau par requêtes.
 */
final class PlanningCheckBundle extends Bundle
{
    public function routes(): string
    {
        return 'routes.php';
    }

    public function vues(): string
    {
        return 'resources/views';
    }

    public function langues(): string
    {
        return 'lang';
    }

    public function migrations(): string
    {
        return 'database/migrations';
    }

    /**
     * `view` : page, historique et impression (gérants et responsables) ; `confirm` : confirmer le planning et recevoir les
     * rappels (gérant) ; `receive` : recevoir confirmations et escalades (responsable) ; `settings` : régler un magasin.
     * Chaque droit s'évalue dans le magasin concerné.
     *
     * @return array<string, list<string>>
     */
    public function permissions(): array
    {
        return ['planning_check' => ['view', 'confirm', 'receive', 'settings']];
    }

    /** @return list<Navigation> */
    public function navigation(): array
    {
        return [new Navigation('planning_check.nav', 'index', 'planning_check.view', 35)];
    }

    /** @return list<VerifierPlannings> */
    public function tachesCron(): array
    {
        return [new VerifierPlannings];
    }

    /** @return list<TypeNotification> */
    public function typesNotification(): array
    {
        return [
            new TypeNotification('rappel', 'planning_check.type_rappel'),
            new TypeNotification('confirme', 'planning_check.type_confirme'),
            new TypeNotification('escalade', 'planning_check.type_escalade'),
        ];
    }
}
