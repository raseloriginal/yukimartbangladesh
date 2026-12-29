#!/usr/bin/env bash
# Prepares a CloudPanel server for Yukimart. Run it once as root, on the server:
#   git clone https://github.com/raseloriginal/yukimartbangladesh /root/yukimart-setup
#   bash /root/yukimart-setup/deploy/server-setup.sh yukimart.normaldesk.site
#
# Safe to run again: it keeps the site, the database, the passwords and the key it made before.
set -euo pipefail
trap 'echo; echo "STOPPED at line $LINENO. Nothing after this line was done. Fix the message above and run it again."' ERR

DOMAIN=${1:?Give the domain, for example: server-setup.sh yukimart.normaldesk.site}
SITE_USER=${SITE_USER:-yukimart}
PHP=8.3
TEMPLATE='Yukimart'
HERE=$(cd "$(dirname "$0")" && pwd)
APP=/home/$SITE_USER/htdocs/$DOMAIN
RT=/home/$SITE_USER/realtime
ETC=/opt/yukimart

say() { printf '\n== %s\n' "$*"; }
[[ $EUID -eq 0 ]] || { echo 'Run this as root.'; exit 1; }
[[ $DOMAIN =~ ^[a-z0-9.-]+$ ]] || { echo 'The domain may hold only a-z, 0-9, dot and dash.'; exit 1; }
command -v clpctl >/dev/null || { echo 'CloudPanel (clpctl) is not on this server.'; exit 1; }
export DEBIAN_FRONTEND=noninteractive
tmp=$(mktemp -d)
chmod 755 "$tmp"
trap 'rm -rf "$tmp"' EXIT

say 'Packages'
apt-get update -q
apt-get install -y -q rsync curl openssl xz-utils ca-certificates
[[ -x /usr/bin/php$PHP ]] || { echo "PHP $PHP is not installed by CloudPanel here."; exit 1; }
missing=()
for pair in pdo_pgsql:pgsql gd:gd intl:intl mbstring:mbstring dom:xml curl:curl; do
    "php$PHP" -m | grep -qix "${pair%%:*}" || missing+=("php$PHP-${pair##*:}")
