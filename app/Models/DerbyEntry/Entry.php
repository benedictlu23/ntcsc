<?php

namespace App\Models\DerbyEntry;

use App\Models\Derby\Derby;
use App\Models\Scoring\DerbyResult;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Entry extends Model
{
    protected $table = 'entries';

    protected $guarded = [];

    protected $fillable = [
        'derby_id',
        'entry_name',
        'owner',
        'place',
        'category',
        'created_by',
        'status',
    ];

    public function derby(): BelongsTo
    {
        return $this->belongsTo(Derby::class, 'derby_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function entryDetails(): HasMany
    {
        return $this->hasMany(EntryDetail::class, 'entry_id');
    }

    public function adjustmentLogs(): HasMany
    {
        return $this->hasMany(AdjustmentLog::class, 'entry_id')->latest();
    }

    public function wonResults(): HasMany
    {
        return $this->hasMany(DerbyResult::class, 'winning_entry_id');
    }
}
