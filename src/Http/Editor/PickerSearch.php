<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Http\Editor;

use App\Models\Device;
use App\Models\Port;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * LibreNMS replacement for upstream's Cacti graph/data source pickers (B13, S3, L3).
 *
 * Paged contract (A7, ED4): {items, offset, next_offset, next_label, previous_label}. Items are
 * {label, value, id, local_graph_id}; port items also carry device_id. Ports: id `librenms:port:N`, local_graph_id N. Devices: id = device overview
 * URL, local_graph_id 0.
 *
 * Which list an action returns:
 *  - `datasources`: ports.
 *  - `graphs`: devices (INFOURL picker), except target `link_picker` which lists ports (hover graph picker).
 *  - `graph_ids` (comma list of port ids, as the JS sends them to resolve existing hover graphs) always resolves
 *    ports, for both actions. `include_rrds=1` adds `rrds: []` (no RRD file names are exposed).
 * All results are restricted by Device::hasAccess() / Port::hasAccess().
 */
final class PickerSearch
{
    public const LIMIT = 100;

    /**
     * @param  array<string, mixed>  $params  request parameters
     * @return array<string, mixed>|list<array<string, mixed>> paged envelope, or a flat list when paged != 1
     */
    public function search(string $action, array $params, User $user): array
    {
        $offset = max(0, (int) ($params['offset'] ?? 0));
        $term = trim((string) ($params['term'] ?? ''));
        $graphIds = (string) ($params['graph_ids'] ?? '');
        $ports = $action === 'datasources' || $graphIds !== '' || ($params['target'] ?? '') === 'link_picker';

        $rows = $ports
            ? $this->ports($user, $term, $graphIds, $offset)
            : $this->devices($user, $term, $offset);

        $hasMore = count($rows) > self::LIMIT;
        $items = array_slice($rows, 0, self::LIMIT);

        if ($ports && ($params['include_rrds'] ?? '') === '1') {
            $items = array_map(fn (array $item): array => $item + ['rrds' => []], $items);
        }

        if ((string) ($params['paged'] ?? '') !== '1') {
            return $items;
        }

        return [
            'items' => $items,
            'offset' => $offset,
            'next_offset' => $hasMore ? $offset + self::LIMIT : null,
            'next_label' => 'Next results',
            'previous_label' => 'Previous results',
        ];
    }

    /** @return list<array<string, mixed>> up to LIMIT + 1 rows */
    private function devices(User $user, string $term, int $offset): array
    {
        $query = Device::query()->hasAccess($user);
        if ($term !== '') {
            $this->deviceTerm($query, $term);
        }

        return $query->orderBy('hostname')->orderBy('device_id')
            ->offset($offset)->limit(self::LIMIT + 1)->get()
            ->map(function (Device $device): array {
                $label = $this->deviceLabel($device);

                return [
                    'label' => $label,
                    'value' => $label,
                    'id' => route('device.overview', ['device' => $device->device_id], false),
                    'local_graph_id' => 0,
                ];
            })->all();
    }

    /** @return list<array<string, mixed>> up to LIMIT + 1 rows */
    private function ports(User $user, string $term, string $graphIds, int $offset): array
    {
        $ids = null;
        if ($graphIds !== '') {
            $ids = [];
            if (strlen($graphIds) <= 2000 && preg_match('/^[0-9]+(?:,[0-9]+){0,99}$/D', $graphIds) === 1) {
                $ids = array_values(array_filter(array_map('intval', explode(',', $graphIds))));
            }
        }

        $rows = [];
        // "host ifname": the first word filters the device, the rest the port. A term with spaces that matches
        // nothing that way (e.g. the display name "Core One") is searched as one term.
        $split = preg_match('/^(\S+)\s+(.+)$/', $term, $m) === 1;
        foreach ($split ? [true, false] : [false] as $asSplit) {
            $query = Port::query()->hasAccess($user)->with('device');
            if ($ids !== null) {
                $query->whereIn('port_id', $ids === [] ? [0] : $ids);
            }
            if ($term !== '' && $asSplit) {
                $query->whereHas('device', fn (Builder $q) => $this->deviceTerm($q, $m[1]));
                $this->portTerm($query, trim($m[2]));
            } elseif ($term !== '') {
                $query->where(function (Builder $q) use ($term): void {
                    $q->whereHas('device', fn (Builder $d) => $this->deviceTerm($d, $term))
                        ->orWhere(fn (Builder $p) => $this->portTerm($p, $term));
                });
            }

            $rows = $query->orderBy('device_id')->orderBy('port_id')
                ->offset($offset)->limit(self::LIMIT + 1)->get()->all();
            if ($rows !== []) {
                break;
            }
        }

        return array_map(function (Port $port): array {
            $name = (string) ($port->ifName ?: $port->ifDescr);
            $alias = trim((string) $port->ifAlias);
            $device = $port->device;
            $label = ($device instanceof Device ? $this->deviceLabel($device) : 'device ' . $port->device_id)
                . ' - ' . $name . ($alias !== '' ? ' — ' . $alias : '');

            return [
                'label' => $label,
                'value' => $label,
                'id' => 'librenms:port:' . $port->port_id,
                'local_graph_id' => (int) $port->port_id,
                'device_id' => (int) $port->device_id,
            ];
        }, $rows);
    }

    private function deviceLabel(Device $device): string
    {
        return (string) ($device->display ?: $device->hostname);
    }

    private function deviceTerm(Builder $query, string $term): void
    {
        $like = $this->like($term);
        $query->where(fn (Builder $q) => $q->where('hostname', 'like', $like)
            ->orWhere('sysName', 'like', $like)
            ->orWhere('display', 'like', $like));
    }

    private function portTerm(Builder $query, string $term): void
    {
        $like = $this->like($term);
        $query->where(fn (Builder $q) => $q->where('ifName', 'like', $like)
            ->orWhere('ifDescr', 'like', $like)
            ->orWhere('ifAlias', 'like', $like));
    }

    private function like(string $term): string
    {
        return '%' . addcslashes($term, '%_\\') . '%';
    }
}
