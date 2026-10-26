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
        Schema::create('derby_scoring_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('derby_id')->unique();
            $table->decimal('win_points', 4, 2)->default(1.00);
            $table->decimal('draw_points', 4, 2)->default(0.50);
            $table->decimal('loss_points', 4, 2)->default(0.00);
            $table->decimal('no_contest_points', 4, 2)->default(0.00);
            $table->string('tie_breaker_rule')->default('CO_CHAMPIONS');
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign('derby_id')->references('id')->on('derbies')->onDelete('cascade');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('derby_scoring_rules');
    }
};
