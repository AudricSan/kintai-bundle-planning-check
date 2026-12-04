<?php

declare(strict_types=1);

namespace Kintai\Bundles\PlanningCheck\Tests;

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Log\Logger as IlluminateLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory as ValidationFactory;
use Kintai\Contract\Droits\DetenteursMagasin;
use Kintai\Contract\Droits\DroitsMagasin;
use Kintai\Contract\Notifications\Notificateur;
use Monolog\Handler\TestHandler;
use Monolog\Logger as MonologLogger;
use PHPUnit\Framework\TestCase as BaseTestCase;
use ReflectionProperty;

/**
 * Mini-conteneur Illuminate : traducteur (langues du bundle) et base SQLite en mémoire avec les migrations du bundle,
 * plus les tables `users`, `store_user`, `stores` et `shifts` du noyau (colonnes réelles utiles au bundle) et un faux
 * `DroitsMagasin` / `DetenteursMagasin` : le bundle y lit sans que l'application complète soit chargée.
 */
abstract class TestCase extends BaseTestCase
{
    protected Capsule $capsule;

    /** Faux service de droits du noyau, lié au conteneur (contrat, révisions 6 et 7). */
    protected DroitsMagasinFaux $droitsMagasin;

    /** Faux notificateur du noyau : garde chaque envoi et peut échouer. */
    protected NotificateurEnregistre $notifications;

    /** Journal en mémoire (avertissements du bundle). */
    protected TestHandler $journal;

    protected function setUp(): void
    {
        parent::setUp();

        $conteneur = new Container;
        Container::setInstance($conteneur);

        $chargeur = new FileLoader(new Filesystem, dirname(__DIR__).'/lang');
        $chargeur->addJsonPath(dirname(__DIR__).'/lang');
        $conteneur->instance('translator', new Translator($chargeur, 'fr'));

        // `ValidationException::withMessages` s'appuie sur la fabrique de validateurs du conteneur.
        $conteneur->instance('validator', new ValidationFactory($conteneur->make('translator'), $conteneur));

        $this->capsule = new Capsule($conteneur);
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $this->capsule->setAsGlobal();
        $conteneur->instance('db', $this->capsule->getDatabaseManager());
        // Sans gestionnaire de transactions, `DB::transaction` ne fonctionne pas dans ce mini-conteneur.
        $conteneur->instance('db.transactions', new DatabaseTransactionsManager);
        $conteneur->instance('db.schema', $this->capsule->getConnection()->getSchemaBuilder());

        Facade::clearResolvedInstances();
        // `setFacadeApplication` exige le contrat `Application` du framework complet ; un simple conteneur suffit aux façades.
        (new ReflectionProperty(Facade::class, 'app'))->setValue(null, $conteneur);

        $this->journal = new TestHandler;
        $conteneur->instance('log', new IlluminateLogger(new MonologLogger('test', [$this->journal])));

        $this->droitsMagasin = new DroitsMagasinFaux;
        $conteneur->instance(DroitsMagasin::class, $this->droitsMagasin);
        $conteneur->instance(DetenteursMagasin::class, $this->droitsMagasin);

        $this->notifications = new NotificateurEnregistre;
        $conteneur->instance(Notificateur::class, $this->notifications);

        $this->tablesDuNoyau();

        foreach (glob(dirname(__DIR__).'/database/migrations/*.php') ?: [] as $migration) {
            (require $migration)->up();
        }
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);

        parent::tearDown();
    }

    protected function langue(string $code): void
    {
        Container::getInstance()->make('translator')->setLocale($code);
    }

    /** Colonnes du noyau (database/migrations/tenant : users, stores, rôles) utiles au bundle. */
    private function tablesDuNoyau(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('email')->nullable();
            $table->string('code_employe')->nullable();
            $table->boolean('actif')->default(true);
        });

        Schema::create('store_user', function (Blueprint $table) {
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');
            $table->boolean('actif')->default(true);
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('fuseau', 64);
            $table->boolean('actif')->default(true);
            $table->softDeletes();
        });

        Schema::create('shift_types', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('shift_type_id')->nullable();
            $table->dateTime('debut_utc');
            $table->dateTime('fin_utc');
            $table->date('date_locale');
            $table->unsignedSmallInteger('pause_minutes')->default(0);
            $table->unsignedInteger('duree_minutes')->default(0);
            $table->softDeletes();
        });

    }

    protected function utilisateur(int $id, string $nom, bool $actif = true, ?string $email = null, ?string $code = null): void
    {
        DB::table('users')->insert(['id' => $id, 'nom' => $nom, 'actif' => $actif, 'email' => $email, 'code_employe' => $code]);
    }

    /** Rattache un utilisateur à un magasin (appartenance `store_user`). */
    protected function affecter(int $userId, int $storeId, bool $actif = true): void
    {
        DB::table('store_user')->insert(['store_id' => $storeId, 'user_id' => $userId, 'actif' => $actif]);
    }

    protected function magasin(int $id, string $fuseau = 'Europe/Paris', ?string $supprimeLe = null): void
    {
        DB::table('stores')->insert(['id' => $id, 'nom' => "Magasin {$id}", 'fuseau' => $fuseau, 'deleted_at' => $supprimeLe]);
    }

    /** Insère un shift (instants UTC `Y-m-d H:i`) ; le jour local est donné tel que le noyau le stocke. */
    protected function shift(int $id, int $magasinId, int $userId, string $dateLocale, string $debutUtc, string $finUtc, ?int $typeId = null, ?string $supprimeLe = null): void
    {
        DB::table('shifts')->insert([
            'id' => $id, 'store_id' => $magasinId, 'user_id' => $userId, 'shift_type_id' => $typeId,
            'debut_utc' => $debutUtc.':00', 'fin_utc' => $finUtc.':00', 'date_locale' => $dateLocale, 'deleted_at' => $supprimeLe,
        ]);
    }

    /**
     * Donne des permissions à un utilisateur : global (`$magasinId` nul) ou propre à un magasin. Alimente le faux
     * `DroitsMagasin` / `DetenteursMagasin`.
     *
     * @param  list<string>  $cles
     */
    protected function droits(int $userId, array $cles, ?int $magasinId = null): void
    {
        $this->droitsMagasin->accorder($userId, $cles, $magasinId);
    }
}
