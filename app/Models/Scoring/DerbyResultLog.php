<?php

namespace App\Models\Scoring;

use App\Models\DerbyMatchUp\MatchUp;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DerbyResultLog extends Model
{
    protected $table = 'derby_result_logs';

    protected $fillable = [
        'result_id',
        'match_id',
        'user_id',
        'action',
        'old_values',
        'new_values',
        'reason',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function result(): BelongsTo
    {
        return $this->belongsTo(DerbyResult::class, 'result_id');
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(MatchUp::class, 'match_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
