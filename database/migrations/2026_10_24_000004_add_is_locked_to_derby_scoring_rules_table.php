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
        if (Schema::hasTable('derby_scoring_rules') && ! Schema::hasColumn('derby_scoring_rules', 'is_locked')) {
            Schema::table('derby_scoring_rules', function (Blueprint $table) {
                $table->boolean('is_locked')->default(false)->after('is_published');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('derby_scoring_rules') && Schema::hasColumn('derby_scoring_rules', 'is_locked')) {
            Schema::table('derby_scoring_rules', function (Blueprint $table) {
                $table->dropColumn('is_locked');
            });
        }
    }
};
