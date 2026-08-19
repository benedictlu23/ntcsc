<?php

namespace App\Models\DerbySchedule;

use App\Models\Derby\Derby;

use Illuminate\Database\Eloquent\Model;

class Schedule extends Model
{
    protected $table = 'schedules';
    protected $fillable = [
        'reference',
        'derby_id',
        'schedule_date',
        'schedule_time',
        'game_per_hour',
        'min_interval',
        'remarks',
        'status',
    ];

    public function derby()
    {
        return $this->belongsTo(Derby::class, 'derby_id');
    }
    public function scheduleDetails()
    {
        return $this->hasMany(ScheduleDetail::class, 'schedule_id');
    }
}
