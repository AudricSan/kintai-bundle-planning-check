<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck;

use Carbon\CarbonImmutable;
use Kintai\Contract\Cron\TacheCron;
use Kintai\Contract\Cron\TenantContext;

/**
 * Tâche cron du bundle : rappel au gérant et escalade au responsable, magasin par magasin dans leur fuseau. La fréquence
 * d'une tâche est évaluée dans le fuseau de l'application : une heure unique (« midi ») serait fausse pour les magasins
 * d'autres fuseaux. La tâche tourne donc toutes les 5 minutes et {@see Controle} compare l'heure locale de chaque magasin
 * à ses heures de rappel et limite. Idempotente : relancée, elle n'envoie rien de plus.
 */
final class VerifierPlannings implements TacheCron
{
    public function cle(): string
    {
        return 'verifier';
    }

    public function frequence(): string
    {
        return '*/5 * * * *';
    }

    public function executer(TenantContext $tenant): void
    {
        Controle::verifier(CarbonImmutable::now());
    }
}
