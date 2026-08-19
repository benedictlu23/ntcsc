<?php

namespace App\Models\DerbyMatchUp;

use Illuminate\Database\Eloquent\Model;
use App\Models\DerbyEntry\EntryDetail;

class MatchDetail extends Model
{
    protected $table = 'match_details';
    protected $fillable = [
        'match_id',
        'entry_dtl_id',
        'position',
    ];

    public function entryDetail()
    {
        return $this->belongsTo(EntryDetail::class, 'entry_dtl_id');
    }
}
