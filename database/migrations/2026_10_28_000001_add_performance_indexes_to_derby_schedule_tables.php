<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('schedule_details', function (Blueprint $table) {
            $table->index(['schedule_id', 'fight_number'], 'idx_sched_details_sched_fight');
            $table->index(['schedule_id', 'match_id'], 'idx_sched_details_sched_match');
        });

        Schema::table('match_details', function (Blueprint $table) {
            $table->index(['match_id', 'position'], 'idx_match_details_match_pos');
        });

        Schema::table('matches', function (Blueprint $table) {
            $table->index(['derby_id', 'status', 'match_number'], 'idx_matches_derby_status_num');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('schedule_details', function (Blueprint $table) {
            $table->dropIndex('idx_sched_details_sched_fight');
            $table->dropIndex('idx_sched_details_sched_match');
        });

        Schema::table('match_details', function (Blueprint $table) {
            $table->dropIndex('idx_match_details_match_pos');
        });

        Schema::table('matches', function (Blueprint $table) {
            $table->dropIndex('idx_matches_derby_status_num');
        });
    }
};
