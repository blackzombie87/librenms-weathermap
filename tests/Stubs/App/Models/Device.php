<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Test stub. Real model extends BaseModel and queries device permissions; here scopeHasAccess
 * filters by Device::$accessibleIds when it is set (null = everything).
 *
 * @property int $device_id
 * @property string $hostname
 * @property string|null $display
 */
class Device extends Model
{
    public $timestamps = false;
    protected $primaryKey = 'device_id';
    protected $guarded = [];

    /** @var list<int>|null */
    public static ?array $accessibleIds = null;

    /**
     * @return HasMany<Port, $this>
     */
    public function ports(): HasMany
    {
        return $this->hasMany(Port::class, 'device_id', 'device_id');
    }

    /**
     * @deprecated use display field directly.
     */
    public function displayName(): string
    {
        return $this->display ?: '';
    }

    public function scopeHasAccess($query, User $user): Builder
    {
        if (self::$accessibleIds !== null) {
            $query->whereIn('device_id', self::$accessibleIds);
        }

        return $query;
    }
}
