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
        Schema::create('matches', function (Blueprint $table) {
            $table->id();
            $table->integer('match_number')->nullable();
            $table->unsignedBigInteger('derby_id');
            $table->enum('status', ['MATCHED', 'UNMATCHED'])->default('UNMATCHED');
            $table->string('remarks')->nullable();
            $table->timestamps();

            $table->foreign('derby_id')->references('id')->on('derbies')->onDelete('cascade');
            $table->index(['derby_id', 'match_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('matches');
    }
};
