<?php

namespace App\Models\Scoring;

use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DerbyResult extends Model
{
    protected $table = 'derby_results';

    protected $attributes = [
        'status' => 'PENDING_CONFIRMATION',
    ];

    protected $fillable = [
        'derby_id',
        'match_id',
        'winning_position',
        'winning_entry_id',
        'status',
        'fight_duration_seconds',
        'remarks',
        'recorded_by',
        'confirmed_by',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'fight_duration_seconds' => 'integer',
            'confirmed_at' => 'datetime',
        ];
    }

    public function derby(): BelongsTo
    {
        return $this->belongsTo(Derby::class, 'derby_id');
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(MatchUp::class, 'match_id');
    }

    public function winningEntry(): BelongsTo
    {
        return $this->belongsTo(Entry::class, 'winning_entry_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->recorder();
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->confirmer();
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DerbyResultLog::class, 'result_id')->latest();
    }

    public function isConfirmed(): bool
    {
        return $this->status === 'CONFIRMED';
    }

    public function isDraft(): bool
    {
        return $this->status === 'DRAFT';
    }

    public function isPending(): bool
    {
        return $this->status === 'PENDING_CONFIRMATION';
    }

    public function isDisputed(): bool
    {
        return $this->status === 'DISPUTED';
    }

    public function isVoided(): bool
    {
        return $this->status === 'VOIDED';
    }

    public function isCarryOver(): bool
    {
        return $this->winning_position === 'CARRY_OVER';
    }

}
