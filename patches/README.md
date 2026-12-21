# patches/

Our changes to upstream Cacti plugin_weathermap files. Applied by `scripts/vendor-weathermap.sh` to the vendored tree, in this order: `patches/lib/*.patch`, `patches/js/*.patch`, `patches/css/*.patch`, each sorted by name (`NNNN-short-name.patch`).

Rules:

- Patches are written against the tree AFTER the mechanical gettext rewrite (`__(` is already `wm__(`) and paths are relative to `weathermap-core/` (`a/lib/...` / `b/lib/...`, `-p1`).
- The first non-empty line of every patch file is a one-line purpose; it is copied into `weathermap-core/PATCHES.md`. `git apply` ignores text before the first `diff --git` line, so put a plain text line there.
- Every patch is checked with `git apply --check` first; the script fails loudly if one does not apply.
- Mark changed spots in PHP with a `LIBRENMS-PATCH` comment.
- Never edit `weathermap-core/` directly. Edit patches or `weathermap-local/`, then run `scripts/vendor-weathermap.sh`. `scripts/vendor-weathermap.sh --check` fails on drift.
- Files we add (not patches) go to `weathermap-local/`.
