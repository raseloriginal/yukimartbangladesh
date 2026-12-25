#!/usr/bin/env bash
# Puts the version in this checkout online, without GitHub Actions. As root, on the server, after server-setup.sh:
#   bash /root/yukimart-setup/deploy/deploy-here.sh yukimart.normaldesk.site
# It builds as the site's user and hands the result to receive.sh, like GitHub does. It touches no other site.
set -euo pipefail
DOMAIN=${1:?Give the domain, for example: deploy-here.sh yukimart.normaldesk.site}
SITE_USER=${SITE_USER:-yukimart}
APP=/home/$SITE_USER/htdocs/$DOMAIN
ETC=/opt/yukimart
HERE=$(cd "$(dirname "$0")/.." && pwd)
[[ $EUID -eq 0 && -f $APP/.env && -x $ETC/receive.sh ]] || { echo 'Run this as root, after server-setup.sh.'; exit 1; }
composer=$(command -v composer) || { echo 'Composer is not on this server.'; exit 1; }

# Behind Cloudflare every visitor seems to come from Cloudflare. Trust its machines, so login limits count real visitors.
ip=$(ip -4 route get 1.1.1.1 | sed -n 's/.* src \([0-9.]*\).*/\1/p')
if ! getent ahostsv4 "$DOMAIN" | awk '{print $1}' | grep -qx "$ip"; then
    ranges=$( (curl -fsS https://www.cloudflare.com/ips-v4; echo; curl -fsS https://www.cloudflare.com/ips-v6) | grep -E '^[0-9a-f.:]+/[0-9]+$' | paste -sd,) || ranges=
    if [[ -n $ranges ]]; then
        sed -i "s|^TRUSTED_PROXIES=.*|TRUSTED_PROXIES=127.0.0.1,$ranges|" "$APP/.env"
        echo 'Cloudflare: trusted.'
    else
        echo 'CHECK: the list of Cloudflare addresses could not be loaded. Login limits will count all visitors as one.'
    fi
fi

build=/home/$SITE_USER/build
rm -rf "$build"
install -d -o "$SITE_USER" -g "$SITE_USER" "$build"
git -C "$HERE" archive HEAD main realtime | runuser -u "$SITE_USER" -- tar x -C "$build"
echo "Version $(git -C "$HERE" log -1 --format='%h %s')"
(cd "$build" && runuser -u "$SITE_USER" -- env HOME="/home/$SITE_USER" PATH="$ETC/node/bin:/usr/bin:/bin" BIN="$composer" APP="$APP" RECEIVE="$ETC/receive.sh" bash -euo pipefail <<'BUILD'
cd main
php8.3 "$BIN" install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
npm ci --no-audit --no-fund --silent
npm run build --silent
rm -f bootstrap/cache/*.php
cd ..
tar czf version.tar.gz --exclude=main/node_modules --exclude=main/tests --exclude='main/storage/*' main realtime
"$RECEIVE" "$APP" < version.tar.gz
BUILD
)
rm -rf "$build"

code() { curl -ksS -m 20 -o /dev/null -w '%{http_code}' "$@" "https://$DOMAIN/partner/login" || true; }
echo "Login page on this server: $(code --resolve "$DOMAIN:443:127.0.0.1")"
echo "Login page from the internet: $(code)"
