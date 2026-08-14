<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recherches sauvegardées de la carte d'accueil (`/`).
 *
 * Une ligne = un jeu de filtres nommé, rejouable en un clic depuis la barre de filtres.
 *
 * ⚠️ On stocke la QUERY STRING, pas une URL. Une URL fournie par le client et re-naviguée
 * ensuite est un open-redirect (`https://ailleurs`, `javascript:`) ; la page est toujours
 * reconstruite côté front comme `route('home') + '?' + query`. La colonne ne peut donc
 * décrire qu'un état de la page d'accueil, jamais une destination.
 *
 * ⚠️ Aucune contrainte de forme sur `query` ici, et c'est délibéré : les valeurs sont
 * revalidées au REJEU par `CarteController` (whitelists `LAYERS` / `TABLE_PER_PAGE_OPTIONS`
 * / `SORTABLE`, bornes `positiveIntOrNull()` / `ageBoundOrNull()`). Recopier ces règles ici
 * en ferait une deuxième source de vérité — le projet s'est déjà fait prendre deux fois par
 * une règle dupliquée qui diverge (cf. `excludesAnnonces()`).
 *
 * `session_id` = cookie visiteur `ma_visitor_id` (trait `HandlesVisitorCookie`), même
 * mécanique que `favorites`. ⚠️ Système temporaire : à migrer vers `user_id` quand l'auth
 * multi-utilisateurs arrivera (ADR-002) — la colonne se remplace, la table reste.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_searches', function (Blueprint $table) {
            $table->id();
            // 64 et non 255 : c'est un UUID (36 caractères). La longueur par défaut ferait
            // peser 1 020 octets sur l'index composite ci-dessous pour rien.
            $table->string('session_id', 64);
            $table->string('name', 60);
            $table->text('query');
            $table->timestamps();

            // Deux rôles pour un seul index :
            //  1. sauvegarder deux fois sous le même nom écrase la précédente (updateOrCreate)
            //     plutôt que d'empiler des homonymes indistinguables dans le menu ;
            //  2. il SERT la requête de la page (`WHERE session_id = ? ORDER BY name`) — vérifié
            //     à l'EXPLAIN sur 8 000 lignes : `key=saved_searches_session_id_name_unique`,
            //     `rows=20`, `Extra` vide (l'index fournit aussi l'ordre, donc pas de filesort).
            //
            // ⚠️ Ne PAS ajouter d'index `(session_id)` seul : `session_id` est le préfixe gauche
            // de celui-ci, il serait redondant et n'alourdirait que les écritures
            // (`PATTERNS.md` §6 Technique 5). Il a existé ici, il a été retiré après mesure.
            $table->unique(['session_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_searches');
    }
};
