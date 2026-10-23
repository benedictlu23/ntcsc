<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('entries', function (Blueprint $table) {
            if (!Schema::hasColumn('entries', 'category')) {
                $table->string('category')->nullable()->after('place');
            }
        });

        Schema::table('entry_details', function (Blueprint $table) {
            if (!Schema::hasColumn('entry_details', 'category')) {
                $table->string('category')->nullable()->after('wing_band');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('entries', function (Blueprint $table) {
            if (Schema::hasColumn('entries', 'category')) {
                $table->dropColumn('category');
            }
        });

        Schema::table('entry_details', function (Blueprint $table) {
            if (Schema::hasColumn('entry_details', 'category')) {
                $table->dropColumn('category');
            }
        });
    }
};
