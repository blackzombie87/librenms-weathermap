# Development

## Layout

- `src/`: plugin code (`LibrenmsWeathermap\`), `routes/`, `resources/views/`, `config/`, `database/`.
- `weathermap-core/`: the vendored engine (Cacti plugin_weathermap v2.2.2, see `weathermap-core/VERSION`).
  **Generated. Never edit it by hand.** Changes are listed in `weathermap-core/PATCHES.md`.
- `patches/{lib,js,css}/NNNN-*.patch`: our changes to upstream files. `weathermap-local/`: files we add to the
  engine tree (`setup.php`, the `librenms` datasource).

## Vendoring and patches

```bash
scripts/vendor-weathermap.sh [--tag v2.2.2] [--source DIR] [--check]
```

The script copies the include list from the upstream tag (cloned, or `--source DIR`), drops excluded files,
rewrites Cacti gettext calls (`__(` to `wm__(`, `scripts/rewrite-gettext.php`), applies `patches/` in name
order (lib, js, css), overlays `weathermap-local/` and writes `VERSION` and `PATCHES.md`. `--check` regenerates
into a temp dir and fails on drift; CI runs it.

Patch rules are in [`patches/README.md`](../patches/README.md): patches are written against the gettext-rewritten
tree, the first non-empty line is the purpose (copied to `PATCHES.md`), changed PHP spots carry a
`LIBRENMS-PATCH` comment. To change the engine, edit a patch or `weathermap-local/` and re-run the script.
`scripts/scan-undefined.php` audits the engine for undefined symbols.

## Tests

```bash
composer install
vendor/bin/pint --test
vendor/bin/phpunit
php -d error_reporting=E_ALL tests/smoke-render.php
```

PHPUnit runs on Testbench with minimal LibreNMS stubs in `tests/Stubs`. The fixture RRD tests and the smoke
render need the `rrdtool` binary. CI (`.github/workflows/ci.yml`) runs syntax lint, Pint, PHPUnit and the smoke
render on PHP 8.4 and 8.5, and the vendor check. Code style is Pint (`pint.json`).

## Test environment

See [dev/README.md](../dev/README.md) for deploying to the LibreNMS test VM.
