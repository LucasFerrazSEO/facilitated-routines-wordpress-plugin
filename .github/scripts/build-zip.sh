#!/usr/bin/env bash
# Builds the package from the committed files. What stays out is listed in .gitattributes (export-ignore).
# Usage: bash .github/scripts/build-zip.sh [commit] [output folder] [expected version]
set -euo pipefail

slug=facilitated-routines
ref="${1:-HEAD}"
out="${2:-dist}"
version="${3:-}"

root="$(git rev-parse --show-toplevel)"
mkdir -p "$out"
out="$(cd "$out" && pwd)"
cd "$root"

# The dates come from the commit. UTC keeps them equal on every machine.
TZ=UTC git archive --format=zip -9 --prefix="$slug/" --output="$out/$slug.zip" "$ref"

# Only what is listed here goes into the package. A new folder or type of file has to be added on purpose.
allowed='^(facilitated-routines\.php|uninstall\.php|readme\.txt)$'
allowed="$allowed|^(includes|src)/([A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\.(php|js|css)$"
allowed="$allowed|^assets/([A-Za-z0-9_-]+/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.(js|css|svg|png)$"
allowed="$allowed|^assets/fonts/([a-z0-9-]+\.woff2|[a-z0-9-]+-OFL\.txt|CREDITS\.txt)$"
allowed="$allowed|^languages/facilitated-routines[A-Za-z_-]*\.(pot|po|mo)$|^languages/facilitated-routines-[A-Za-z_]+-[0-9a-f]{32}\.json$"

list="$(git archive --format=tar --prefix="$slug/" "$ref" | tar -tf - | sed "s#^$slug/##" | grep -v '/$' | grep -v '^$')"
bad="$(printf '%s\n' "$list" | grep -Ev "$allowed" || true)"
if [ -n "$bad" ]; then
  printf 'ERROR: files that must not be in the package:\n%s\n' "$bad" >&2
  exit 1
fi
for need in facilitated-routines.php readme.txt uninstall.php; do
  if ! printf '%s\n' "$list" | grep -qx "$need"; then
    echo "ERROR: $need is missing from the package" >&2
    exit 1
  fi
done

# A font only goes with its license and its credits.
for font in $(printf '%s\n' "$list" | grep -E '^assets/fonts/.*\.woff2$' || true); do
  name="$(basename "$font" .woff2)"
  for need in "assets/fonts/${name%-[0-9]*}-OFL.txt" assets/fonts/CREDITS.txt; do
    if ! printf '%s\n' "$list" | grep -qxF "$need"; then
      echo "ERROR: $font is in the package without $need" >&2
      exit 1
    fi
  done
  if ! git cat-file blob "$ref:assets/fonts/CREDITS.txt" | grep -qF "$name.woff2"; then
    echo "ERROR: $font is not in assets/fonts/CREDITS.txt" >&2
    exit 1
  fi
done

# Opens the finished zip: same files, same bytes and the right version.
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
unzip -q "$out/$slug.zip" -d "$tmp/zip"
mkdir "$tmp/git"
git archive --format=tar --prefix="$slug/" "$ref" | tar -xf - -C "$tmp/git"
diff -r "$tmp/git" "$tmp/zip"
if [ -n "$(find "$tmp/zip" -type l)" ]; then
  echo "ERROR: symbolic link in the package" >&2
  exit 1
fi
php .github/scripts/check-metadata.php "$tmp/zip/$slug" "$version"

cd "$out"
sha256sum "$slug.zip" > "$slug.zip.sha256"
cat "$slug.zip.sha256"
echo "files: $(printf '%s\n' "$list" | wc -l | tr -d ' ')"
