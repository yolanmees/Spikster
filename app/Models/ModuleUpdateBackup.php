<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModuleUpdateBackup extends Model
{
    protected $fillable = [
        'package_key',
        'old_version',
        'new_version',
        'status',
        'error_message',
    ];
}
