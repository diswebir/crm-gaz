#!/usr/bin/env bash
# Build dist/crm-gaz.zip for direct upload to cPanel (no terminal required on the host).
# The archive is produced from git HEAD so no local junk leaks in. Only *tracked* files
# ship — storage/ and uploads/ contribute only their .htaccess/.gitkeep placeholders.
set -euo pipefail

cd "$(dirname "$0")/.."
ROOT="$(pwd)"
OUT="$ROOT/dist/crm-gaz.zip"

command -v git >/dev/null || { echo "build requires git" >&2; exit 1; }
rm -rf "$ROOT/dist"
mkdir -p "$ROOT/dist"

echo "→ archiving tracked files from git HEAD (exclusions applied)…"
git archive --format=zip --prefix=crm-gaz/ -o "$OUT" HEAD -- \
  ':!.github' \
  ':!crm.md' \
  ':!tests' \
  ':!docs' \
  ':!build' \
  ':!config/config.ci.php'

echo "→ verifying archive contents…"
python3 - "$OUT" <<'PY'
import sys, zipfile
required = ['crm-gaz/index.php', 'crm-gaz/.htaccess', 'crm-gaz/README.md',
            'crm-gaz/app/Core/autoload.php', 'crm-gaz/database/migrations/0006_collab.sql',
            'crm-gaz/config/config.sample.php', 'crm-gaz/resources/css/app.css',
            'crm-gaz/resources/fonts/vazirmatn-arabic-400-normal.woff2',
            'crm-gaz/uploads/.htaccess', 'crm-gaz/uploads/brand/.gitkeep',
            'crm-gaz/uploads/products/.gitkeep', 'crm-gaz/storage/logs/.gitkeep',
            'crm-gaz/storage/backups/.gitkeep', 'crm-gaz/storage/uploads/.htaccess']
forbidden_substrings = ['config/config.php', 'config/config.ci.php', '/tests/', '.git/',
                        'node_modules', '/docs/', '/.github/', '/build/', 'crm.md']
allowed_placeholders = ('.gitkeep', '.htaccess')
with zipfile.ZipFile(sys.argv[1]) as zf:
    names = zf.namelist()
    missing = [r for r in required if r not in names]
    bad = []
    for n in names:
        if n.endswith('/'):
            continue  # directory placeholder entries from git archive are fine
        for f in forbidden_substrings:
            if f in n:
                bad.append(n)
                break
        else:
            # no user content may leak: storage/ and uploads/ files must be placeholders
            if ('/storage/' in n or '/uploads/' in n) and not n.endswith(allowed_placeholders):
                bad.append(n)
    if missing:
        print('MISSING from zip:', missing); sys.exit(1)
    if bad:
        print('FORBIDDEN entries in zip:', bad); sys.exit(1)
    print('zip OK: %d files' % len(names))
PY

SIZE=$(du -h "$OUT" | cut -f1)
COUNT=$(python3 -c "import zipfile; print(len(zipfile.ZipFile('$OUT').namelist()))")
echo "=== build complete: $OUT ($COUNT files, $SIZE)"
echo "Upload+Extract in cPanel File Manager, then open the app URL and follow the wizard (see README.md)."
