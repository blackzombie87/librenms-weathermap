# Test stubs for LibreNMS classes

The plugin runs inside LibreNMS 26.12 and calls LibreNMS classes. Tests run standalone (Orchestra Testbench),
so `tests/Stubs/` provides **signature-exact** minimal replacements. They are autoloaded only in tests
(`autoload-dev` in `composer.json`), never shipped.

| Stub | Real class (checked against `.ref/librenms`) | Test hooks |
|---|---|---|
| `App\ConfigRepository` + `App\Facades\LibrenmsConfig` | same | `new ConfigRepository([...])` bound as `librenms-config`; `LibrenmsConfig::set('rrd_dir', ...)` |
| `LibreNMS\Data\Store\Rrd` + `App\Facades\Rrd` | same (`name()` returns `RrdPath`, `portName()`, `safeName()`) | none |
| `LibreNMS\RRD\RrdPath` (final readonly) | same | none |
| `LibreNMS\RRD\Backend\RrdBackendInterface` | same | `FakeRrdBackend` (test-only, same namespace): set `$xportResult`, read `$xportCalls` |
| `LibreNMS\Util\Binaries` | same (`path()`, `find()`) | `->set('fping', '/usr/bin/fping')` |
| `App\Models\Device`, `Port` | same method names (`displayName()`, `scopeHasAccess($query, User $user): Builder`, `Port::getLabel()`) | `Device::$accessibleIds` / `Port::$accessibleIds` (null = all). Plain Eloquent models, no BaseModel/DeviceRelatedModel parents. `Port::device()` (BelongsTo) and `Device::ports()` (HasMany) added by WP-09 for the editor pickers |
| `App\Models\Plugin`, `App\Models\User` | same table keys | `User` is a plain `Authenticatable` |
| `App\Plugins\PluginManager` | implements the real `LibreNMS\Interfaces\Plugins\PluginManagerInterface` | `->enabled['weathermap'] = true/false`, `->settings[...]`, `->hooks` |
| named routes `plugin.page`, `device.overview`, `device.port`, `graph` | `routes/web.php` of LibreNMS | defined in `TestCase::defineRoutes()` |

## Writing tests

* **Unit** (no app): extend `LibrenmsWeathermap\Tests\UnitTestCase`. Use `$this->tempDir()` for scratch dirs and
  `Support::loadShim()` to load `src/Engine/cacti-shim.php` (once WP-06 provides it). Stub classes can be
  instantiated directly (`new \LibreNMS\Data\Store\Rrd()`), but facades need the container, so use a Feature test for those.
* **Feature** (Testbench, provider booted): extend `LibrenmsWeathermap\Tests\TestCase`.
  * `$this->actingAsUser(['global-read'])`, `['global-read', 'admin']`, `['global-read', 'admin', 'plugin.admin']`
    authenticate a stub `User`. Gates `global-read`, `admin`, `plugin.admin` are defined in `TestCase::setUp()`
    from the user's abilities; override `$gateAbilities` to define more.
  * `$this->pluginManager()->enabled['weathermap'] = false` before `setUp` completes (override `defineEnvironment`) to test the disabled state.
  * LibreNMS data reader: `app(RrdBackendInterface::class)` is a `FakeRrdBackend`; set `xportResult`.
  * `LibrenmsConfig` is the in-memory `ConfigRepository`; `rrd_dir` defaults to `sys_get_temp_dir().'/wm-rrd'`.
  * DB: Testbench sqlite in-memory (`testing` connection). Add `use RefreshDatabase;` and `defineDatabaseMigrations()` when a test needs tables.
* Warnings, notices, deprecations and risky tests fail (see `phpunit.xml`), like LibreNMS dev runs.

## Extending stubs

Only add what the plugin uses, copy the signature from `.ref/librenms` (namespace, method name, parameter and return types)
and keep behaviour minimal and configurable via static/public test hooks. A stub needed by several WPs goes here; a stub
needed by one test can live in that test file. A new namespace root needs a PSR-4 line in `composer.json` `autoload-dev`
(then `composer dump-autoload`).
