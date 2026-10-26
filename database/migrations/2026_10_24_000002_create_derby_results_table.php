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
        Schema::create('derby_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('derby_id');
            $table->unsignedBigInteger('match_id')->unique();
            $table->enum('winning_position', ['LEFT', 'RIGHT', 'DRAW', 'NO_CONTEST', 'CANCELLED']);
            $table->unsignedBigInteger('winning_entry_id')->nullable();
            $table->enum('status', ['DRAFT', 'PENDING_CONFIRMATION', 'CONFIRMED', 'DISPUTED', 'VOIDED'])->default('PENDING_CONFIRMATION');
            $table->unsignedInteger('fight_duration_seconds')->nullable();
            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->foreign('derby_id')->references('id')->on('derbies')->onDelete('cascade');
            $table->foreign('match_id')->references('id')->on('matches')->onDelete('cascade');
            $table->foreign('winning_entry_id')->references('id')->on('entries')->onDelete('set null');
            $table->foreign('recorded_by')->references('id')->on('users')->onDelete('set null');
            $table->foreign('confirmed_by')->references('id')->on('users')->onDelete('set null');

            $table->index(['derby_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('derby_results');
    }
};
