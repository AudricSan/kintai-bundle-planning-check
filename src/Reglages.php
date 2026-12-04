<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Réglages d'un magasin : activation, heure du rappel au gérant, heure limite (midi par défaut) et jours concernés. Les
 * heures sont celles du magasin (son fuseau), au format H:i. Un magasin sans ligne n'est pas activé.
 */
final class Reglages
{
    public const HEURE_RAPPEL = '08:00';

    public const HEURE_LIMITE = '12:00';

    /**
     * @return array{actif: bool, heure_rappel: string, heure_limite: string, jours: list<int>}
     */
    public static function pour(int $magasinId): array
    {
        $ligne = DB::table('planning_check_reglages')->where('store_id', $magasinId)->first();

        return [
            'actif' => $ligne !== null && (bool) $ligne->actif,
            'heure_rappel' => $ligne === null ? self::HEURE_RAPPEL : (string) $ligne->heure_rappel,
            'heure_limite' => $ligne === null ? self::HEURE_LIMITE : (string) $ligne->heure_limite,
            'jours' => $ligne === null ? [1, 2, 3, 4, 5, 6, 7] : self::jours((string) $ligne->jours),
        ];
    }

    /**
     * Enregistre les réglages (les champs absents gardent leur valeur actuelle).
     *
     * @param  array<string, mixed>  $donnees
     *
     * @throws ValidationException
     */
    public static function enregistrer(int $magasinId, array $donnees): void
    {
        $actuel = self::pour($magasinId);
        $rappel = array_key_exists('heure_rappel', $donnees) ? trim((string) $donnees['heure_rappel']) : $actuel['heure_rappel'];
        $limite = array_key_exists('heure_limite', $donnees) ? trim((string) $donnees['heure_limite']) : $actuel['heure_limite'];
        $jours = array_key_exists('jours', $donnees) ? array_values(array_unique(array_map(intval(...), (array) $donnees['jours']))) : $actuel['jours'];
        sort($jours);
        $erreurs = [];

        foreach (['heure_rappel' => $rappel, 'heure_limite' => $limite] as $champ => $heure) {
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $heure) !== 1) {
                $erreurs[$champ] = __('planning_check.error_heure');
            }
        }

        if ($erreurs === [] && $rappel >= $limite) {
            $erreurs['heure_rappel'] = __('planning_check.error_rappel_apres_limite');
        }

        if ($jours === [] || array_diff($jours, [1, 2, 3, 4, 5, 6, 7]) !== []) {
            $erreurs['jours'] = __('planning_check.error_jours');
        }

        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        $maintenant = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
        $valeurs = [
            'actif' => array_key_exists('actif', $donnees) ? ! empty($donnees['actif']) : $actuel['actif'],
            'heure_rappel' => $rappel,
            'heure_limite' => $limite,
            'jours' => implode(',', $jours),
            'updated_at' => $maintenant,
        ];

        if (DB::table('planning_check_reglages')->where('store_id', $magasinId)->exists()) {
            DB::table('planning_check_reglages')->where('store_id', $magasinId)->update($valeurs);
        } else {
            DB::table('planning_check_reglages')->insert($valeurs + ['store_id' => $magasinId, 'created_at' => $maintenant]);
        }
    }

    /** @return list<int> */
    private static function jours(string $liste): array
    {
        $jours = array_values(array_filter(array_map(intval(...), explode(',', $liste)), static fn (int $j): bool => $j >= 1 && $j <= 7));

        return $jours === [] ? [1, 2, 3, 4, 5, 6, 7] : $jours;
    }
}
