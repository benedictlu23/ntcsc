<?php

namespace App\Models\Arena;

use App\Models\Derby\Derby;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DerbyArenaState extends Model
{
    protected $table = 'derby_arena_states';

    protected $fillable = [
        'derby_id',
        'active_schedule_detail_id',
        'paused_schedule_detail_id',
        'active_jump_off_id',
        'operational_status',
        'pause_reason',
        'updated_by',
    ];

    public function derby(): BelongsTo
    {
        return $this->belongsTo(Derby::class, 'derby_id');
    }

    public function activeFight(): BelongsTo
    {
        return $this->belongsTo(ScheduleDetail::class, 'active_schedule_detail_id');
    }

    public function pausedFight(): BelongsTo
    {
        return $this->belongsTo(ScheduleDetail::class, 'paused_schedule_detail_id');
    }

    public function activeJumpOff(): BelongsTo
    {
        return $this->belongsTo(ArenaQueueOverride::class, 'active_jump_off_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isPaused(): bool
    {
        return $this->operational_status === 'PAUSED';
    }

    public function isJumpOffActive(): bool
    {
        return $this->operational_status === 'JUMP_OFF_ACTIVE';
    }

    public function isReadyToResume(): bool
    {
        return $this->operational_status === 'READY_TO_RESUME';
    }

    public function isSequentialActive(): bool
    {
        return $this->operational_status === 'SEQUENTIAL_ACTIVE';
    }
}
