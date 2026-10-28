<?php

namespace App\Models\Derby;

use App\Models\Arena\ArenaQueueOverride;
use App\Models\Arena\DerbyArenaState;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\Scoring\DerbyResult;
use App\Models\Scoring\DerbyScoringRule;
use App\Models\Settings\SystemParameter;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Derby extends Model
{
    protected $table = 'derbies';

    protected $guarded = [];

    protected $fillable = [
        'reference',
        'title',
        'description',
        'schedule',
        'type_id',
        'status',
        'max_entry',
        'created_by',
    ];

    public function type(): BelongsTo
    {
        return $this->belongsTo(SystemParameter::class, 'type_id');
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class, 'derby_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(MatchUp::class, 'derby_id');
    }

    public function scoringRule(): HasOne
    {
        return $this->hasOne(DerbyScoringRule::class, 'derby_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(DerbyResult::class, 'derby_id');
    }

    public function arenaState(): HasOne
    {
        return $this->hasOne(DerbyArenaState::class, 'derby_id');
    }

    public function arenaOverrides(): HasMany
    {
        return $this->hasMany(ArenaQueueOverride::class, 'derby_id');
    }
}

