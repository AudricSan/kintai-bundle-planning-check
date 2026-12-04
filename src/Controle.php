<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck;

use Carbon\CarbonImmutable;
use Illuminate\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Kintai\Contract\Notifications\Notificateur;
use RuntimeException;
use Throwable;

/**
 * Cycle de la confirmation du planning de demain, magasin par magasin, chacun dans son fuseau :
 *  - rappel au gérant (une fois) entre l'heure du rappel et l'heure limite ;
 *  - escalade au responsable (une fois) dès l'heure limite si rien n'est confirmé ;
 *  - confirmation par le gérant, qui prévient le responsable (page d'impression du planning).
 * Idempotence : chaque envoi est réservé par une mise à jour conditionnelle (la colonne doit encore être nulle) et n'est
 * fait que si cette mise à jour a touché une ligne ; si l'envoi échoue, la réservation est levée pour un nouvel essai.
 */
final class Controle
{
    public const EN_ATTENTE = 'en_attente';

    public const CONFIRME = 'confirme';

    public const ESCALADE = 'escalade';

    private const TYPE_RAPPEL = 'planning-check:rappel';

    private const TYPE_CONFIRME = 'planning-check:confirme';

    private const TYPE_ESCALADE = 'planning-check:escalade';

    /**
     * Passe en revue les magasins activés (appelé par la tâche cron). L'échec d'un magasin n'arrête pas les autres : il est
     * journalisé (identifiant et classe d'exception seulement) puis relevé à la fin pour que l'exécuteur du noyau le compte.
     *
     * @return array{rappels: int, escalades: int}
     *
     * @throws RuntimeException
     */
    public static function verifier(CarbonImmutable $maintenant): array
    {
        $bilan = ['rappels' => 0, 'escalades' => 0];
        $echecs = 0;

        $magasins = DB::table('stores as s')
            ->join('planning_check_reglages as r', 'r.store_id', '=', 's.id')
            ->where('r.actif', true)
            ->where('s.actif', true)
            ->whereNull('s.deleted_at')
            ->orderBy('s.id')
            ->get(['s.id', 's.nom', 's.fuseau']);

        foreach ($magasins as $magasin) {
            try {
                $resultat = self::verifierMagasin((int) $magasin->id, (string) $magasin->nom, (string) $magasin->fuseau, $maintenant);
                $bilan['rappels'] += $resultat['rappels'];
                $bilan['escalades'] += $resultat['escalades'];
            } catch (Throwable $e) {
                $echecs++;
                Log::warning("planning-check : magasin #{$magasin->id} non traité (".$e::class.').');
            }
        }

        if ($echecs > 0) {
            throw new RuntimeException("planning-check : {$echecs} magasin(s) non traité(s).");
        }

        return $bilan;
    }

    /**
     * Le gérant confirme le planning de demain (jour visé calculé ici, jamais fourni par l'appelant). Une confirmation tardive
     * (après l'escalade ou l'heure limite) est acceptée et marquée « en retard ». Les droits sont contrôlés par l'appelant.
     *
     * @return array<string, mixed> la validation après confirmation
     *
     * @throws ValidationException
     */
    public static function confirmer(int $utilisateurId, int $magasinId, bool $vide, CarbonImmutable $maintenant): array
    {
        $magasin = self::magasinActif($magasinId);

        if ($magasin === null || ! Reglages::pour($magasinId)['actif']) {
            throw ValidationException::withMessages(['magasin' => __('planning_check.error_magasin')]);
        }

        $reglages = Reglages::pour($magasinId);
        $date = Planning::jourCible($magasin['fuseau'], $maintenant);
        $validation = self::assurer($magasinId, $date, $maintenant);

        if ($validation['statut'] === self::CONFIRME) {
            throw ValidationException::withMessages(['statut' => __('planning_check.error_deja_confirme')]);
        }

        $shifts = Planning::shifts($magasinId, $date, $magasin['fuseau']);

        if ($shifts === [] && ! $vide) {
            throw ValidationException::withMessages(['vide' => __('planning_check.error_aucun_shift')]);
        }

        $heureLocale = $maintenant->setTimezone($magasin['fuseau'])->format('H:i');
        $touchees = DB::table('planning_check_validations')
            ->where('id', $validation['id'])
            ->whereIn('statut', [self::EN_ATTENTE, self::ESCALADE])
            ->update([
                'statut' => self::CONFIRME,
                'vide_confirme' => $shifts === [],
                'nb_shifts' => count($shifts),
                'empreinte' => Planning::empreinte($shifts),
                'confirme_par' => $utilisateurId,
                'confirme_le' => self::instant($maintenant),
                'en_retard' => $validation['statut'] === self::ESCALADE || $heureLocale >= $reglages['heure_limite'],
                'updated_at' => self::instant($maintenant),
            ]);

        // Une confirmation concurrente a gagné : rien de plus à faire (pas de second envoi).
        if ($touchees !== 1) {
            throw ValidationException::withMessages(['statut' => __('planning_check.error_deja_confirme')]);
        }

        $validation = self::trouver((int) $validation['id']);

        try {
            $destinataires = array_values(array_diff(Destinataires::responsables('planning_check.receive', $magasinId), [$utilisateurId]));
            self::notifier($destinataires, self::TYPE_CONFIRME, $validation['en_retard'] ? 'planning_check.notif_confirme_retard' : 'planning_check.notif_confirme', $magasin['nom'], $date, '/extensions/planning-check/validations/'.$validation['id'].'/impression');
        } catch (Throwable $e) {
            // La confirmation est faite : un échec de notification ne l'annule pas.
            Log::warning("planning-check : confirmation du magasin #{$magasinId} non notifiée (".$e::class.').');
        }

        return $validation;
    }

