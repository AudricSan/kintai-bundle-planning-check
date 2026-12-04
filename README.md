# kintai-bundle-planning-check

Bundle officiel **validation du planning de demain** de Kintai (slug `planning-check`) : avant midi (heure locale du magasin),
le gérant confirme que les shifts du lendemain sont corrects ; le responsable reçoit la confirmation avec une page
d'impression A4 du planning ; sans confirmation à midi, il est prévenu (escalade). Contrat `kintai` 1, révision 7.

## Fonctionnement

- **Réglages par magasin** (`/extensions/planning-check/magasins/{id}/reglages`) : activation (désactivé par défaut), heure du
  rappel (08:00), heure limite (12:00), jours du lendemain concernés. Heures **locales du magasin** (`stores.fuseau`).
- **Tâche cron `verifier`** (toutes les 5 minutes ; l'exécuteur du noyau la lance par organisation, l'échec d'une organisation
  n'arrête pas les autres) : pour chaque magasin activé, jour visé = lendemain local ; dès l'heure du rappel, un rappel au gérant
  (une fois) ; dès l'heure limite sans confirmation, une escalade au responsable (une fois). Comparaisons en `>=` : un cron en
  retard escalade quand même ; pas de rappel après l'heure limite. L'échec d'un magasin n'arrête pas les autres (journal : identifiant
  et classe d'exception seulement) puis est relevé à la fin pour que l'exécuteur le compte.
- **Idempotence** : une ligne par `(magasin, jour visé)` (unique) ; chaque envoi est réservé par une mise à jour conditionnelle
  (`rappel_le` / `escalade_le` encore nuls) ; si l'envoi échoue, la réservation est levée (nouvel essai au tour suivant).
- **Confirmation** : le gérant voit les shifts de demain (lecture de la table `shifts`, jamais d'écriture) et confirme ; sans shift, il
  doit cocher « aucun shift demain ». Une confirmation après l'escalade ou l'heure limite est acceptée et marquée « en retard ».
  Le responsable reçoit une notification avec le lien vers la page d'impression. L'empreinte des shifts est gardée : la page
  d'impression signale « modifié depuis la confirmation ».
- **Impression** (`/validations/{id}/impression`) : page HTML A4 (`@page`, bloc `<style>` à nonce CSP, aucun script) ; pour obtenir
  un PDF, imprimer et choisir « Enregistrer au format PDF ».

## Permissions (`planning_check`)

| Action | Rôle visé | Effet |
|---|---|---|
| `view` | gérants et responsables | page, historique, impression ; entrée de menu |
| `confirm` | gérant | confirmer le planning ; **reçoit les rappels** (rôle limité à ce magasin, membre actif) |
| `receive` | responsable | **reçoit confirmations et escalades** (rôle limité au magasin ou global) |
| `settings` | administrateur du magasin | réglages |

Chaque droit s'évalue dans le magasin concerné (le middleware du noyau ne dit que « détenu quelque part ») : magasin hors périmètre
`view`/`confirm` ou inconnu = **404** ; droit d'action manquant = 403. Le jour visé est toujours calculé côté serveur. Un rôle
global (propriétaire) reçoit confirmations et escalades de tous les magasins s'il détient `receive`, mais pas les rappels. Un
gérant doit aussi détenir `view` pour voir la page ; un administrateur de réglages aussi.

## Couplage au noyau

Pas d'`App\`. Lecture par requêtes de `users` (`nom`, `actif`), `stores` (`nom`, `fuseau`, `actif`, `deleted_at`), `store_user`,
`shifts` (`store_id`, `user_id`, `shift_type_id`, `debut_utc`, `fin_utc`, `date_locale`, `pause_minutes`, `deleted_at`),
`shift_types` (`nom`) : un changement de ce schéma est à répercuter dans `Planning`, `Destinataires` et `Controle`. Les droits par
magasin viennent du service `DroitsMagasin` du contrat (révision 6) : périmètre nul = rôle global. Les destinataires viennent de
`DetenteursMagasin` (révision 7) : responsables = détenteurs de la clé sur le magasin (rôle du magasin ou global) ; gérants = ces
détenteurs qui sont aussi membres actifs du magasin (`store_user`). Écart assumé : un propriétaire à rôle global, membre actif du
magasin, reçoit donc les rappels (avant : seuls les rôles limités au magasin). Notifications : types `planning-check:rappel`, `:confirme`, `:escalade` (préférences de chaque
utilisateur). Les titres sont des clés de langue rendues par le noyau.

## Non porté (par rapport à l'ancien bundle)

- **PDF** et **envoi par e-mail** au patron : aucune bibliothèque PDF dans `kintai-app` (ni `composer.json`, ni `vendor`) et un bundle
  ne déclare pas de dépendance Composer sans toucher au noyau ; le contrat n'a pas de service d'e-mail. Remplacés par la page
  imprimable A4 + notification.
- Cycle soumettre / approuver / refuser avec motif / renvoyer / « envoyer maintenant » / « revérifier », fenêtres de page
  (`pageOverlays`), mise en retrait « je modifie le planning ».
- `include_open_shifts` (pas de shift ouvert dans `shifts`), destinataires du PDF par adresse e-mail, PDF d'essai, début d'affichage
  de la fenêtre.
- Journal d'activité et webhooks du noyau ; API REST ; reprise des anciennes données.

## Développement

```bash
KINTAI_APP_PATH=../kintai-app ../kintai-app/vendor/bin/phpunit
../kintai-app/vendor/bin/pint --test --config ../kintai-app/pint.json .
```
Les tests s'appuient sur l'autoload de `kintai-app` (`KINTAI_APP_PATH`, ou `../Kintai-app` à côté du dépôt).

## Analyse statique

PHPStan (niveau 6, sans baseline) se lance avec le binaire de l'application hôte, depuis la racine du bundle :

```bash
KINTAI_APP_PATH=/chemin/vers/kintai-app ../kintai-app/vendor/bin/phpstan analyse -c phpstan.neon --no-progress --memory-limit=1G
```
