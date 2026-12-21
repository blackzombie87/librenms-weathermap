<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plugin extends Model
{
    public $timestamps = false;
    protected $primaryKey = 'plugin_id';
    protected $fillable = ['plugin_name', 'plugin_active', 'version', 'settings'];
}
