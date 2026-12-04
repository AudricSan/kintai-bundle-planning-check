<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables du bundle « validation du planning de demain », dans la base de chaque organisation où il est activé.
 *  - planning_check_reglages : réglages par magasin (activation, heure du rappel, heure limite, jours concernés), heures
 *    locales du magasin au format H:i ;
 *  - planning_check_validations : une ligne par magasin et par jour visé (unique), avec son état (en_attente, confirme,
 *    escalade), l'empreinte des shifts à la confirmation, et les horodatages d'envoi (rappel, escalade) qui servent de
 *    réservation : un envoi n'a lieu que si la colonne est encore nulle (idempotence du cron).
 * Pas de clés étrangères : `stores`, `users` et `shifts` appartiennent au noyau.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planning_check_reglages', function (Blueprint $table) {
            $table->unsignedBigInteger('store_id')->primary();
            $table->boolean('actif')->default(false);
            $table->string('heure_rappel', 5)->default('08:00');
            $table->string('heure_limite', 5)->default('12:00');
            // Numéros ISO des jours du lendemain concernés (1 = lundi ... 7 = dimanche), séparés par des virgules.
            $table->string('jours', 20)->default('1,2,3,4,5,6,7');
            $table->timestamps();
        });

        Schema::create('planning_check_validations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->date('date_cible');
            $table->string('statut', 16)->default('en_attente');
            $table->boolean('vide_confirme')->default(false);
            $table->unsignedInteger('nb_shifts')->default(0);
            $table->string('empreinte', 64)->default('');
            $table->unsignedBigInteger('confirme_par')->nullable();
            $table->dateTime('confirme_le')->nullable();
            $table->boolean('en_retard')->default(false);
            $table->dateTime('rappel_le')->nullable();
            $table->dateTime('escalade_le')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'date_cible']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planning_check_validations');
        Schema::dropIfExists('planning_check_reglages');
    }
};
