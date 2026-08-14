<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index couvrant pour le filtre « Âge du dirigeant » de la carte d'accueil.
 *
 * Le filtre s'exprime en `EXISTS (… WHERE company_id = ? AND is_active = 1 AND birth_date BETWEEN …)`.
 * Sans cet index, MySQL passait par `(company_id, role_type)` puis faisait un lookup PK par ligne
 * pour lire `birth_date` et `is_active` — cf. PATTERNS.md §6 Technique 5.
 *
 * Mesuré sur la tranche 60-70 ans : 313 ms sans index → 116 ms avec, `EXPLAIN` en index-only.
 *
 * L'ordre des colonnes suit la requête : `company_id` (corrélation de l'EXISTS), `birth_date`
 * (l'intervalle), `is_active` (égalité résiduelle, dans l'index donc sans retour à la ligne).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_officers', function (Blueprint $table) {
            $table->index(['company_id', 'birth_date', 'is_active'], 'co_company_birth_active_idx');
        });
    }

    public function down(): void
    {
        Schema::table('company_officers', function (Blueprint $table) {
            $table->dropIndex('co_company_birth_active_idx');
        });
    }
};
