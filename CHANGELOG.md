# Changelog

## 1.0.0 - 2026-12-21

Rewrite of the plugin for LibreNMS 26.12 and PHP 8.4.

- Engine: Cacti plugin_weathermap v2.2.2, vendored by `scripts/vendor-weathermap.sh` from the upstream tag plus
  patches (`weathermap-core/PATCHES.md`).
- Editor: new standalone editor ported from 2.2.2, with image library and a LibreNMS port picker.
- Viewer: map list as plugin page, Bootstrap hover popover, traffic pulse animation.
- Data: `librenms:port:N[:DSIN:DSOUT]` targets read through the LibreNMS RRD backend (rrdtool, php-rrd,
  rrdcached).
- Scheduling: `weathermap:generate` via the LibreNMS scheduler; options `--map`, `--force`, `--as-user`.
- Security: every route requires a login (`global-read` / `admin` / `plugin.admin`); plugin routes 404 while
  disabled; outputs stored outside the webroot; ICON, BACKGROUND, FONTDEFINE and INCLUDE paths restricted to
  allowed directories and file types; link URL schemes checked; editor writes require POST; settings validated
  and confined to the storage tree.
- INCLUDE: relative paths resolve against the map's directory, then the configs directory; a leading `configs/`
  (Cacti layout) is accepted.
- Storage layout under `storage/app/weathermap/` with an upload overlay for images; `weathermap-core/` is
  read-only at runtime.
- Tooling: Pint with LibreNMS rules, PHPUnit on Testbench, CI on PHP 8.4 and 8.5.
