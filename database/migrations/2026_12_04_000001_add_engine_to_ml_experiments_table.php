<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ml_experiments', function (Blueprint $table) {
            $table->string('engine', 32)->default('unknown')->after('status');
        });

        // Backfill only rows with verifiable Colab/Python provenance; leave others 'unknown'.
        DB::table('ml_experiments')
            ->where('hyperparams_json->source', 'colab_interactive_notebook')
            ->update(['engine' => 'python']);
    }

    public function down(): void
    {
        Schema::table('ml_experiments', function (Blueprint $table) {
            $table->dropColumn('engine');
        });
    }
};
