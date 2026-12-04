<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck\Http;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Kintai\Bundles\PlanningCheck\Acces;
use Kintai\Bundles\PlanningCheck\Controle;
use Kintai\Bundles\PlanningCheck\Planning;
use Kintai\Bundles\PlanningCheck\Reglages;
use Kintai\Contract\Droits\DroitsMagasin;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Pages et actions de la validation du planning. Le contrôleur ne décide rien : le magasin et les droits sont dans `Acces`,
 * les règles dans `Controle` et `Reglages` (qui lèvent 403/404/422, rendus par le noyau). Le jour visé est calculé côté
 * serveur à chaque requête.
 */
final class PlanningCheckController
{
    public function __construct(private readonly Factory $vues, private readonly DroitsMagasin $droits) {}

    public function index(Request $request): Response
    {
        $utilisateur = $this->utilisateur($request);
        $maintenant = CarbonImmutable::now();
        $lignes = [];

        foreach (Acces::magasinsLisibles($utilisateur) as $magasin) {
            $date = Planning::jourCible($magasin['fuseau'], $maintenant);
            $validation = DB::table('planning_check_validations')->where('store_id', $magasin['id'])->where('date_cible', $date)->first();
            $actif = Reglages::pour($magasin['id'])['actif'];

            $lignes[] = [
                'magasin' => $magasin,
                'date' => $date,
                'statut' => ! $actif ? 'inactif' : ($validation === null ? 'aucun' : (string) $validation->statut),
            ];
        }

        return $this->reponse('index', ['lignes' => $lignes]);
    }

    public function show(Request $request): Response
    {
        $utilisateur = $this->utilisateur($request);
        $magasin = Acces::ouvrir($utilisateur, $this->identifiant($request, 'magasin'));
        $date = Planning::jourCible($magasin['fuseau'], CarbonImmutable::now());
        $reglages = Reglages::pour($magasin['id']);
        $validation = DB::table('planning_check_validations')->where('store_id', $magasin['id'])->where('date_cible', $date)->first();
        $confirmee = $validation !== null && $validation->statut === Controle::CONFIRME;

        return $this->reponse('magasin', [
            'magasin' => $magasin,
            'date' => $date,
            'reglages' => $reglages,
            'validation' => $validation,
            'shifts' => Planning::shifts($magasin['id'], $date, $magasin['fuseau']),
            'peut_confirmer' => $reglages['actif'] && ! $confirmee && $this->droits->peut($utilisateur, 'planning_check.confirm', $magasin['id']),
            'peut_regler' => $this->droits->peut($utilisateur, 'planning_check.settings', $magasin['id']),
            'historique' => DB::table('planning_check_validations')->where('store_id', $magasin['id'])->orderByDesc('date_cible')->limit(30)->get(),
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $utilisateur = $this->utilisateur($request);
        $magasin = Acces::ouvrir($utilisateur, $this->identifiant($request, 'magasin'), 'confirm');

        Controle::confirmer($utilisateur, $magasin['id'], $request->boolean('vide'), CarbonImmutable::now());

        return redirect()->route('bundle.planning-check.show', $magasin['id'])->with('statut', __('planning_check.confirmed'));
    }

    public function settings(Request $request): Response
    {
        $magasin = Acces::ouvrir($this->utilisateur($request), $this->identifiant($request, 'magasin'), 'settings');

        return $this->reponse('reglages', ['magasin' => $magasin, 'reglages' => Reglages::pour($magasin['id'])]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $magasin = Acces::ouvrir($this->utilisateur($request), $this->identifiant($request, 'magasin'), 'settings');

        Reglages::enregistrer($magasin['id'], [
            'actif' => $request->boolean('actif'),
            'heure_rappel' => $this->texte($request, 'heure_rappel'),
            'heure_limite' => $this->texte($request, 'heure_limite'),
            'jours' => (array) $request->input('jours', []),
        ]);

        return redirect()->route('bundle.planning-check.show', $magasin['id'])->with('statut', __('planning_check.settings_saved'));
    }

    /** Page d'impression A4 du planning d'une validation (à enregistrer en PDF depuis le navigateur). */
    public function print(Request $request): Response
    {
        $utilisateur = $this->utilisateur($request);
        $validation = DB::table('planning_check_validations')->where('id', $this->identifiant($request, 'validation'))->first();

        // Validation inconnue : même réponse que pour un magasin hors périmètre.
        if ($validation === null) {
            throw new NotFoundHttpException(__('planning_check.error_not_found'));
        }

        $magasin = Acces::ouvrir($utilisateur, (int) $validation->store_id);
        $shifts = Planning::shifts($magasin['id'], (string) $validation->date_cible, $magasin['fuseau']);
        $confirmeur = $validation->confirme_par === null ? null : DB::table('users')->where('id', $validation->confirme_par)->value('nom');

        return $this->reponse('impression', [
            'magasin' => $magasin,
            'validation' => $validation,
            'shifts' => $shifts,
            'confirme_par' => $confirmeur,
            'modifie' => $validation->statut === Controle::CONFIRME && Planning::empreinte($shifts) !== (string) $validation->empreinte,
            'confirme_le' => $validation->confirme_le === null ? null : CarbonImmutable::parse((string) $validation->confirme_le, 'UTC')->setTimezone($magasin['fuseau'])->format('Y-m-d H:i'),
        ]);
    }

    /** @param  array<string, mixed>  $donnees */
    private function reponse(string $vue, array $donnees): Response
    {
        $contenu = $this->vues->make('planning-check::'.$vue, $donnees)->render();

        // Le planning du lendemain n'est pas mis en cache par le navigateur.
        return response($contenu)->header('Cache-Control', 'no-store, private');
    }

    private function utilisateur(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }

    private function identifiant(Request $request, string $nom): int
    {
        return (int) $request->route($nom);
    }

    private function texte(Request $request, string $cle): string
    {
        $valeur = $request->input($cle);

        return is_scalar($valeur) ? trim((string) $valeur) : '';
    }
}
