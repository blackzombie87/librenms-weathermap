# Migrating from the legacy Weathermap plugin

For users of the legacy [librenms-plugins/Weathermap](https://github.com/librenms-plugins/Weathermap) (Network
Weathermap 0.98a, installed under `html/plugins/Weathermap/`). The engine here is Cacti plugin_weathermap
v2.2.2. Existing configs may need the adjustments below.

## Steps

1. Install this plugin (see the [README](../README.md#installation)): `lnms plugin:add`, `lnms migrate`,
   `php artisan optimize:clear`. The plugin enables itself.
2. Copy your `.conf` files (uploads in the manage page are limited to 512 KB) from `html/plugins/Weathermap/configs/` to `storage/app/weathermap/configs/`. File
   names must match `[A-Za-z0-9][A-Za-z0-9._-]*.conf`. Each file becomes a map with its own id.
3. Copy custom icons and backgrounds into `storage/app/weathermap/images/objects/` and `.../backgrounds/` (or
   upload them in the editor). Custom fonts: see "Config rules" below.
4. Run `lnms weathermap:generate`. Warnings are printed per map.
5. Check each map under *Plugins -> Weathermap*. Targets without data render as no-data links.
6. Remove the legacy plugin and its cron entry. Maps are now rendered by the LibreNMS scheduler (every 5
   minutes, `librenms-scheduler.cron` must be installed); no own cron entry is needed.

## What changed

| Legacy | This plugin |
|---|---|
| Configs in `html/plugins/Weathermap/configs/` | `storage/app/weathermap/configs/` |
| Output in `html/plugins/Weathermap/output/`, world-readable | `storage/app/weathermap/output/` (`map-{id}.*`), streamed by authenticated controllers (`global-read`) |
| `editor.php`, secured by hand | Editor behind the LibreNMS `admin` gate |
| Own cron entry | `weathermap:generate` via the LibreNMS scheduler |

## Config rules

### TARGET

- Absolute RRD paths keep working (read with rrdtool; rrdtool must be installed for them).
- Relative RRD paths resolve against the LibreNMS `rrd_dir` and render with a warning (`WMLNMS03`). Use an
  absolute path or, better, `librenms:port:N` (optionally `:DSIN:DSOUT`). `librenms:port:` targets are read
  through the LibreNMS RRD backend (so rrdcached and php-rrd work) and survive hostname or `rrd_dir` changes.
  The port id is in the port page URL, or use the editor's port picker.
- Unqualified targets default to `INOCTETS` / `OUTOCTETS`. The defaults can be changed on the settings page,
  or per map with `SET rrd_default_in_ds` / `SET rrd_default_out_ds`.

### OVERLIBGRAPH, INFOURL

`OVERLIBGRAPH`, `INFOURL` and notes are shown in a Bootstrap popover in the viewer; the overLIB markup of the
engine is not used. Link URLs are scheme-checked: only http, https and relative URLs are kept, so `javascript:`
links are dropped.

### Icons and backgrounds

`ICON` and `BACKGROUND` must resolve to a png, jpg, jpeg or gif below `images/` of the engine tree or of the
storage overlay (`storage/app/weathermap/images/{objects,backgrounds}`). Absolute paths elsewhere, `../`
escapes and URLs are refused with a warning.

### Fonts

`FONTDEFINE` fonts (ttf, otf, gdf) must be in `weathermap-core/docs/example`, the map's directory or the
configs directory.

### INCLUDE

Only `.conf` files inside the configs directory (or the main map's directory) are read. A relative path is
looked up in the main map's directory, then in the configs directory, so `INCLUDE common.conf` works (bare file
names are recommended). A leading `configs/` as in the Cacti layout (`INCLUDE configs/common.conf`) keeps
working. Absolute paths are used as given; `../` escapes and files outside those directories are refused with
a warning. The directive is written back unchanged when the editor saves. Maps with a skipped `INCLUDE` are not
saved by the editor.

## Not in this port

- Per-map ACLs: any user with `global-read` can view active maps, admins manage and edit.
- Per-map schedules: one schedule for all maps (`schedule_interval`).
- Map groups.
- Unauthenticated wallboard / map cycle URLs. Use a read-only LibreNMS user on the wallboard machine.
- Cacti-only data sources: `poller_output`, boost, `dsstats`, `thold` and `cactihost` targets.
