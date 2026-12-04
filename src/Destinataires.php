<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck;

use Illuminate\Support\Facades\DB;
use Kintai\Contract\Droits\DetenteursMagasin;

/**
 * Destinataires d'un envoi (gérants, responsables d'un magasin). La liste des détenteurs d'une clé vient du contrat
 * (`DetenteursMagasin`, révision 7) : comptes actifs de l'organisation, rôle propre au magasin ou rôle global.
 *
 * Écart assumé avec l'ancien bundle : les gérants sont les détenteurs du contrat qui sont aussi membres actifs du magasin
 * (`store_user.actif`). Un propriétaire à rôle global qui est membre actif du magasin devient donc destinataire des rappels
 * (avant : seuls les rôles limités au magasin comptaient).
 */
final class Destinataires
{
    /**
     * Gérants d'un magasin : détenteurs de la clé (contrat) qui sont membres actifs de ce magasin, par identifiant croissant.
     *
     * @return list<int>
     */
    public static function gerants(string $cle, int $magasinId): array
    {
        $membres = array_map(intval(...), DB::table('store_user')
            ->where('store_id', $magasinId)->where('actif', true)->pluck('user_id')->all());

        $ids = array_values(array_intersect(self::responsables($cle, $magasinId), $membres));
        sort($ids);

        return $ids;
    }

    /**
     * Responsables d'un magasin : détenteurs de la clé sur ce magasin (rôle limité au magasin ou global), tels que le
     * contrat les renvoie.
     *
     * @return list<int>
     */
    public static function responsables(string $cle, int $magasinId): array
    {
        return app(DetenteursMagasin::class)->detenteurs($cle, $magasinId);
    }
}
