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
        $addIfMissing = function (string $tableName, array|string $columns, string $indexName): void {
            if (! Schema::hasIndex($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
                    $table->index($columns, $indexName);
                });
            }
        };

        $addIfMissing('appointments', ['user_id', 'created_at'], 'idx_appointments_user_created');
        $addIfMissing('appointments', 'created_at', 'idx_appointments_created_at');

        $addIfMissing('job_cards', ['current_stage', 'created_at'], 'idx_job_cards_stage_created');
        $addIfMissing('job_cards', 'created_at', 'idx_job_cards_created_at');

        $addIfMissing('invoices', 'created_at', 'idx_invoices_created_at');

        $addIfMissing('maintenance_alerts', ['urgency', 'created_at'], 'idx_alerts_urgency_created');
        $addIfMissing('maintenance_alerts', 'created_at', 'idx_alerts_created_at');

        $addIfMissing('spare_parts', ['category', 'name'], 'idx_spare_parts_category_name');
        $addIfMissing('spare_parts', 'stock', 'idx_spare_parts_stock');

        $addIfMissing('ml_prediction_comparisons', ['experiment_id', 'rf_confidence'], 'idx_ml_preds_exp_conf');
        $addIfMissing('ml_prediction_comparisons', ['experiment_id', 'created_at'], 'idx_ml_preds_exp_created');

        $addIfMissing('ml_experiments', ['status', 'created_at'], 'idx_ml_experiments_status_created');

        $addIfMissing('users', ['company_id', 'role', 'status'], 'idx_users_company_role_status');
    }

    public function down(): void
    {
        // Restore plain single-column FK backing indexes before dropping composite indexes
        // because InnoDB/MariaDB drops auto-generated FK indexes when a composite index
        // sharing the FK prefix is added (otherwise DROP INDEX fails with errno 1553).
        if (! Schema::hasIndex('appointments', 'appointments_user_id_foreign')) {
            Schema::table('appointments', function (Blueprint $table) {
                $table->index('user_id', 'appointments_user_id_foreign');
            });
        }
        if (! Schema::hasIndex('users', 'users_company_id_foreign')) {
            Schema::table('users', function (Blueprint $table) {
                $table->index('company_id', 'users_company_id_foreign');
            });
        }

        $dropIfPresent = function (string $tableName, string $indexName): void {
            if (Schema::hasIndex($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                    $table->dropIndex($indexName);
                });
            }
        };

        $dropIfPresent('appointments', 'idx_appointments_user_created');
        $dropIfPresent('appointments', 'idx_appointments_created_at');

        $dropIfPresent('job_cards', 'idx_job_cards_stage_created');
        $dropIfPresent('job_cards', 'idx_job_cards_created_at');

        $dropIfPresent('invoices', 'idx_invoices_created_at');

        $dropIfPresent('maintenance_alerts', 'idx_alerts_urgency_created');
        $dropIfPresent('maintenance_alerts', 'idx_alerts_created_at');

        $dropIfPresent('spare_parts', 'idx_spare_parts_category_name');
        $dropIfPresent('spare_parts', 'idx_spare_parts_stock');

        $dropIfPresent('ml_prediction_comparisons', 'idx_ml_preds_exp_conf');
        $dropIfPresent('ml_prediction_comparisons', 'idx_ml_preds_exp_created');

        $dropIfPresent('ml_experiments', 'idx_ml_experiments_status_created');

        $dropIfPresent('users', 'idx_users_company_role_status');
    }
};
