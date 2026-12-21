<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature\Editor;

use App\Models\Device;
use App\Models\Port;

final class EditorPickerTest extends EditorTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Device::create(['device_id' => 1, 'hostname' => 'core1.example', 'sysName' => 'core1', 'display' => 'Core One']);
        Device::create(['device_id' => 2, 'hostname' => 'edge2.example', 'sysName' => 'edge-sys', 'display' => 'Edge Two']);
        Port::create(['port_id' => 10, 'device_id' => 1, 'ifName' => 'Gi0/1', 'ifDescr' => 'GigabitEthernet0/1', 'ifAlias' => 'uplink']);
        Port::create(['port_id' => 11, 'device_id' => 1, 'ifName' => 'Gi0/2', 'ifDescr' => 'GigabitEthernet0/2', 'ifAlias' => null]);
        Port::create(['port_id' => 20, 'device_id' => 2, 'ifName' => 'Gi0/1', 'ifDescr' => 'GigabitEthernet0/1', 'ifAlias' => 'customer']);
    }

    /** @return array<string, mixed> */
    private function pick(string $action, array $params = []): array
    {
        return $this->get($this->editorUrl($action, $params + ['paged' => 1]))->assertOk()->json();
    }

    public function testDevicePickerUsesOverviewUrlsAndPagedContract(): void
    {
        $data = $this->pick('graphs', ['target' => 'node_picker']);

        $this->assertSame(['items', 'offset', 'next_offset', 'next_label', 'previous_label'], array_keys($data));
        $this->assertSame(0, $data['offset']);
        $this->assertNull($data['next_offset']);
        $this->assertSame(
            ['label' => 'Core One', 'value' => 'Core One', 'id' => '/device/1', 'local_graph_id' => 0],
            $data['items'][0]
        );
    }

    public function testPaginationAdvancesByOneHundred(): void
    {
        for ($i = 100; $i < 350; $i++) {
            Port::create(['port_id' => $i, 'device_id' => 1, 'ifName' => "p$i"]);
        }

        $first = $this->pick('datasources');
        $this->assertCount(100, $first['items']);
        $this->assertSame(100, $first['next_offset']);

        $second = $this->pick('datasources', ['offset' => 100]);
        $this->assertSame(100, $second['offset']);
        $this->assertSame(200, $second['next_offset']);
        $this->assertCount(100, $second['items']);

        $third = $this->pick('datasources', ['offset' => 200]);
        $this->assertCount(53, $third['items']);
        $this->assertNull($third['next_offset']);
        $this->assertNotSame($first['items'][0]['id'], $second['items'][0]['id']);
    }

    public function testPortItemsAndFlatListWithoutPaged(): void
    {
        $items = $this->get($this->editorUrl('datasources', ['term' => 'customer']))->assertOk()->json();

        $this->assertCount(1, $items);
        $this->assertSame('librenms:port:20', $items[0]['id']);
        $this->assertSame(20, $items[0]['local_graph_id']);
        $this->assertSame(2, $items[0]['device_id']);
        $this->assertStringContainsString('Edge Two', $items[0]['label']);
    }

    public function testSingleTermMatchesDeviceOrPortFields(): void
    {
        $ids = fn (string $term) => array_column($this->pick('datasources', ['term' => $term])['items'], 'id');

        $this->assertSame(['librenms:port:10', 'librenms:port:11'], $ids('core1'));        // hostname / sysName
        $this->assertSame(['librenms:port:10', 'librenms:port:11'], $ids('Core One'));     // display
        $this->assertSame(['librenms:port:20'], $ids('edge-sys'));                         // sysName
        $this->assertSame(['librenms:port:11'], $ids('GigabitEthernet0/2'));               // ifDescr
        $this->assertSame(['librenms:port:10'], $ids('uplink'));                           // ifAlias
        $this->assertSame(['librenms:port:10', 'librenms:port:20'], $ids('Gi0/1'));        // ifName on both devices
    }

    public function testHostAndIfnameTermSplitsIntoDeviceAndPortFilters(): void
    {
        $ids = fn (string $term) => array_column($this->pick('datasources', ['term' => $term])['items'], 'id');

        $this->assertSame(['librenms:port:10'], $ids('core1 Gi0/1'));
        $this->assertSame(['librenms:port:20'], $ids('edge2 Gi0/1'));
        $this->assertSame([], $ids('core1 customer'));
    }

    public function testGraphIdsResolvePortLabels(): void
    {
        foreach (['graphs', 'datasources'] as $action) {
            $data = $this->pick($action, ['graph_ids' => '20,10,9999', 'target' => 'node_picker', 'include_rrds' => '1']);
            $this->assertSame(['librenms:port:10', 'librenms:port:20'], array_column($data['items'], 'id'));
            $this->assertSame([], $data['items'][0]['rrds']);
            $this->assertStringContainsString('uplink', $data['items'][0]['label']);
        }
        $this->assertSame([], $this->pick('datasources', ['graph_ids' => 'abc'])['items']);
    }

    public function testHasAccessFiltersDevicesAndPorts(): void
    {
        Device::$accessibleIds = [1];
        $this->assertSame(['/device/1'], array_column($this->pick('graphs')['items'], 'id'));

        Device::$accessibleIds = null;
        Port::$accessibleIds = [20];
        $this->assertSame(['librenms:port:20'], array_column($this->pick('datasources')['items'], 'id'));
        $this->assertSame([], $this->pick('datasources', ['graph_ids' => '10'])['items']);
    }
}
