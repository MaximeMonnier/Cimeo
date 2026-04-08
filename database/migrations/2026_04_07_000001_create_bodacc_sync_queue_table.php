<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bodacc_sync_queue', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('scan_history_id');
            $table->string('siren', 9);
            $table->string('keyword', 100)->nullable();
            $table->enum('status', ['pending', 'processed', 'failed'])->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            // Déduplication : un SIREN unique par run de scan
            $table->unique(['scan_history_id', 'siren']);
            $table->index(['scan_history_id', 'status']);

            $table->foreign('scan_history_id')
                ->references('id')
                ->on('scan_histories')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bodacc_sync_queue');
    }
};
