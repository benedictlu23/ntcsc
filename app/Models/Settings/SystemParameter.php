<?php

namespace App\Models\Settings;

use Illuminate\Database\Eloquent\Model;

class SystemParameter extends Model
{
    protected $table = 'system_parameters';
    protected $fillable = [
        'key',
        'value',
        'description',
        'status',
        'screen_id',
    ];
}
