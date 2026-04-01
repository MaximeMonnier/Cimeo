<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Passe les colonnes TEXT contenant du texte libre en utf8mb4_unicode_ci.
 *
 * Contexte : MySQL 5.7 avec charset utf8 (3 octets) ne peut pas stocker
 * certains caractères UTF-8 issus des textes BODACC (accents, symboles…).
 * utf8mb4 est le charset correct pour tout UTF-8 y compris les emojis.
 */
return new class extends Migration
{
    public function up(): void
    {
        // difficulty_reasons.source_excerpt
        DB::statement("ALTER TABLE `difficulty_reasons`
            MODIFY COLUMN `source_excerpt` TEXT
            CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");

        // enrichment_logs.error_message
        DB::statement("ALTER TABLE `enrichment_logs`
            MODIFY COLUMN `error_message` TEXT
            CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");

        // bodacc_announcements — contenu source (prévention)
        DB::statement("ALTER TABLE `bodacc_announcements`
            MODIFY COLUMN `content` TEXT
            CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");

        DB::statement("ALTER TABLE `bodacc_announcements`
            MODIFY COLUMN `title` VARCHAR(1000)
            CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
    }

    public function down(): void
    {
        // Note : rollback best-effort — ne restaure pas explicitement l'ancien charset/collation.
        // Les colonnes seront modifiées sans CHARACTER SET explicite et hériteront du
        // charset/collation par défaut de la table au moment du rollback.
        // Si un rollback fiable est requis, capturez l'état précédent avant d'appliquer up().
        DB::statement("ALTER TABLE `difficulty_reasons`
            MODIFY COLUMN `source_excerpt` TEXT NULL");

        DB::statement("ALTER TABLE `enrichment_logs`
            MODIFY COLUMN `error_message` TEXT NULL");

        DB::statement("ALTER TABLE `bodacc_announcements`
            MODIFY COLUMN `content` TEXT NULL");

        DB::statement("ALTER TABLE `bodacc_announcements`
            MODIFY COLUMN `title` VARCHAR(1000) NULL");
    }
};
