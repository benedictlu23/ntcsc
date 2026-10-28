<?php

namespace App\Models\DerbySchedule;

use App\Models\Arena\ArenaQueueOverride;
use App\Models\DerbyMatchUp\MatchUp;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScheduleDetail extends Model
{
    protected $table = 'schedule_details';
    protected $fillable = [
        'fight_number',
        'schedule_id',
        'match_id',
        'start_date',
        'start_time',
        'remarks',
        'highlight'
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class, 'schedule_id');
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(MatchUp::class, 'match_id');
    }

    public function pausedOverrides(): HasMany
    {
        return $this->hasMany(ArenaQueueOverride::class, 'paused_schedule_detail_id');
    }

    public function jumpOffOverrides(): HasMany
    {
        return $this->hasMany(ArenaQueueOverride::class, 'jump_off_schedule_detail_id');
    }
}

