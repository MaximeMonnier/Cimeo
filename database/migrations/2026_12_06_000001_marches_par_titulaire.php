<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un marché par titulaire (ADR-017) : une ligne par `(uid, siren)` au lieu d'une par `uid`, pour que
 * les co-titulaires gardent chacun leur ligne. La table jumelle `public_contracts_chargement`, que
 * remplit l'import avant de l'échanger avec `public_contracts`, a les colonnes et les index de la
 * table, noms d'index compris : ceux-ci passent d'une table à l'autre à chaque échange. Des noms
 * d'index identiques sur deux tables ne valent que sous MySQL : la migration vers PostgreSQL
 * (#348, ADR-009) les renommera. Le `down()` ne vaut qu'avant le premier import : ensuite, deux
 * co-titulaires d'un même `uid` empêchent de recréer l'index unique sur `uid` seul.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_contracts', function (Blueprint $table) {
            $table->dropUnique('public_contracts_uid_unique');
            $table->unique(['uid', 'siren'], 'public_contracts_uid_siren_unique');
        });

        Schema::create('public_contracts_chargement', function (Blueprint $table) {
            $table->id();
            $table->string('siren', 9);
            $table->string('uid', 100)->nullable();
            $table->decimal('montant', 15, 2)->nullable();
            $table->unsignedSmallInteger('duree_mois')->nullable();
            $table->date('date_notification')->nullable();
            $table->date('date_fin_estimee')->nullable();
            $table->text('objet')->nullable();
            $table->string('acheteur_siret', 14)->nullable();
            $table->unsignedSmallInteger('modification_id')->default(0);
            $table->timestamps();

            $table->unique(['uid', 'siren'], 'public_contracts_uid_siren_unique');
            $table->index(['siren', 'date_fin_estimee', 'modification_id'], 'pc_siren_fin_modif_idx');
            $table->index('date_notification', 'public_contracts_date_notification_index');
            $table->index('date_fin_estimee', 'public_contracts_date_fin_estimee_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_contracts_chargement');

        Schema::table('public_contracts', function (Blueprint $table) {
            $table->dropUnique('public_contracts_uid_siren_unique');
            $table->unique('uid', 'public_contracts_uid_unique');
        });
    }
};
