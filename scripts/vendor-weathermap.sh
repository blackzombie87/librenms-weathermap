#!/usr/bin/env bash
#
# Generates weathermap-core/ from the upstream Cacti plugin_weathermap tag,
# patches/ and weathermap-local/.  Never edit weathermap-core/ by hand.
#
#   scripts/vendor-weathermap.sh [--tag v2.2.2] [--source DIR] [--check]
#
#   --tag TAG     upstream tag (default: v2.2.2)
#   --source DIR  use an existing checkout of that tag instead of cloning
#   --check       regenerate into a temp dir and diff against weathermap-core/;
#                 exit 1 on drift, nothing is written
#
# Needs: bash (3.2+ is fine), git, php (>= 8.0), find, diff, cp, sort.
# Pipeline: copy include list -> drop excludes -> gettext rewrite (__ -> wm__)
#           -> apply patches/{lib,js,css}/*.patch (so patches are written against
#           the REWRITTEN tree) -> overlay weathermap-local/ -> VERSION, PATCHES.md
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
TAG="v2.2.2"
SOURCE=""
CHECK=0
UPSTREAM_URL="https://github.com/Cacti/plugin_weathermap"

while [ $# -gt 0 ]; do
    case "$1" in
        --tag) TAG="${2:?--tag needs a value}"; shift 2 ;;
        --source) SOURCE="${2:?--source needs a value}"; shift 2 ;;
        --check) CHECK=1; shift ;;
        -h|--help) sed -n '2,16p' "$0"; exit 0 ;;
        *) echo "unknown argument: $1" >&2; exit 2 ;;
    esac
done

die() { echo "vendor-weathermap: $*" >&2; exit 1; }

WORK="$(mktemp -d "${TMPDIR:-/tmp}/wm-vendor.XXXXXX")"
[ -n "$WORK" ] && [ -d "$WORK" ] || die "cannot create temp dir"
trap 'rm -rf "${WORK:?}"' EXIT

# 1. upstream source ---------------------------------------------------------
if [ -z "$SOURCE" ]; then
    git clone --quiet --depth 1 --branch "$TAG" "$UPSTREAM_URL" "$WORK/upstream" || die "clone of $TAG failed"
    SOURCE="$WORK/upstream"
fi
[ -d "$SOURCE/lib" ] || die "$SOURCE does not look like plugin_weathermap"
COMMIT="$(git -C "$SOURCE" rev-parse HEAD)" || die "$SOURCE is not a git checkout"
DESC="$(git -C "$SOURCE" describe --tags --exact-match 2>/dev/null || true)"
[ "$DESC" = "$TAG" ] || die "source checkout is at '${DESC:-no tag}', expected $TAG"

OUT="$WORK/core"
mkdir -p "$OUT/lib" "$OUT/images" "$OUT/js" "$OUT/css" "$OUT/docs/example"

