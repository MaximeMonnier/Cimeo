<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bodacc_scan_jobs', function (Blueprint $table) {
            $table->id();
            $table->integer('scan_year');
            $table->string('type_annonce', 50);
            $table->enum('status', ['pending', 'running', 'done', 'failed'])->default('pending');
            $table->integer('last_page_processed')->default(0);
            $table->integer('total_records_found')->nullable();
            $table->integer('total_pages')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index(['scan_year', 'type_annonce']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bodacc_scan_jobs');
    }
};
