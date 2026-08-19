<?php

namespace App\Models\Derby;

use Illuminate\Database\Eloquent\Model;
use App\Models\Settings\SystemParameter;
use App\Models\User;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyMatchUp\MatchUp;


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


    public function type()
    {
        return $this->belongsTo(SystemParameter::class, 'type_id');
    }
    public function preparedBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
    public function entries()
    {
        return $this->hasMany(Entry::class, 'derby_id');
    }
    public function matches()
    {
        return $this->hasMany(MatchUp::class, 'derby_id');
    }
}
