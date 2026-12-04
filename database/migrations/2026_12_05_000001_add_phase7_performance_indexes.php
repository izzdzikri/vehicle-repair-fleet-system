<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add secondary indexes for hot filter/sort columns identified in Phase 7.0(d).
     */
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->index(['user_id', 'created_at'], 'idx_appointments_user_created');
            $table->index('created_at', 'idx_appointments_created_at');
        });

        Schema::table('job_cards', function (Blueprint $table) {
            $table->index(['current_stage', 'created_at'], 'idx_job_cards_stage_created');
            $table->index('created_at', 'idx_job_cards_created_at');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->index('created_at', 'idx_invoices_created_at');
        });

        Schema::table('maintenance_alerts', function (Blueprint $table) {
            $table->index(['urgency', 'created_at'], 'idx_alerts_urgency_created');
            $table->index('created_at', 'idx_alerts_created_at');
        });

        Schema::table('spare_parts', function (Blueprint $table) {
            $table->index(['category', 'name'], 'idx_spare_parts_category_name');
            $table->index('stock', 'idx_spare_parts_stock');
        });

        Schema::table('ml_prediction_comparisons', function (Blueprint $table) {
            $table->index(['experiment_id', 'rf_confidence'], 'idx_ml_preds_exp_conf');
            $table->index(['experiment_id', 'created_at'], 'idx_ml_preds_exp_created');
        });

        Schema::table('ml_experiments', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_ml_experiments_status_created');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index(['company_id', 'role', 'status'], 'idx_users_company_role_status');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('idx_appointments_user_created');
            $table->dropIndex('idx_appointments_created_at');
        });

        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropIndex('idx_job_cards_stage_created');
            $table->dropIndex('idx_job_cards_created_at');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex('idx_invoices_created_at');
        });

        Schema::table('maintenance_alerts', function (Blueprint $table) {
            $table->dropIndex('idx_alerts_urgency_created');
            $table->dropIndex('idx_alerts_created_at');
        });

        Schema::table('spare_parts', function (Blueprint $table) {
            $table->dropIndex('idx_spare_parts_category_name');
            $table->dropIndex('idx_spare_parts_stock');
        });

        Schema::table('ml_prediction_comparisons', function (Blueprint $table) {
            $table->dropIndex('idx_ml_preds_exp_conf');
            $table->dropIndex('idx_ml_preds_exp_created');
        });

        Schema::table('ml_experiments', function (Blueprint $table) {
            $table->dropIndex('idx_ml_experiments_status_created');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('idx_users_company_role_status');
        });
    }
};
