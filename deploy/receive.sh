#!/usr/bin/env bash
# Runs on the live server as the site's user, when GitHub sends a new version (.github/workflows/live.yml).
# The version comes in as a tar.gz. If a step fails, the version before it is put back.
#   receive.sh /home/yukimart/htdocs/yukimart.normaldesk.site < version.tar.gz
# server-setup.sh copies this file to /opt/yukimart; run that again after changing it.
set -euo pipefail
umask 022

app=$1
work=$HOME/deploy
new=$work/new
old=$work/old
php=/usr/bin/php8.3
# What belongs to the server and not to a version.
keep=(--exclude=/.env --exclude=/storage --exclude=/public/storage)

mkdir -p "$work/backups"
exec 9> "$work/lock"
flock -n 9 || { echo 'Another deployment is running.'; exit 1; }

echo 'Receiving'
rm -rf "$new" && mkdir "$new"
tar xzf - -C "$new"
for file in main/artisan main/vendor/autoload.php main/public/build/manifest.json realtime/server.js; do
    [[ -s $new/$file ]] || { echo "The version is not complete: $file is missing."; exit 1; }
done

setting() { sed -n "s/^$1=//p" "$app/.env"; }
echo 'Saving the database'
export PGPASSWORD
PGPASSWORD=$(setting DB_OWNER_PASSWORD)
backup=$work/backups/$(date +%Y%m%d-%H%M%S).dump
(umask 077 && pg_dump -Fc -h 127.0.0.1 -p "$(setting DB_PORT)" -U "$(setting DB_OWNER_USERNAME)" -f "$backup" "$(setting DB_DATABASE)")
unset PGPASSWORD
find "$work/backups" -name '*.dump' | sort | head -n -10 | xargs -r rm -f

cd "$app"
mkdir -p storage/app/{public,private} storage/framework/{cache/data,sessions,views} storage/logs
rm -rf "$old"
if [[ -f artisan ]]; then
    rsync -a "${keep[@]}" "$app/" "$old/"
fi

undo() {
    trap - ERR
    echo 'FAILED.'
    if [[ -d $old ]]; then
        rsync -a --delete "${keep[@]}" "$old/" "$app/"
        "$php" artisan up || true
        echo 'The version before it is live again.'
    fi
    echo "The database from before this deployment: $backup"
    exit 1
}
trap undo ERR

echo 'Changing the version'
[[ ! -d $old ]] || "$php" artisan down --retry=15
rsync -a --delete "${keep[@]}" "$new/main/" "$app/"
[[ -L public/storage ]] || "$php" artisan storage:link
"$php" artisan migrate --database=owner --force
"$php" artisan config:cache
"$php" artisan route:cache
"$php" artisan view:clear
"$php" artisan view:cache
"$php" artisan up
trap - ERR

if ! cmp -s "$new/realtime/server.js" "$HOME/realtime/server.js"; then
    cp "$new/realtime/server.js" "$new/realtime/package.json" "$HOME/realtime/"
    pkill -u "$(id -u)" -f 'node --env-file=.env server.js' || true # systemd starts it again
fi
rm -rf "$new"
echo 'Live.'
