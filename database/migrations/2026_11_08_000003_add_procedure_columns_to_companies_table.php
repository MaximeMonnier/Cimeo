<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('procedure_etat', 10)->nullable();
            $table->string('procedure_source', 20)->nullable();
            $table->timestamp('procedure_maj_le')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropIndex(['procedure_maj_le']);
            $table->dropColumn(['procedure_etat', 'procedure_source', 'procedure_maj_le']);
        });
    }
};
