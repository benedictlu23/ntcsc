<?php

namespace App\Models\DerbyEntry;

use Illuminate\Database\Eloquent\Model;
use App\Models\Derby\Derby;
use App\Models\User;

class AdjustmentLog extends Model
{
    protected $table = 'adjustment_logs';

    protected $guarded = [];

    protected $fillable = [
        'entry_id',
        'derby_id',
        'user_id',
        'action',
        'field_name',
        'old_values',
        'new_values',
        'description',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function entry()
    {
        return $this->belongsTo(Entry::class, 'entry_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function derby()
    {
        return $this->belongsTo(Derby::class, 'derby_id');
    }
}
