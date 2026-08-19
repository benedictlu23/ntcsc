<?php

namespace App\Models\DerbyMatchUp;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\DerbySchedule\ScheduleDetail;

class MatchUp extends Model
{
    protected $table = 'matches';
    protected $fillable = [
        'match_number',
        'derby_id',
        'remarks',
        'status',
    ];

    public function matchDetails()
    {
        return $this->hasMany(MatchDetail::class, 'match_id');
    }

    // Direct relationship to the 'LEFT' MatchDetail
    public function matchLeft()
    {
        return $this->hasOne(MatchDetail::class, 'match_id')->where('position', 'LEFT');
    }

    // Direct relationship to the 'RIGHT' MatchDetail (for reference)
    public function matchRight()
    {
        return $this->hasOne(MatchDetail::class, 'match_id')->where('position', 'RIGHT');
    }

    public function scheduleDetails()
    {
        return $this->hasMany(ScheduleDetail::class, 'match_id');
    }

    /**
     * Check if the LEFT slot is taken.
     */
    public function hasLeftEntry(): bool
    {
        return $this->matchDetails->contains('position', 'LEFT');
    }

    /**
     * Check if the RIGHT slot is taken.
     */
    public function hasRightEntry(): bool
    {
        return $this->matchDetails->contains('position', 'RIGHT');
    }

    /**
     * Determine if the LEFT button should be disabled.
     * 
     * Logic: Disable LEFT if:
     * 1. LEFT is already occupied.
     * 2. OR the match is full (MATCHED).
     */
    public function isLeftDisabled(): bool
    {
        return $this->hasLeftEntry() || $this->status === 'MATCHED';
    }

    /**
     * Determine if the RIGHT button should be disabled.
     */
    public function isRightDisabled(): bool
    {
        return $this->hasRightEntry() || $this->status === 'MATCHED';
    }
}
