<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Test stub. scopeHasAccess filters by Port::$accessibleIds when set (null = everything).
 *
 * @property int $port_id
 * @property int $device_id
 * @property string|null $ifName
 */
class Port extends Model
{
    public $timestamps = false;
    protected $primaryKey = 'port_id';
    protected $guarded = [];

    /** @var list<int>|null */
    public static ?array $accessibleIds = null;

    /**
     * Real: DeviceRelatedModel::device() (BelongsToCachedDevice, a BelongsTo subclass).
     *
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id', 'device_id');
    }

    public function getLabel(): string
    {
        return (string) $this->ifName;
    }

    public function scopeHasAccess($query, User $user): Builder
    {
        if (self::$accessibleIds !== null) {
            $query->whereIn('port_id', self::$accessibleIds);
        }

        return $query;
    }
}