# 2. include list ------------------------------------------------------------
cp -R "$SOURCE/lib/." "$OUT/lib/"
cp -R "$SOURCE/images/." "$OUT/images/"
cp -R "$SOURCE/js/." "$OUT/js/"
cp -R "$SOURCE/css/." "$OUT/css/"
cp "$SOURCE"/docs/example/*.ttf "$OUT/docs/example/"
cp "$SOURCE/LICENSE" "$SOURCE/COPYING" "$OUT/"

# 3. excludes (path<TAB>reason), relative to the tree ------------------------
EXCLUDES="$WORK/excludes.tsv"
printf '%s\t%s\n' \
    "lib/poller-common.php" "Cacti poller integration (DB, cacti_* APIs)" \
    "lib/viewer.controls.php" "Cacti viewer page controls" \
    "lib/editor.config-delete.php" "Cacti editor config-delete UI" \
    "lib/map-title.php" "Cacti page-title helper" \
    "lib/pre/WeatherMapPreProcessorExample.php" "example plugin, not used" \
    "lib/post/WeatherMapPostProcessorExample.php" "example plugin, not used" \
    "lib/datasources/WeatherMapDataSource_cacti.php" "Cacti-only datasource (B16)" \
    "lib/datasources/WeatherMapDataSource_cactihost.php" "Cacti-only datasource (B16)" \
    "lib/datasources/WeatherMapDataSource_cactithold.php" "Cacti-only datasource (B16)" \
    "lib/datasources/WeatherMapDataSource_dsstats.php" "Cacti-only datasource (B16)" \
    "lib/datasources/WeatherMapDataSource_external.php.disabled" "disabled command-executing datasource, not shipped" \
    "lib/datasources/WeatherMapDataSource_skeleton.php.txt" "developer template, not code" \
    "js/map-cycle.js" "Cacti map-cycle page script" \
    "js/idle-timer.min.js" "Cacti map-cycle dependency" \
    "images/s_tab_weathermap.gif" "Cacti tab image" \
    "images/s_tab_weathermap_red.gif" "Cacti tab image" \
    "images/tab_weathermap.gif" "Cacti tab image" \
    "images/tab_weathermap_red.gif" "Cacti tab image" \
    > "$EXCLUDES"
# Not copied at all (whole upstream areas): weathermap-cacti-*.php, setup.php, index.php,
# includes/, locales/, cli/, check.php, tests/, output/, configs/, docs/ (except fonts),
# weathermap (CLI wrapper), manifest.json, INFO, *.md, phpunit.xml, infection.json.

TAB="$(printf '\t')"
while IFS="$TAB" read -r path reason; do
    [ -e "$OUT/$path" ] || die "exclude not found upstream: $path"
    rm -f "${OUT:?}/${path:?}"
done < "$EXCLUDES"

# 4. verify: nothing included references an excluded file --------------------
bad=0
while IFS="$TAB" read -r path reason; do
    case "$path" in lib/*|js/*) ;; *) continue ;; esac
    base="$(basename "$path")"
    base="${base%.disabled}"; base="${base%.txt}"
    hits="$(grep -rnF "$base" "$OUT/lib" "$OUT/js" 2>/dev/null || true)"
    if [ -n "$hits" ]; then
        echo "included file references excluded $path:" >&2
        echo "$hits" >&2
        bad=1
    fi
done < "$EXCLUDES"
[ "$bad" = 0 ] || die "an exclude is still referenced; keep that file and note why"

# 5. gettext rewrite (ED2) ---------------------------------------------------
php "$ROOT/scripts/rewrite-gettext.php" "$OUT"

# 6. patches ------------------------------------------------------------------
PATCHLIST="$WORK/patches.txt"
: > "$PATCHLIST"
for sub in lib js css; do
    if [ -d "$ROOT/patches/$sub" ]; then
        find "$ROOT/patches/$sub" -maxdepth 1 -name '*.patch' | LC_ALL=C sort >> "$PATCHLIST"
    fi
done
while IFS= read -r p; do
    [ -n "$p" ] || continue
    ( cd "$OUT" && git apply --check "$p" ) || die "patch does not apply: $p"
    ( cd "$OUT" && git apply "$p" ) || die "patch failed: $p"
done < "$PATCHLIST"

# 7. local overlay ------------------------------------------------------------
LOCALLIST="$WORK/local.txt"
if [ -d "$ROOT/weathermap-local" ]; then
    cp -R "$ROOT/weathermap-local/." "$OUT/"
    ( cd "$ROOT/weathermap-local" && find . -type f ! -name '.gitkeep' | sed 's|^\./||' | LC_ALL=C sort ) > "$LOCALLIST"
else
    : > "$LOCALLIST"
fi

# 8. VERSION and PATCHES.md ---------------------------------------------------
printf 'Vendored from %s tag %s (commit %s)\n' "$UPSTREAM_URL" "$TAG" "$COMMIT" > "$OUT/VERSION"

{
    echo "# weathermap-core patches"
    echo
    echo "This directory is GENERATED by \`scripts/vendor-weathermap.sh\`. Do not edit by hand."
    echo
    echo "Upstream: $UPSTREAM_URL, tag $TAG, commit $COMMIT"
    echo
    echo "## Gettext rewrite"
    echo
    echo "Cacti-style \`__(\` / \`\\__(\` calls in all upstream PHP files are rewritten to \`wm__(\` by \`scripts/rewrite-gettext.php\` before patches are applied."
    echo
    echo "## Applied patches (in order)"
    echo
    if [ -s "$PATCHLIST" ]; then
        while IFS= read -r p; do
            [ -n "$p" ] || continue
            purpose="$(grep -v '^[[:space:]]*$' "$p" | head -n 1)"
            echo "- \`${p#"$ROOT"/patches/}\`: $purpose"
        done < "$PATCHLIST"
    else
        echo "(none)"
    fi
    echo
    echo "## Local files (from weathermap-local/)"
    echo
    if [ -s "$LOCALLIST" ]; then
        while IFS= read -r f; do echo "- \`$f\`"; done < "$LOCALLIST"
    else
        echo "(none)"
    fi
    echo
    echo "## Excluded upstream files"
    echo
    while IFS="$TAB" read -r path reason; do
        echo "- \`$path\`: $reason"
    done < "$EXCLUDES"
    echo "- Not copied: \`weathermap-cacti-*.php\`, \`setup.php\`, \`index.php\`, \`includes/\`, \`locales/\`, \`cli/\`, \`check.php\`, \`tests/\`, \`output/\`, \`configs/\`, \`docs/\` (except \`docs/example/*.ttf\`), other top-level files: Cacti UI / dev tooling"
} > "$OUT/PATCHES.md"

# 9. write or check -----------------------------------------------------------
if [ "$CHECK" = 1 ]; then
    if diff -r "$OUT" "$ROOT/weathermap-core" > "$WORK/diff.txt" 2>&1; then
        echo "weathermap-core is up to date ($TAG, $COMMIT)"
        exit 0
    fi
    head -n 40 "$WORK/diff.txt" >&2
    die "weathermap-core drifted from patches/ + weathermap-local/ + upstream; re-run without --check"
fi

rm -rf "${ROOT:?}/weathermap-core"
mkdir -p "$ROOT/weathermap-core"
cp -R "$OUT/." "$ROOT/weathermap-core/"
echo "weathermap-core regenerated from $TAG ($COMMIT)"
