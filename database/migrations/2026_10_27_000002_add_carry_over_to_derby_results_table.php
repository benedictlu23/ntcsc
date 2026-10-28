<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('derby_results')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE derby_results MODIFY COLUMN winning_position ENUM('LEFT', 'RIGHT', 'DRAW', 'NO_CONTEST', 'CANCELLED', 'CARRY_OVER') NOT NULL");
            } else {
                Schema::table('derby_results', function (Blueprint $table) {
                    $table->string('winning_position')->change();
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('derby_results')) {
            if (DB::getDriverName() === 'mysql') {
                DB::statement("ALTER TABLE derby_results MODIFY COLUMN winning_position ENUM('LEFT', 'RIGHT', 'DRAW', 'NO_CONTEST', 'CANCELLED') NOT NULL");
            } else {
                Schema::table('derby_results', function (Blueprint $table) {
                    $table->string('winning_position')->change();
                });
            }
        }
    }
};
