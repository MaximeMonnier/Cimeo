<?php

use App\Models\Company;
use Illuminate\Database\Migrations\Migration;

/**
 * Remet à recalculer les entreprises en procédure en cours, pour que `procedures:qualifier-entreprises`
 * remplisse `procedure_maintien_jusqu_au` et `procedure_offres_avant_le` à son passage suivant : elle
 * ne reprend que les entreprises sans `procedure_maj_le`, seul lecteur de cette colonne (ADR-012, § Recalcul).
 */
return new class extends Migration
{
    public function up(): void
    {
        // `toBase()` : un update Eloquent poserait aussi `updated_at` sur chaque entreprise.
        Company::withTrashed()
            ->where('procedure_etat', 'en_cours')
            ->toBase()
            ->update(['procedure_maj_le' => null]);
    }

    public function down(): void
    {
        // Rien à rétablir : le passage suivant de la tâche reposera `procedure_maj_le`.
    }
};
