# LibreNMS Weathermap

The classic PHP Network Weathermap as a LibreNMS v2 plugin. Maps are plain weathermap `.conf` files, rendered
on a schedule by the LibreNMS scheduler and shown (with hover graphs) to logged-in LibreNMS users. Admins edit
maps in the browser with the weathermap editor, including a picker for LibreNMS ports.

The engine is [Cacti plugin_weathermap](https://github.com/Cacti/plugin_weathermap) **v2.2.2** (MIT), vendored
in `weathermap-core/`. The vendored tree is generated from the upstream tag plus our patches; the list of
changes is in [`weathermap-core/PATCHES.md`](weathermap-core/PATCHES.md). This plugin is a fresh port and is
not based on the legacy [librenms-plugins/Weathermap](https://github.com/librenms-plugins/Weathermap) (0.98a);
see [Migrating from the legacy plugin](#migrating-from-the-legacy-plugin).

## Screenshots

A map inside LibreNMS, with the hover graph of a link:

![Map page with hover graph](https://raw.githubusercontent.com/blackzombie87/librenms-weathermap/master/docs/images/map-view.png)

The map list (menu entry *Weathermap*) and the manage page for admins:

![Map list](https://raw.githubusercontent.com/blackzombie87/librenms-weathermap/master/docs/images/map-list.png)

![Manage page](https://raw.githubusercontent.com/blackzombie87/librenms-weathermap/master/docs/images/manage.png)

The editor, here with the link dialog and its LibreNMS port picker:

![Editor with link dialog](https://raw.githubusercontent.com/blackzombie87/librenms-weathermap/master/docs/images/editor.png)

## Requirements

- LibreNMS 26.12 (the v2 plugin system) with PHP 8.4 or newer (`composer.json`: `^8.4`).
- PHP extensions `gd` (with FreeType) and `intl`.
- Optional: `ext-snmp`. It enables `snmp2c:` / `snmp3:` targets; without it they render as "no data".
- Optional: the `rrdtool` binary, only for plain `.rrd` file targets (found through LibreNMS, like its other
  binaries). A map with a plain RRD target fails to render when rrdtool is missing.
- `librenms:port:` targets are read through the LibreNMS RRD backend, so they work with rrdtool, php-rrd and a
  remote rrdcached, and need no local rrdtool.

## Installation

The plugin is published on Packagist as
[`blackzombie87/librenms-weathermap`](https://packagist.org/packages/blackzombie87/librenms-weathermap).
As the LibreNMS user in the LibreNMS directory:

```bash
cd /opt/librenms
./lnms plugin:add blackzombie87/librenms-weathermap
./lnms migrate
php artisan optimize:clear
```

A v2 plugin is enabled automatically when LibreNMS first sees it; it can be disabled under *Overview ->
Plugins -> Plugin Admin* (while disabled, every plugin route answers 404 and nothing is scheduled).

Update with `./lnms plugin:add blackzombie87/librenms-weathermap` again (or a version constraint as second
argument), then `./lnms migrate` and `php artisan optimize:clear`. Remove with
`./lnms plugin:remove blackzombie87/librenms-weathermap`; the maps in `storage/app/weathermap/` are kept.

## Migrating from the legacy plugin

Coming from the old [librenms-plugins/Weathermap](https://github.com/librenms-plugins/Weathermap) under
`html/plugins/Weathermap/`:

1. Install this plugin (see [Installation](#installation)).
2. Copy your `.conf` files from `html/plugins/Weathermap/configs/` to `storage/app/weathermap/configs/` (or
   upload them on the manage page, max 512 KB each). File names must match `[A-Za-z0-9][A-Za-z0-9._-]*.conf`.
3. Copy custom icons and backgrounds to `storage/app/weathermap/images/objects/` and `.../backgrounds/`, or
   upload them in the editor.
4. Run `./lnms weathermap:generate` and read the warnings printed per map.
5. Check each map in the viewer. Consider switching RRD file targets to `librenms:port:N` (the editor's port
   picker does that for you): they survive hostname and `rrd_dir` changes and work with rrdcached.
6. Remove the legacy plugin and its cron entry; the LibreNMS scheduler renders the maps now.

The details (what changed, which config directives behave differently, what is not ported) are in
[docs/MIGRATION.md](docs/MIGRATION.md).

## Usage

1. Put weathermap `.conf` files into `storage/app/weathermap/configs/`, or use *Plugins -> Weathermap ->
   manage* (admin) to upload a `.conf` (max 512 KB) or create a new map and open it in the editor.
2. Maps are rendered every 5 minutes by the LibreNMS scheduler (`librenms-scheduler.cron` must be installed).
   Render by hand with `lnms weathermap:generate`.
3. Maps appear on the plugin page `/plugin/weathermap` (menu entry *Weathermap*).

`weathermap:generate` options: `--map=ID` (id or config file name), `--force` (also render inactive maps),
`--as-user=ID` (read port data as that LibreNMS user, only ports the user may see; default is no filtering).
The interval is `schedule_interval` in `config/weathermap.php` (minutes, 1-59, default 5).

### Targets

```
LINK core1-core2
    NODES core1 core2
    TARGET librenms:port:123
    BANDWIDTH 10G
```

- `librenms:port:N[:DSIN:DSOUT]` reads the port's RRD through LibreNMS. Values are the AVERAGE over the last
  800 seconds, multiplied by 8 (bits per second). Without `:DSIN:DSOUT` the defaults below apply.
- Plain RRD paths (`/opt/librenms/rrd/host/port-id123.rrd`, optional `:DSIN:DSOUT`) use the engine's rrd
  datasource. Relative paths resolve against the LibreNMS `rrd_dir` and produce a warning (`WMLNMS03`).
- Unqualified targets use the data source names `INOCTETS` / `OUTOCTETS` (LibreNMS port RRDs).

### Hover and animation

`OVERLIBGRAPH`, `INFOURL` and notes appear in a Bootstrap popover when hovering a node or link in the viewer.
For `librenms:port:` links without an `OVERLIBGRAPH` the LibreNMS `port_bits` graph is used. Highly utilised
links get a traffic pulse animation, which is disabled under `prefers-reduced-motion`.

### Editor

Admins can edit maps at *manage -> Edit*: a standalone page ported from the 2.2.2 editor (undo/redo, notes,
image library with uploads, colours). The port picker inserts `librenms:port:N` targets together with a
LibreNMS `INFOURL`.

### Settings

*Plugin Admin -> Weathermap settings* (`plugin.admin`): editable `default_in_ds`, `default_out_ds` and
`thumb_size` (50-1000); read-only effective values (rrdtool path, rrdcached, rrd directory, storage
directories).

## Authorization

| What | Gate |
|---|---|
| Map list, map page, image, thumbnail | `global-read` |
| Manage page (upload, create, toggle, reorder, render, delete) and the editor | `admin` |
| Settings page and saving settings | `plugin.admin` |

Every route needs a login; there are no public URLs. Deactivated maps are visible to admins only.

## Storage

Everything runtime lives under `storage/app/weathermap/`:

```
configs/                 map .conf files (and editor lock/temp files)
output/                  map-{id}.png, map-{id}.thumb.png, map-{id}.json (editor previews are temporary per request)
images/objects/          uploaded node icons
images/backgrounds/      uploaded backgrounds
history/                 editor undo/redo history
```

`weathermap-core/` is read-only at runtime. Bundled images are searched first, uploads in the storage overlay
after them. Output files are streamed by authenticated controllers; nothing is served from the webroot.

## Config rules

- `ICON` and `BACKGROUND` must resolve to a png, jpg, jpeg or gif below `images/` of the engine tree or the
  storage overlay.
- `FONTDEFINE` fonts (ttf, otf, gdf) must be in `weathermap-core/docs/example`, the map's directory or the
  configs directory.
- `INCLUDE` only reads `.conf` files inside the configs directory (or the main map's directory). A relative
  path is looked up in the main map's directory, then in the configs directory, so `INCLUDE common.conf`
  works; a leading `configs/` (Cacti layout) is also accepted. Absolute paths are used as given. `../` escapes
  and files outside those directories are refused with a warning.
- Maps larger than 25,000,000 pixels (`WIDTH` x `HEIGHT`) or with a side longer than 10,000 pixels are refused
  with an error (shown as the map's last error), because rendering them would exhaust PHP memory.

## Not in this port

Per-map ACLs, per-map schedules, map groups, an unauthenticated wallboard / map cycle, and the Cacti-only data
sources (`poller_output`, boost, `dsstats`, `thold`, `cactihost` targets).

## Documentation

- [Migrating from the legacy plugin](docs/MIGRATION.md)
- [Development](docs/DEVELOPMENT.md) and the [test VM scripts](dev/README.md)
- [Changelog](CHANGELOG.md)

## Credits

- **Howard Jones** wrote PHP Network Weathermap, the engine and editor everything here is built on
  ([network-weathermap.com](https://www.network-weathermap.com/)).
- **The Cacti Group** and its contributors (in particular thurban) maintain
  [plugin_weathermap](https://github.com/Cacti/plugin_weathermap), the 2.x line this port vendors.
- The authors of the legacy [librenms-plugins/Weathermap](https://github.com/librenms-plugins/Weathermap),
  which brought weathermaps to LibreNMS in the first place.
- The [LibreNMS](https://www.librenms.org/) project for the plugin system, and
  [jQuery UI](https://jqueryui.com/) for the editor widgets.

## About this port

This port was made with AI (Claude by Anthropic): the code, tests and documentation were written by AI agents
under my direction and tested on a real LibreNMS installation. If something looks odd, please open an issue.

## Contributing

Pull requests, bug reports and ideas are very welcome. Open an
[issue](https://github.com/blackzombie87/librenms-weathermap/issues) or a pull request; for code changes see
[docs/DEVELOPMENT.md](docs/DEVELOPMENT.md) (tests, code style, and how the vendored engine is patched).

## License

MIT. The vendored engine is Copyright (C) 2005-2022 Howard Jones and contributors and (C) 2022-2026 The Cacti
Group, Inc. - see `weathermap-core/LICENSE` and `weathermap-core/VERSION`.
