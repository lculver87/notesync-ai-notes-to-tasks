#!/usr/bin/env bash
# Build a WordPress.org-ready plugin zip with no hidden or dev files.
#
# Usage (from anywhere):
#   ./bin/build-zip.sh
#   ./bin/build-zip.sh /path/to/notesync-ai-notes-to-tasks.zip
#
# Output defaults to ../notesync-ai-notes-to-tasks.zip next to the plugin folder.
set -euo pipefail

PLUGIN_SLUG="notesync-ai-notes-to-tasks"
PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
PARENT_DIR="$(dirname "$PLUGIN_DIR")"
OUTPUT="${1:-${PARENT_DIR}/${PLUGIN_SLUG}.zip}"

if [[ "$(basename "$PLUGIN_DIR")" != "$PLUGIN_SLUG" ]]; then
	echo "ERROR: Plugin directory must be named ${PLUGIN_SLUG} (found $(basename "$PLUGIN_DIR"))." >&2
	exit 1
fi

cd "$PARENT_DIR"
rm -f "$OUTPUT"

# Stage into a clean temp tree so .git and other ignored paths never enter the zip.
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

mkdir -p "${STAGE}/${PLUGIN_SLUG}"

# Copy tracked/runtime files only; exclude VCS, tooling, and hidden paths.
rsync -a \
	--exclude '.git/' \
	--exclude '.gitignore' \
	--exclude '.gitattributes' \
	--exclude '.github/' \
	--exclude '.DS_Store' \
	--exclude 'node_modules/' \
	--exclude 'src/' \
	--exclude 'bin/' \
	--exclude 'package.json' \
	--exclude 'package-lock.json' \
	--exclude 'npm-shrinkwrap.json' \
	--exclude 'webpack.config.js' \
	--exclude 'tailwind.config.js' \
	--exclude 'postcss.config.js' \
	--exclude 'README.md' \
	--exclude '*.zip' \
	--exclude '.*' \
	--exclude '*/.*' \
	"${PLUGIN_DIR}/" "${STAGE}/${PLUGIN_SLUG}/"

# Belt-and-suspenders: remove any leftover hidden files/dirs.
find "${STAGE}/${PLUGIN_SLUG}" \( -name '.*' -o -name '*.gitkeep' \) -print0 | xargs -0 rm -rf

(
	cd "$STAGE"
	zip -r "$OUTPUT" "$PLUGIN_SLUG" -x '*/.*' -x '*/.*/' -x '*.gitkeep'
)

echo "Wrote $OUTPUT"

HIDDEN="$(unzip -l "$OUTPUT" | awk '{print $4}' | grep -E '(^|/)\.|/\.[^/]+' || true)"
if [[ -n "$HIDDEN" ]]; then
	echo "ERROR: Hidden files found in zip:" >&2
	echo "$HIDDEN" >&2
	rm -f "$OUTPUT"
	exit 1
fi

echo "Verified: no hidden files in archive."
unzip -l "$OUTPUT" | tail -n +4 | head -n -2 | awk '{print $4}' | head -40
echo "..."
unzip -l "$OUTPUT" | tail -n 1
