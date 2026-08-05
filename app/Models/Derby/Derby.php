<?php

namespace App\Models\Derby;

use Illuminate\Database\Eloquent\Model;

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
}
