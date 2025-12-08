<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Drop the existing event_type column and recreate with correct values
        DB::statement("ALTER TABLE `procedure_timeline` MODIFY COLUMN `event_type` ENUM(
            'liquidation_judgment',
            'recovery_judgment',
            'safeguard_judgment',
            'procedure_opening',
            'procedure_closure',
            'procedure_conversion',
            'plan_adoption',
            'plan_termination',
            'judgment_date',
            'appointment_date',
            'administrator_change',
            'closing_date',
            'continuation_decision',
            'asset_sale',
            'distribution_date',
            'other'
        ) NOT NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Restore original event_type enum
        DB::statement("ALTER TABLE `procedure_timeline` MODIFY COLUMN `event_type` ENUM(
            'judgment_date',
            'appointment_date',
            'administrator_change',
            'closing_date',
            'continuation_decision',
            'asset_sale',
            'distribution_date',
            'other'
        ) NOT NULL");
    }
};
