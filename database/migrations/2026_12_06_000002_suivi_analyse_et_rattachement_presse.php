<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ma_news', function (Blueprint $table): void {
            $table->unsignedTinyInteger('analyse_essais')->default(0)->after('claude_processed');
            $table->string('lot_claude', 100)->nullable()->after('analyse_essais');
            $table->timestamp('siren_essai_le')->nullable()->after('siren_resolved_at');
        });
    }

    public function down(): void
    {
        Schema::table('ma_news', function (Blueprint $table): void {
            $table->dropColumn(['analyse_essais', 'lot_claude', 'siren_essai_le']);
        });
    }
};
