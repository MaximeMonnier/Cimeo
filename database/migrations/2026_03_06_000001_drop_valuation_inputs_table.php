<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('valuation_inputs');
    }

    public function down(): void
    {
        // Table supprimée car vestige remplacé par company_valuations — ne pas recréer
    }
};
