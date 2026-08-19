<?php

namespace App\Models\DerbySchedule;

use Illuminate\Database\Eloquent\Model;
use App\Models\DerbyMatchUp\MatchUp;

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

    public function match()
    {
        return $this->belongsTo(MatchUp::class, 'match_id');
    }
}
