<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('siren')->unique();
            $table->string('name');
            $table->string('activity')->nullable();
            $table->string('category')->nullable();
            $table->integer('effectifs')->default(0);
            $table->date('creation_date')->nullable();
            $table->string('address')->nullable();
            $table->string('status')->nullable();
            $table->string('ape_label')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::drop('companies');

    }
};
