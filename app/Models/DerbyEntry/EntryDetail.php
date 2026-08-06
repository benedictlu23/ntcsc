<?php

namespace App\Models\DerbyEntry;

use Illuminate\Database\Eloquent\Model;

class EntryDetail extends Model
{
    protected $table = 'entry_details';

    protected $guarded = [];

    protected $fillable = [
        'entry_id',
        'weight',
        'wing_band',
    ];
}
