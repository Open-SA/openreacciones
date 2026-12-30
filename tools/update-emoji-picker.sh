#!/usr/bin/env bash

#
# -------------------------------------------------------------------------
# openreacciones plugin for GLPI
# -------------------------------------------------------------------------
#
# LICENSE
#
# This file is part of openreacciones.
#
# openreacciones is free software; you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation; either version 2 of the License, or
# any later version.
#
# openreacciones is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with openreacciones. If not, see <http://www.gnu.org/licenses/>.
# -------------------------------------------------------------------------
# @copyright Copyright (C) 2026 by openreacciones plugin team.
# @license   GPLv2 https://www.gnu.org/licenses/gpl-2.0.html
# @link      https://github.com/Open-SA/openreacciones
# -------------------------------------------------------------------------
#

set -euo pipefail

cd "$(dirname "$0")/.."

LANGS=(es en)
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

(
    cd "$TMP"
    npm init -y >/dev/null
    npm install --no-audit --no-fund --silent emoji-picker-element emoji-picker-element-data
)

SRC="$TMP/node_modules"
LIB="public/lib"

rm -rf "$LIB/emoji-picker-element" resources/emoji-data
mkdir -p "$LIB/emoji-picker-element/i18n" resources/emoji-data

for f in index.js picker.js database.js LICENSE package.json; do
    cp "$SRC/emoji-picker-element/$f" "$LIB/emoji-picker-element/"
done

for lang in "${LANGS[@]}"; do
    cp "$SRC/emoji-picker-element/i18n/$lang.js" "$LIB/emoji-picker-element/i18n/"
    cp "$SRC/emoji-picker-element-data/$lang/cldr/data.json" "resources/emoji-data/$lang.json"
done

cp "$SRC/emoji-picker-element-data/LICENSE" resources/emoji-data/LICENSE
cp "$SRC/emoji-picker-element-data/package.json" resources/emoji-data/package.json
node -e '
const fs = require("fs");
const set = new Set();
for (const lang of process.argv.slice(1)) {
  const data = JSON.parse(fs.readFileSync(`resources/emoji-data/${lang}.json`, "utf8"));
  for (const e of data) {
    set.add(e.emoji);
    (e.skins || []).forEach((s) => set.add(s.emoji));
  }
}
fs.writeFileSync("resources/emojis.txt", [...set].join("\n") + "\n");
console.log(`resources/emojis.txt: ${set.size} emojis`);
' "${LANGS[@]}"

echo "Versiones:"
node -e 'for (const f of ["public/lib/emoji-picker-element","resources/emoji-data"]) { const j = require(process.cwd()+"/"+f+"/package.json"); console.log("  "+j.name+" "+j.version+" ("+j.license+")"); }'
echo "Acordate de subir PLUGIN_OPENREACCIONES_VERSION en setup.php."
