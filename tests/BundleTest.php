<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck\Tests;

use Kintai\Bundles\PlanningCheck\PlanningCheckBundle;
use Kintai\Contract\Bundle;
use Kintai\Contract\Cron\TacheCron;
use Kintai\Contract\Manifest;
use Kintai\Contract\Notifications\TypeDeNotification;
use PHPUnit\Framework\TestCase as BaseTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Le bundle respecte le contrat : manifeste valide, rien de l'application importé, langues alignées, déclarations conformes. */
final class BundleTest extends BaseTestCase
{
    private const RACINE = __DIR__.'/..';

    public function test_le_manifeste_est_valide_et_compatible(): void
    {
        $manifest = Manifest::fromFile(self::RACINE.'/bundle.json');

        $this->assertSame('planning-check', $manifest->slug);
        $this->assertSame('officiel', $manifest->confiance);
        $this->assertSame('0.1.0', $manifest->version);
        $this->assertSame(1, $manifest->contrat);
        $this->assertSame(7, $manifest->contratRevision, 'détenteurs par magasin : révision 7');
        $this->assertSame(PlanningCheckBundle::class, $manifest->classe);
        $this->assertNull($manifest->compatibleAvec('0.0.1'));
    }

    /** @return list<string> */
    private function fichiersPhpEtVues(): array
    {
        $fichiers = [self::RACINE.'/routes.php', ...glob(self::RACINE.'/database/migrations/*.php') ?: [], ...glob(self::RACINE.'/resources/views/*.blade.php') ?: []];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::RACINE.'/src')) as $fichier) {
            if ($fichier->isFile() && $fichier->getExtension() === 'php') {
                $fichiers[] = $fichier->getPathname();
            }
        }

        return $fichiers;
    }

    public function test_le_bundle_ne_depend_que_du_contrat_et_de_la_bibliotheque_illuminate(): void
    {
        foreach ($this->fichiersPhpEtVues() as $fichier) {
            $contenu = (string) file_get_contents($fichier);
            $this->assertDoesNotMatchRegularExpression('/^use App\\\\/m', $contenu, $fichier);
            $this->assertStringNotContainsString('App\\', str_replace('Kintai\\Bundles\\PlanningCheck\\', '', $contenu), $fichier);
            $this->assertDoesNotMatchRegularExpression('/style\s*=|onclick\s*=|<script/i', $contenu, $fichier);
        }
    }

    public function test_le_bundle_n_ecrit_jamais_dans_les_shifts(): void
    {
        foreach ($this->fichiersPhpEtVues() as $fichier) {
            if (str_contains($fichier, 'migrations')) {
                continue;
            }

            $contenu = (string) file_get_contents($fichier);
            $this->assertDoesNotMatchRegularExpression('/table\(\s*\'shifts[\' a-z_]*\)\s*->\s*(insert|update|delete|upsert|truncate)/i', $contenu, $fichier);
            $this->assertStringNotContainsString('EcritureShifts', $contenu, $fichier);
        }
    }

    public function test_les_declarations_sont_conformes(): void
    {
        $bundle = new PlanningCheckBundle;
        $fr = $this->langue('fr');

        $this->assertSame(['planning_check' => ['view', 'confirm', 'receive', 'settings']], $bundle->permissions());

        // `view` a son libellé dans le noyau ; les autres actions sont libellées par le bundle.
        foreach (['confirm', 'receive', 'settings'] as $action) {
            $this->assertArrayHasKey('permissions.action.'.$action, $fr);
        }

        $this->assertCount(1, $bundle->navigation());
        $this->assertSame('planning_check.view', $bundle->navigation()[0]->permission);
        $this->assertArrayHasKey($bundle->navigation()[0]->libelle, $fr);

        $taches = $bundle->tachesCron();
        $this->assertCount(1, $taches);
        $this->assertInstanceOf(TacheCron::class, $taches[0]);
        $this->assertSame('*/5 * * * *', $taches[0]->frequence(), 'heure locale par magasin : jamais une heure fixe dans le fuseau de l\'application');
        $this->assertMatchesRegularExpression('/^[a-z0-9_-]+$/', $taches[0]->cle());

        $this->assertSame(['rappel', 'confirme', 'escalade'], array_map(fn (TypeDeNotification $t): string => $t->cle(), $bundle->typesNotification()));

        foreach ($bundle->typesNotification() as $type) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $type->cle());
            $this->assertArrayHasKey($type->libelle(), $fr);
        }

        // Rien d'autre que ce que le bundle apporte : aucun type de demande, aucune écoute d'événement.
        $this->assertSame([], $bundle->ecouteurs());
        $this->assertSame([], $bundle->widgets());
        $this->assertSame([], $bundle->typesDeDemande());
        $this->assertSame([], $bundle->fournisseursAbsences());
        $this->assertSame([], $bundle->fournisseursPointages());
        $this->assertSame([], $bundle->fournisseursVentes());
        $this->assertSame([], $bundle->sectionsProfil());
        $this->assertSame([], $bundle->fonctionsMagasin());
        $this->assertSame([], $bundle->evenementsWebhook());
        $this->assertNull($bundle->routesApi());
        $this->assertInstanceOf(Bundle::class, $bundle);
    }

    public function test_les_trois_langues_ont_les_memes_cles_et_les_memes_parametres(): void
    {
        $fr = $this->langue('fr');

        foreach (['en', 'ja'] as $code) {
            $autre = $this->langue($code);
            $this->assertSame(array_keys($fr), array_keys($autre), "clés de {$code}");

            foreach ($fr as $cle => $texte) {
                preg_match_all('/:[a-z]+/', $texte, $attendus);
                preg_match_all('/:[a-z]+/', $autre[$cle], $obtenus);
                $this->assertEqualsCanonicalizing(array_unique($attendus[0]), array_unique($obtenus[0]), "paramètres de {$cle} en {$code}");
                $this->assertNotSame('', trim($autre[$cle]), "{$cle} vide en {$code}");
            }
        }
    }

    public function test_toute_cle_utilisee_existe(): void
    {
        $fr = $this->langue('fr');
        $permissions = ['planning_check.view', 'planning_check.confirm', 'planning_check.receive', 'planning_check.settings'];

        foreach ($this->fichiersPhpEtVues() as $source) {
            preg_match_all("/'(planning_check\\.[a-z_0-9]+|permissions\\.category\\.planning_check)'/", (string) file_get_contents($source), $trouvees);

            foreach ($trouvees[1] as $cle) {
                // Les permissions (planning_check.view...) ne sont pas des clés de langue ; les préfixes composés ont leur test.
                if (in_array($cle, $permissions, true) || str_ends_with($cle, '_')) {
                    continue;
                }

                $this->assertArrayHasKey($cle, $fr, "{$cle} utilisée dans ".basename($source));
            }
        }

        $this->assertArrayHasKey('permissions.category.planning_check', $fr);
    }

    public function test_les_cles_composees_existent(): void
    {
        $fr = $this->langue('fr');

        foreach (['inactif', 'aucun', 'en_attente', 'confirme', 'escalade'] as $statut) {
            $this->assertArrayHasKey('planning_check.status_'.$statut, $fr);
        }

        foreach (range(1, 7) as $jour) {
            $this->assertArrayHasKey('planning_check.day_'.$jour, $fr);
        }

        // Titres passés au notificateur du noyau.
        foreach (['rappel', 'confirme', 'confirme_retard', 'escalade'] as $notification) {
            $this->assertArrayHasKey('planning_check.notif_'.$notification, $fr);
        }
    }

    /** @return array<string, string> */
    private function langue(string $code): array
    {
        /** @var array<string, string> $textes */
        $textes = json_decode((string) file_get_contents(self::RACINE."/lang/{$code}.json"), true, flags: JSON_THROW_ON_ERROR);

        return $textes;
    }
}
