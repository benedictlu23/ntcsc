<?php

namespace App\Models\DerbyEntry;

use Illuminate\Database\Eloquent\Model;
use App\Models\DerbyMatchUp\MatchDetail;

class EntryDetail extends Model
{
    protected $table = 'entry_details';

    protected $guarded = [];

    protected $fillable = [
        'entry_id',
        'weight',
        'wing_band',
        'category',
    ];

    public function entry()
    {
        return $this->belongsTo(Entry::class, 'entry_id');
    }
    public function matchDetails()
    {
        return $this->hasMany(MatchDetail::class, 'entry_dtl_id');
    }
}
