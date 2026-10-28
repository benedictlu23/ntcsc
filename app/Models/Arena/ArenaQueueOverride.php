<?php

namespace App\Models\Arena;

use App\Models\Derby\Derby;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArenaQueueOverride extends Model
{
    protected $table = 'arena_queue_overrides';

    protected $fillable = [
        'derby_id',
        'schedule_id',
        'paused_schedule_detail_id',
        'jump_off_schedule_detail_id',
        'status',
        'pause_reason',
        'jump_off_reason',
        'cancellation_reason',
        'created_by',
        'cancelled_by',
        'activated_at',
        'completed_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'activated_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function derby(): BelongsTo
    {
        return $this->belongsTo(Derby::class, 'derby_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class, 'schedule_id');
    }

    public function pausedFight(): BelongsTo
    {
        return $this->belongsTo(ScheduleDetail::class, 'paused_schedule_detail_id');
    }

    public function jumpOffFight(): BelongsTo
    {
        return $this->belongsTo(ScheduleDetail::class, 'jump_off_schedule_detail_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isActive(): bool
    {
        return $this->status === 'ACTIVE';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'COMPLETED';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'CANCELLED';
    }
}
