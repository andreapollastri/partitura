#!/usr/bin/env bash
# Creates an empty Fernway: a Symfony application with Partitura linked from this repository.
#
#   tools/docs-demo/bin/setup-app.sh <target-dir>
#
# <target-dir>/fernway  the application, later a git repository
# <target-dir>/work     what the kit needs beside it: Composer's home, prepend.php, router.php, caches
#
# COMPOSER_BIN names another Composer ("php /path/to/composer.phar"). The path repository of Partitura is
# in the COMPOSER_HOME of the kit and not in the composer.json of the app: the dashboard shows that file.
set -euo pipefail

KIT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REPO="$(cd "$KIT/../.." && pwd)"
TARGET="${1:?usage: setup-app.sh <target-dir>}"
mkdir -p "$TARGET"
TARGET="$(cd "$TARGET" && pwd -P)"

case "$TARGET/" in
  "$REPO"/*) echo "The target must be outside the repository: $TARGET" >&2; exit 2 ;;
esac

APP="$TARGET/fernway"
WORK="$TARGET/work"
rm -rf "${TARGET:?}/fernway" "${TARGET:?}/work"
mkdir -p "$APP" "$WORK/composer"
VERSION="$(python3 "$KIT/bin/lock.py" --version)"

cat > "$WORK/composer/config.json" <<JSON
{"repositories": {"partitura": {"type": "path", "url": "$REPO", "options": {"symlink": true, "versions": {"andreapollastri/partitura": "$VERSION"}}}}}
JSON

# The skeleton is what the recipes of the packages write, as `composer create-project` would. Scripts are
# off: they ask a CDN for JavaScript the pages of Fernway do not use.
cp "$KIT/fernway/composer.json" "$APP/"
export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1 COMPOSER_NO_AUDIT=1
export COMPOSER_CACHE_DIR="${COMPOSER_CACHE_DIR:-${XDG_CACHE_HOME:-$HOME/.cache}/composer}"
(cd "$APP" && COMPOSER_HOME="$WORK/composer" ${COMPOSER_BIN:-composer} install --no-scripts --no-progress >"$TARGET/composer.log" 2>&1) \
  || { tail -30 "$TARGET/composer.log" >&2; exit 1; }
python3 "$KIT/bin/lock.py" "$APP/composer.lock"

# Fernway's own configuration, from its first commit. Users and security.yaml come with US-001.
for file in .env config/packages/mailer.yaml config/packages/messenger.yaml config/packages/monolog.yaml; do
  cp "$KIT/fernway/$file" "$APP/$file"
done
# The team opens the dashboard on staging too: the bundle and the kernel have to know that environment.
sed -i.bak "s/PartituraBundle::class => \['dev' => true, 'test' => true\]/PartituraBundle::class => ['dev' => true, 'test' => true, 'staging' => true]/" "$APP/config/bundles.php"
sed -i.bak "s/return \['prod', 'dev', 'test'\];/return ['prod', 'staging', 'dev', 'test'];/" "$APP/src/Kernel.php"
rm -f "$APP/config/bundles.php.bak" "$APP/src/Kernel.php.bak"
grep -q "'staging' => true" "$APP/config/bundles.php" && grep -q "'staging'" "$APP/src/Kernel.php" \
  || { echo "The recipes changed: staging is not in config/bundles.php or src/Kernel.php." >&2; exit 1; }
rm -rf "${APP:?}/var"
# Partitura locks a file of the workspace while it writes it: those locks are nothing to commit.
printf '\n# Locks of the workspace files — per machine\n/.partitura/**/*.lock\n' >> "$APP/.gitignore"

# Loaded before the app by bin/fw and by the server of the traffic: the kit's classes and its runtime
# (php/StoryRuntime.php). It must not load vendor/autoload.php: autoload_runtime.php stops when that is done.
cat > "$WORK/prepend.php" <<PHP
<?php

spl_autoload_register(static function (string \$class): void {
    if (str_starts_with(\$class, 'FernwayDemo\\\\') && is_file(\$file = '$KIT/php/'.substr(\$class, 12).'.php')) {
        require \$file;
    }
});
define('FERNWAY_APP', '$APP');
define('FERNWAY_KIT_CACHE', '$WORK/cache');
\$_SERVER['APP_RUNTIME'] = 'FernwayDemo\\\\StoryRuntime';
PHP

# php -S has no front controller and leaves the environment out of \$_SERVER, where Symfony looks for it.
cat > "$WORK/router.php" <<PHP
<?php

\$public = '$APP/public';
\$path = parse_url(\$_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ('/' !== \$path && is_file(\$public.\$path)) {
    return false;
}
foreach (['APP_ENV', 'APP_DEBUG', 'MAILER_DSN', 'DEMO_KIT'] as \$name) {
    if (false !== \$value = getenv(\$name)) {
        \$_SERVER[\$name] = \$_ENV[\$name] = \$value;
    }
}
if (isset(\$_SERVER['DEMO_KIT'])) {
    require_once '$WORK/prepend.php';
}
// The server writes unbuffered: a dump() would send the headers before the response does.
ob_start();
\$_SERVER['SCRIPT_FILENAME'] = \$public.'/index.php';
\$_SERVER['SCRIPT_NAME'] = \$_SERVER['PHP_SELF'] = '/index.php';

require \$public.'/index.php';
PHP

echo "app:  $APP"
