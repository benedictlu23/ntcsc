<?php

namespace App\Models\Scoring;

use App\Models\Derby\Derby;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DerbyScoringRule extends Model
{
    protected $table = 'derby_scoring_rules';

    protected $attributes = [
        'win_points' => 1.00,
        'draw_points' => 0.50,
        'loss_points' => 0.00,
        'no_contest_points' => 0.00,
        'tie_breaker_rule' => 'CO_CHAMPIONS',
        'is_published' => false,
        'is_locked' => false,
    ];

    protected $fillable = [
        'derby_id',
        'win_points',
        'draw_points',
        'loss_points',
        'no_contest_points',
        'tie_breaker_rule',
        'is_published',
        'is_locked',
        'published_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'win_points' => 'decimal:2',
            'draw_points' => 'decimal:2',
            'loss_points' => 'decimal:2',
            'no_contest_points' => 'decimal:2',
            'is_published' => 'boolean',
            'is_locked' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function derby(): BelongsTo
    {
        return $this->belongsTo(Derby::class, 'derby_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
