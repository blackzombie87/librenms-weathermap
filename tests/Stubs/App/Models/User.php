<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Test stub. Abilities (global-read, admin, ...) are Gate definitions in LibrenmsWeathermap\Tests\TestCase.
 */
class User extends Authenticatable
{
    protected $primaryKey = 'user_id';
    protected $guarded = [];
    public $timestamps = false;
}
