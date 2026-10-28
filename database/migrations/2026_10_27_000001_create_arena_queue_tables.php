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
        if (! Schema::hasTable('arena_queue_overrides')) {
            Schema::create('arena_queue_overrides', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('derby_id');
                $table->unsignedBigInteger('schedule_id');
                $table->unsignedBigInteger('paused_schedule_detail_id');
                $table->unsignedBigInteger('jump_off_schedule_detail_id');
                $table->enum('status', ['ACTIVE', 'COMPLETED', 'CANCELLED'])->default('ACTIVE');
                $table->text('pause_reason')->nullable();
                $table->text('jump_off_reason')->nullable();
                $table->text('cancellation_reason')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('cancelled_by')->nullable();
                $table->timestamp('activated_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();

                $table->foreign('derby_id')->references('id')->on('derbies')->onDelete('cascade');
                $table->foreign('schedule_id')->references('id')->on('schedules')->onDelete('cascade');
                $table->foreign('paused_schedule_detail_id')->references('id')->on('schedule_details')->onDelete('cascade');
                $table->foreign('jump_off_schedule_detail_id')->references('id')->on('schedule_details')->onDelete('cascade');
                $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
                $table->foreign('cancelled_by')->references('id')->on('users')->onDelete('set null');

                $table->index(['derby_id', 'status']);
            });
        }

        if (! Schema::hasTable('derby_arena_states')) {
            Schema::create('derby_arena_states', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('derby_id')->unique();
                $table->unsignedBigInteger('active_schedule_detail_id')->nullable();
                $table->unsignedBigInteger('paused_schedule_detail_id')->nullable();
                $table->unsignedBigInteger('active_jump_off_id')->nullable();
                $table->enum('operational_status', [
                    'SEQUENTIAL_ACTIVE',
                    'PAUSED',
                    'JUMP_OFF_ACTIVE',
                    'READY_TO_RESUME',
                ])->default('SEQUENTIAL_ACTIVE');
                $table->text('pause_reason')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('derby_id')->references('id')->on('derbies')->onDelete('cascade');
                $table->foreign('active_schedule_detail_id')->references('id')->on('schedule_details')->onDelete('set null');
                $table->foreign('paused_schedule_detail_id')->references('id')->on('schedule_details')->onDelete('set null');
                $table->foreign('active_jump_off_id')->references('id')->on('arena_queue_overrides')->onDelete('set null');
                $table->foreign('updated_by')->references('id')->on('users')->onDelete('set null');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('derby_arena_states');
        Schema::dropIfExists('arena_queue_overrides');
    }
};
