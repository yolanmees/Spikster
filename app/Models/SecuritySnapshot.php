<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecuritySnapshot extends Model
{
    protected $fillable = ['payload'];

    protected $casts = ['payload' => 'array'];
}
