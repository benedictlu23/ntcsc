<?php

namespace App\Models\DerbyEntry;

use Illuminate\Database\Eloquent\Model;
use App\Models\Derby\Derby;
use App\Models\User;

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

    public function derby()
    {
        return $this->belongsTo(Derby::class, 'derby_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
    public function entryDetails()
    {
        return $this->hasMany(EntryDetail::class, 'entry_id');
    }

    public function adjustmentLogs()
    {
        return $this->hasMany(AdjustmentLog::class, 'entry_id')->latest();
    }
}