done
if ((${#missing[@]})); then
    apt-get install -y -q "${missing[@]}"
    systemctl reload "php$PHP-fpm"
fi

if ! ls /etc/postgresql/*/main/postgresql.conf >/dev/null 2>&1; then
    offered=$(apt-cache policy postgresql | awk '/Candidate:/ {print int($2)}')
    if ((${offered:-0} >= 16)); then
        apt-get install -y -q postgresql
    else
        apt-get install -y -q postgresql-common
        /usr/share/postgresql-common/pgdg/apt.postgresql.org.sh -y
        apt-get install -y -q postgresql-16
    fi
fi
systemctl enable --now postgresql >/dev/null 2>&1 || true
pg() { (cd / && runuser -u postgres -- "$@"); }
for _ in {1..20}; do pg psql -tAc 'select 1' >/dev/null 2>&1 && break; sleep 1; done
(($(pg psql -tAc 'show server_version_num') >= 160000)) || { echo 'PostgreSQL here is older than 16. Yukimart needs 16 or newer.'; exit 1; }
DB_PORT=$(pg psql -tAc 'show port')

say 'Node 22, only for Yukimart'
mkdir -p "$ETC"
if [[ ! -x $ETC/node/bin/node ]]; then
    case $(uname -m) in x86_64) arch=x64 ;; aarch64) arch=arm64 ;; *) echo 'Unknown processor.'; exit 1 ;; esac
    work=$(mktemp -d)
    curl -fsSL https://nodejs.org/dist/latest-v22.x/SHASUMS256.txt | grep "linux-$arch.tar.xz" > "$work/sum"
    file=$(awk '{print $2}' "$work/sum")
    curl -fsSL "https://nodejs.org/dist/latest-v22.x/$file" -o "$work/$file"
    (cd "$work" && sha256sum -c sum)
    mkdir -p "$ETC/node" && tar xJf "$work/$file" -C "$ETC/node" --strip-components=1
    rm -rf "$work"
fi

say "Site $DOMAIN"
if [[ -f $RT/.env ]]; then
    RT_PORT=$(sed -n 's/^PORT=//p' "$RT/.env")
else
    RT_PORT=6001
    while ss -ltnH | awk '{print $4}' | grep -q ":$RT_PORT$"; do RT_PORT=$((RT_PORT + 1)); done
fi
if [[ ! -d $APP ]]; then
    id "$SITE_USER" >/dev/null 2>&1 && { echo "The user $SITE_USER already exists. Run again with another one: SITE_USER=yukimart2 bash $0 $DOMAIN"; exit 1; }
    sed "s/REALTIME_PORT/$RT_PORT/" "$HERE/nginx.tpl" > "$tmp/yukimart.tpl"
    clpctl vhost-template:delete --name="$TEMPLATE" >/dev/null 2>&1 || true
    clpctl vhost-template:add --name="$TEMPLATE" --file="$tmp/yukimart.tpl"
    clpctl site:add:php --domainName="$DOMAIN" --phpVersion="$PHP" --vhostTemplate="$TEMPLATE" --siteUser="$SITE_USER" --siteUserPassword="$(openssl rand -hex 16)"
fi
[[ -d $APP ]] || { echo "CloudPanel did not make $APP."; exit 1; }
vhost=/etc/nginx/sites-enabled/$DOMAIN.conf
grep -qs "$APP/public;" "$vhost" || echo "CHECK: in CloudPanel, the site's Root Directory must be $DOMAIN/public"
grep -qs 'realtime/events' "$vhost" || echo "CHECK: the site does not use the template $TEMPLATE, so live updates come once a minute only."

say 'Database and settings'
if [[ ! -f $APP/.env ]]; then
    export DB_OWNER_PASSWORD DB_PASSWORD
    DB_OWNER_PASSWORD=$(openssl rand -hex 24) DB_PASSWORD=$(openssl rand -hex 24)
    install -m 644 "$HERE/../scripts/setup-db.sh" "$tmp/setup-db.sh"
    DATABASES=yukimart pg env bash "$tmp/setup-db.sh"
    secret=$(openssl rand -hex 32)
    install -d -o "$SITE_USER" -g "$SITE_USER" "$RT"
    install -m 600 -o "$SITE_USER" -g "$SITE_USER" /dev/null "$RT/.env"
    printf '%s\n' "PORT=$RT_PORT" 'HOST=127.0.0.1' "APP_URL=https://$DOMAIN" "REALTIME_SECRET=$secret" > "$RT/.env"
    install -m 600 -o "$SITE_USER" -g "$SITE_USER" /dev/null "$APP/.env.new"
    cat > "$APP/.env.new" <<ENV
APP_NAME=Yukimart
APP_ENV=production
APP_KEY=base64:$(openssl rand -base64 32)
APP_DEBUG=false
APP_URL=https://$DOMAIN

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=$DB_PORT
DB_DATABASE=yukimart
DB_USERNAME=yukimart_app
DB_PASSWORD=$DB_PASSWORD
DB_OWNER_USERNAME=yukimart_owner
DB_OWNER_PASSWORD=$DB_OWNER_PASSWORD

# Fill in by hand (see main/.env.example), then deploy again.
GOOGLE_MAPS_KEY=

REALTIME_URL=https://$DOMAIN/realtime
REALTIME_INTERNAL_URL=http://127.0.0.1:$RT_PORT
REALTIME_SECRET=$secret

# nginx passes the visitor's address on. Login limits count by it.
TRUSTED_PROXIES=127.0.0.1

SESSION_DRIVER=database
SESSION_LIFETIME=10080
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=public
LOG_CHANNEL=daily
LOG_LEVEL=warning
BCRYPT_ROUNDS=12
ENV
    mv "$APP/.env.new" "$APP/.env"
fi

say 'Realtime service'
install -m 644 -o "$SITE_USER" -g "$SITE_USER" "$HERE/../realtime/server.js" "$HERE/../realtime/package.json" "$RT/"
cat > /etc/systemd/system/yukimart-realtime.service <<UNIT
[Unit]
Description=Yukimart realtime service
After=network.target

[Service]
User=$SITE_USER
WorkingDirectory=$RT
ExecStart=$ETC/node/bin/node --env-file=.env server.js
Restart=always
RestartSec=2
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=strict

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable yukimart-realtime >/dev/null 2>&1
systemctl restart yukimart-realtime

say 'The key GitHub uses'
# The key can do one thing: hand a new version to receive.sh. It opens no shell.
install -m 755 "$HERE/receive.sh" "$ETC/receive.sh"
key=/root/yukimart-deploy-key
[[ -f $key ]] || ssh-keygen -q -t ed25519 -N '' -C yukimart-github -f "$key"
install -d -m 700 -o "$SITE_USER" -g "$SITE_USER" "/home/$SITE_USER/.ssh"
auth=/home/$SITE_USER/.ssh/authorized_keys
touch "$auth"
sed -i '/ yukimart-github$/d' "$auth"
echo "restrict,command=\"$ETC/receive.sh $APP\" $(cat "$key.pub")" >> "$auth"
chown "$SITE_USER:$SITE_USER" "$auth"
chmod 600 "$auth"

say 'Certificate (https)'
ip=$(ip -4 route get 1.1.1.1 | sed -n 's/.* src \([0-9.]*\).*/\1/p')
[[ $ip =~ ^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.) ]] && ip=$(curl -fsS https://checkip.amazonaws.com)
if getent ahostsv4 "$DOMAIN" | awk '{print $1}' | grep -qx "$ip"; then
    if echo | openssl s_client -connect 127.0.0.1:443 -servername "$DOMAIN" 2>/dev/null | openssl x509 -noout -issuer 2>/dev/null | grep -q "Let's Encrypt"; then
        echo 'Already there.'
    else
        clpctl lets-encrypt:install:certificate --domainName="$DOMAIN"
    fi
else
    echo "CHECK: $DOMAIN does not point to $ip yet. Add a DNS A record, wait a few minutes, and run this script again."
    echo '       With Cloudflare, set the record to "DNS only" (grey cloud).'
fi

port=$(sshd -T 2>/dev/null | awk '$1 == "port" {print $2; exit}')
host=$ip
[[ ${port:-22} == 22 ]] || host="[$ip]:$port"
cat <<DONE

=============================================================
The server is ready. In GitHub: Settings > Secrets and variables > Actions > New repository secret.
Make these two. Do not send them to anybody or paste them in a chat.

Name:  DEPLOY_SERVER
Value (one line):
$host $(cut -d' ' -f1,2 /etc/ssh/ssh_host_ed25519_key.pub)

Name:  DEPLOY_KEY
Value (every line, from BEGIN to END):
$(cat "$key")
=============================================================
DONE
