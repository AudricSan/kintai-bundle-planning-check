<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lecture du planning (table `shifts` du noyau, en lecture seule : le bundle n'écrit jamais de shift) et calcul du jour
 * visé. Le jour visé est toujours calculé côté serveur, dans le fuseau du magasin : jamais pris dans une requête.
 */
final class Planning
{
    /** Le lendemain, jour local du magasin (Y-m-d), à l'instant donné. */
    public static function jourCible(string $fuseau, CarbonImmutable $maintenant): string
    {
        return $maintenant->setTimezone($fuseau)->addDay()->format('Y-m-d');
    }

    /**
     * Shifts d'un jour local d'un magasin (hors supprimés), triés par début ; heures converties dans le fuseau du magasin.
     *
     * @return list<array{id: int, employe: string, type: ?string, debut: string, fin: string, fin_lendemain: bool, pause_minutes: int, empreinte: string}>
     */
    public static function shifts(int $magasinId, string $date, string $fuseau): array
    {
        $lignes = DB::table('shifts as s')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->leftJoin('shift_types as t', 't.id', '=', 's.shift_type_id')
            ->where('s.store_id', $magasinId)
            ->where('s.date_locale', $date)
            ->whereNull('s.deleted_at')
            ->orderBy('s.debut_utc')->orderBy('s.id')
            ->get(['s.id', 's.user_id', 's.shift_type_id', 's.debut_utc', 's.fin_utc', 's.pause_minutes', 'u.nom as employe', 't.nom as type']);

        $resultat = [];

        foreach ($lignes as $ligne) {
            $debut = CarbonImmutable::parse((string) $ligne->debut_utc, 'UTC')->setTimezone($fuseau);
            $fin = CarbonImmutable::parse((string) $ligne->fin_utc, 'UTC')->setTimezone($fuseau);

            $resultat[] = [
                'id' => (int) $ligne->id,
                'employe' => (string) $ligne->employe,
                'type' => $ligne->type === null ? null : (string) $ligne->type,
                'debut' => $debut->format('H:i'),
                'fin' => $fin->format('H:i'),
                'fin_lendemain' => $fin->format('Y-m-d') !== $debut->format('Y-m-d'),
                'pause_minutes' => (int) $ligne->pause_minutes,
                // Empreinte d'un shift : change dès que l'employé, le type, les instants ou la pause changent.
                'empreinte' => implode('|', [(int) $ligne->id, (int) $ligne->user_id, (int) $ligne->shift_type_id, $ligne->debut_utc, $ligne->fin_utc, (int) $ligne->pause_minutes]),
            ];
        }

        return $resultat;
    }

    /**
     * Empreinte du planning d'un jour : change dès qu'un shift est ajouté, supprimé ou modifié.
     *
     * @param  list<array{empreinte: string}>  $shifts
     */
    public static function empreinte(array $shifts): string
    {
        $lignes = array_map(static fn (array $shift): string => $shift['empreinte'], $shifts);
        sort($lignes);

        return hash('sha256', implode("\n", $lignes));
    }
}