    /**
     * @return array{rappels: int, escalades: int}
     */
    private static function verifierMagasin(int $magasinId, string $nom, string $fuseau, CarbonImmutable $maintenant): array
    {
        $reglages = Reglages::pour($magasinId);
        $local = $maintenant->setTimezone($fuseau);
        $date = $local->addDay()->format('Y-m-d');

        if (! in_array((int) $local->addDay()->format('N'), $reglages['jours'], true)) {
            return ['rappels' => 0, 'escalades' => 0];
        }

        $heure = $local->format('H:i');
        $chemin = '/extensions/planning-check/magasins/'.$magasinId;

        if ($heure >= $reglages['heure_limite']) {
            $validation = self::assurer($magasinId, $date, $maintenant);

            return ['rappels' => 0, 'escalades' => self::escalader($validation, $nom, $date, $chemin, $magasinId, $maintenant)];
        }

        if ($heure >= $reglages['heure_rappel']) {
            $validation = self::assurer($magasinId, $date, $maintenant);

            return ['rappels' => self::rappeler($validation, $nom, $date, $chemin, $magasinId, $maintenant), 'escalades' => 0];
        }

        return ['rappels' => 0, 'escalades' => 0];
    }

    /** @param  array<string, mixed>  $validation */
    private static function rappeler(array $validation, string $nom, string $date, string $chemin, int $magasinId, CarbonImmutable $maintenant): int
    {
        if ($validation['statut'] !== self::EN_ATTENTE) {
            return 0;
        }

        $reserve = DB::table('planning_check_validations')
            ->where('id', $validation['id'])->where('statut', self::EN_ATTENTE)->whereNull('rappel_le')
            ->update(['rappel_le' => self::instant($maintenant), 'updated_at' => self::instant($maintenant)]);

        if ($reserve !== 1) {
            return 0;
        }

        try {
            self::notifier(Destinataires::gerants('planning_check.confirm', $magasinId), self::TYPE_RAPPEL, 'planning_check.notif_rappel', $nom, $date, $chemin);
        } catch (Throwable $e) {
            DB::table('planning_check_validations')->where('id', $validation['id'])->update(['rappel_le' => null]);

            throw $e;
        }

        return 1;
    }

    /** @param  array<string, mixed>  $validation */
    private static function escalader(array $validation, string $nom, string $date, string $chemin, int $magasinId, CarbonImmutable $maintenant): int
    {
        if ($validation['statut'] !== self::EN_ATTENTE) {
            return 0;
        }

        $reserve = DB::table('planning_check_validations')
            ->where('id', $validation['id'])->where('statut', self::EN_ATTENTE)->whereNull('escalade_le')
            ->update(['statut' => self::ESCALADE, 'escalade_le' => self::instant($maintenant), 'updated_at' => self::instant($maintenant)]);

        if ($reserve !== 1) {
            return 0;
        }

        try {
            self::notifier(Destinataires::responsables('planning_check.receive', $magasinId), self::TYPE_ESCALADE, 'planning_check.notif_escalade', $nom, $date, $chemin);
        } catch (Throwable $e) {
            DB::table('planning_check_validations')->where('id', $validation['id'])->update(['statut' => self::EN_ATTENTE, 'escalade_le' => null]);

            throw $e;
        }

        return 1;
    }

    /**
     * Envoie par le notificateur du noyau (le titre est une clé de langue, rendue dans la langue du lecteur).
     *
     * @param  list<int>  $destinataires
     */
    private static function notifier(array $destinataires, string $type, string $titre, string $magasin, string $date, string $chemin): void
    {
        if ($destinataires === []) {
            return;
        }

        Container::getInstance()->make(Notificateur::class)->envoyer($destinataires, $type, $titre, ['magasin' => $magasin, 'date' => $date], $chemin);
    }

    /** @return array<string, mixed> */
    private static function assurer(int $magasinId, string $date, CarbonImmutable $maintenant): array
    {
        DB::table('planning_check_validations')->insertOrIgnore([
            'store_id' => $magasinId, 'date_cible' => $date, 'statut' => self::EN_ATTENTE,
            'created_at' => self::instant($maintenant), 'updated_at' => self::instant($maintenant),
        ]);

        return (array) DB::table('planning_check_validations')->where('store_id', $magasinId)->where('date_cible', $date)->first();
    }

    /** @return array<string, mixed> */
    private static function trouver(int $id): array
    {
        return (array) DB::table('planning_check_validations')->where('id', $id)->first();
    }

    /** @return array{nom: string, fuseau: string}|null */
    private static function magasinActif(int $magasinId): ?array
    {
        $magasin = DB::table('stores')->where('id', $magasinId)->where('actif', true)->whereNull('deleted_at')->first(['nom', 'fuseau']);

        return $magasin === null ? null : ['nom' => (string) $magasin->nom, 'fuseau' => (string) $magasin->fuseau];
    }

    private static function instant(CarbonImmutable $instant): string
    {
        return $instant->utc()->format('Y-m-d H:i:s');
    }
}
