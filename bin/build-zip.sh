#!/usr/bin/env bash
# PrideChecker — Release-ZIP bauen (dist/pridechecker-core-<Version>.zip)
# Enthält pc-version.txt für den Auto-Updater; NIE config/config.php.
set -euo pipefail
cd "$(dirname "$0")/.."

VERSION=$(grep -oP "define\('PC_VERSION', '\K[0-9.]+" src/bootstrap.php)
OUT="dist/pridechecker-core-${VERSION}.zip"
mkdir -p dist
rm -f dist/pridechecker-core-*.zip

python3 - "$OUT" "$VERSION" <<'PY'
import sys, zipfile, pathlib

out, version = sys.argv[1], sys.argv[2]
root = pathlib.Path(".")
include_dirs = ["src", "templates", "assets", "config", "install", "bin", "languages"]
include_files = ["index.php", "install.php", ".htaccess"]

with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as z:
    z.writestr("pc-version.txt", version + "\n")
    for d in include_dirs:
        for p in sorted((root / d).rglob("*")):
            if p.is_file() and "__pycache__" not in p.parts \
                    and not (d == "config" and p.name == "config.php") \
                    and not (d == "bin" and p.name == "build-zip.sh"):
                z.write(p, p.relative_to(root))
    for f in include_files:
        z.write(root / f, f)
print(out)
PY
sha256sum "$OUT"
