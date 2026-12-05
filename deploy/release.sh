#!/usr/bin/env bash
# Runs on the cPanel server, called by .github/workflows/deploy-site.yml, once for every site.
# Touches only: the app folder (~/<name>), its subdomain, the MySQL database and user <prefix><name>,
# this app's own cron line, and the PHP version of its subdomain. Nothing else.
#
#   APP_DIR      the app folder, e.g. ~/kanozay (its name is also the database name)
#   DOMAIN       e.g. kanozay.fida.af
#   CLIENT       empty for the demo; a client's name (kanozay) loads that client's data from
#                <APP_DIR>/database/seeders/Clients/data/<client>.php, which is copied there by hand once
#   ADMIN_NAME, ADMIN_EMAIL   the client site's administrator (made on the first deploy, random password)
#   FRESH=1      drop every table and build the database again (only while a client is still testing)
#   DEMO=1       the public demo: DEMO_MODE=true in .env (login filled in, locked, reset every night);
#                the demo data is loaded the first time. Never for a client's site.
set -euo pipefail

APP_DIR="${APP_DIR:-$HOME/karkhana}"
DOMAIN="${DOMAIN:-karkhana.fida.af}"
CLIENT="${CLIENT:-}"
FRESH="${FRESH:-0}"
DEMO="${DEMO:-0}"
SITE_NAME="$(basename "$APP_DIR" | tr -c 'a-zA-Z0-9_\n' '_')"
RELEASE="${APP_DIR}/.deploy/release.tgz"
SUB="${DOMAIN%%.*}"; ROOT="${DOMAIN#*.}"
HAS_UAPI=0; command -v uapi >/dev/null 2>&1 && HAS_UAPI=1

# ---- PHP 8.3 or newer -------------------------------------------------------------------------------
PHP_BIN=""
# the newest version that has the modules the app needs (a bare new PHP may lack them)
for v in 85 84 83; do
    if [ -x "/opt/cpanel/ea-php$v/root/usr/bin/php" ] && /opt/cpanel/ea-php$v/root/usr/bin/php -r 'foreach (["bcmath","mbstring","intl","pdo_mysql","iconv","fileinfo"] as $e) if (!extension_loaded($e)) exit(1);'; then PHP_BIN="/opt/cpanel/ea-php$v/root/usr/bin/php"; PHP_VHOST="ea-php$v"; break; fi
done
if [ -z "$PHP_BIN" ] && command -v php >/dev/null && php -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);'; then PHP_BIN="$(command -v php)"; PHP_VHOST=""; fi
[ -n "$PHP_BIN" ] || { echo "::error::PHP 8.3 or newer is not installed on this server."; exit 1; }
echo "PHP: $PHP_BIN ($("$PHP_BIN" -r 'echo PHP_VERSION;'))"
for ext in bcmath mbstring intl pdo_mysql fileinfo openssl; do
    "$PHP_BIN" -r "exit(extension_loaded('$ext') ? 0 : 1);" || echo "::warning::PHP extension $ext is missing for $PHP_BIN (cPanel → Select PHP Version / EasyApache)."
done

uapi_json() { uapi --output=json "$@"; }
uapi_ok() { "$PHP_BIN" -r '$d=json_decode(stream_get_contents(STDIN),true); $r=$d["result"]??[]; if(!($r["status"]??0)){fwrite(STDERR, implode(" ", (array)($r["errors"]??["unknown error"]))."\n"); exit(1);}'; }

# ---- code -------------------------------------------------------------------------------------------
cd "$APP_DIR"
[ -f artisan ] && [ -f .env ] && "$PHP_BIN" artisan down --retry=30 >/dev/null 2>&1 || true
trap '[ -f "$APP_DIR/.env" ] && "$PHP_BIN" "$APP_DIR/artisan" up >/dev/null 2>&1 || true' EXIT

NEW="${APP_DIR}/.deploy/new"
rm -rf "$NEW"; mkdir -p "$NEW"; tar -xzf "$RELEASE" -C "$NEW"
if command -v rsync >/dev/null; then
    rsync -a --delete --exclude='/.env' --exclude='/.deploy/' --exclude='/storage/' --exclude='/public/storage' \
        --exclude='/database/seeders/Clients/data/' "$NEW"/ "$APP_DIR"/
else
    cp -a "$NEW"/. "$APP_DIR"/
fi
rm -rf "$NEW" "$RELEASE"
rm -f bootstrap/cache/*.php   # cached package lists of the old release (rebuilt by artisan optimize below)
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chmod -R u+rwX,go-w storage bootstrap/cache

# ---- database and .env (first deploy only) ----------------------------------------------------------
FIRST=0
if [ ! -f .env ]; then
    FIRST=1
    [ "$HAS_UAPI" = 1 ] || { echo "::error::No .env and no cPanel uapi to create the database. Create ${APP_DIR}/.env by hand."; exit 1; }
    PREFIX="$(uapi_json Mysql get_restrictions | "$PHP_BIN" -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["result"]["data"]["prefix"]??"";')"
    DB="${PREFIX}${SITE_NAME}"
    DBPASS="$("$PHP_BIN" -r 'echo "Kk9-".bin2hex(random_bytes(14));')"
    uapi_json Mysql create_database name="$DB" | uapi_ok
    uapi_json Mysql create_user name="$DB" password="$DBPASS" | uapi_ok
    uapi_json Mysql set_privileges_on_database user="$DB" database="$DB" privileges="ALL PRIVILEGES" | uapi_ok
    echo "Created the MySQL database and user ${DB}."
    cp .env.example .env
    chmod 600 .env
    DB="$DB" DBPASS="$DBPASS" URL="https://${DOMAIN}" "$PHP_BIN" -r '
        $e = file_get_contents(".env");
        $set = ["APP_ENV"=>"production","APP_DEBUG"=>"false","APP_URL"=>getenv("URL"),"LOG_LEVEL"=>"warning",
                "DB_HOST"=>"localhost","DB_DATABASE"=>getenv("DB"),"DB_USERNAME"=>getenv("DB"),"DB_PASSWORD"=>getenv("DBPASS"),
                "SESSION_SECURE_COOKIE"=>"true"];
        foreach ($set as $k => $v) {
            $line = $k."=".$v;
            $e = preg_match("/^".$k."=.*$/m", $e) ? preg_replace("/^".$k."=.*$/m", str_replace("$", "\\$", $line), $e) : rtrim($e)."\n".$line."\n";
        }
        file_put_contents(".env", $e);'
    "$PHP_BIN" artisan key:generate --force
fi

"$PHP_BIN" artisan config:clear >/dev/null
if [ "$FRESH" = 1 ]; then
    echo "FRESH=1: dropping every table of ${DOMAIN} and building the database again."
    "$PHP_BIN" artisan migrate:fresh --force
    rm -f storage/app/.seeded
else
    "$PHP_BIN" artisan migrate --force
fi

# the starting records every company needs, except the default administrator (each seeder leaves existing rows alone)
general_seeders() {
    for cls in $(grep -oE '[A-Za-z]+Seeder::class' database/seeders/DatabaseSeeder.php | sed 's/::class//' | grep -vx UserSeeder); do
        "$PHP_BIN" artisan db:seed --class="Database\\Seeders\\$cls" --force >/dev/null
    done
}

# a site that was set up before these deploy scripts (it already has users) is treated as seeded:
# no second administrator, no demo login; its own data stays as it is
if [ ! -f storage/app/.seeded ] && [ "$FRESH" != 1 ] \
    && [ "$("$PHP_BIN" artisan tinker --execute='echo \App\Models\User::count();' 2>/dev/null | tail -1)" -gt 0 ] 2>/dev/null; then
    echo "${DOMAIN} already has users: set up before, so no administrator is added."
    touch storage/app/.seeded
fi

if [ ! -f storage/app/.seeded ]; then
    if [ -z "$CLIENT" ]; then
        # the demo: the seeded default login, which is written in the (public) repository
        "$PHP_BIN" artisan db:seed --force
        echo "Demo administrator: the seeded default login (admin@gmail.com)."
    else
        # a client: never the public default login; its own administrator with a random password
        general_seeders
        A_EMAIL="${ADMIN_EMAIL:-admin@${DOMAIN}}"
        A_PASS="$("$PHP_BIN" -r 'echo bin2hex(random_bytes(9));')"
        OUT="$(ADMIN_PASSWORD="$A_PASS" "$PHP_BIN" artisan app:create-admin --name="${ADMIN_NAME:-Administrator}" --email="$A_EMAIL" --if-missing)"
        echo "$OUT"
        if printf '%s' "$OUT" | grep -q 'created'; then
            ( umask 077; printf 'https://%s\nEmail: %s\nPassword: %s\nChange this password after signing in, then delete this file.\n' \
                "$DOMAIN" "$A_EMAIL" "$A_PASS" > storage/app/admin-login.txt )
            echo "Administrator ${A_EMAIL}: the password is in ${APP_DIR}/storage/app/admin-login.txt (only the cPanel user can read it)."
        fi
    fi
    touch storage/app/.seeded
else
    general_seeders
    echo "Starting records checked."
fi

# the client's own data: loaded once, as soon as its data file is on the server (the seeder refuses to run twice)
if [ -n "$CLIENT" ]; then
    DATA_DIR="database/seeders/Clients/data"
    mkdir -p "$DATA_DIR"
    CLS="$(CLIENT="$CLIENT" "$PHP_BIN" -r 'echo ucfirst(strtolower(getenv("CLIENT")));')Seeder"
    if [ -f "$DATA_DIR/${CLIENT}.php" ]; then
        "$PHP_BIN" artisan db:seed --class="Database\\Seeders\\Clients\\${CLS}" --force
    else
        echo "::warning::The data of ${CLIENT} is not loaded yet: copy ${CLIENT}.php (and its logo) into ${APP_DIR}/${DATA_DIR}/ and deploy again."
    fi
    # the client's bill logo, QR code and contact details (resources/clients/<client>/); nothing happens when unchanged
    "$PHP_BIN" artisan app:client-branding "$CLIENT"
fi

# ---- the public demo ---------------------------------------------------------------------------------
if [ "$DEMO" = 1 ]; then
    [ -z "$CLIENT" ] || { echo "::error::DEMO=1 is only for the demo site, never for a client (${CLIENT})."; exit 1; }
    if grep -q '^DEMO_MODE=' .env; then sed -i 's/^DEMO_MODE=.*/DEMO_MODE=true/' .env; else printf '\nDEMO_MODE=true\n' >> .env; fi
    "$PHP_BIN" artisan config:clear >/dev/null
    if [ ! -f storage/app/.demo-reset ] || [ "$FRESH" = 1 ]; then
        "$PHP_BIN" artisan demo:reset
    fi
    echo "Demo mode on: the login is filled in and locked; the data is reset every night at 00:00 Kabul time."
fi

[ -e public/storage ] || "$PHP_BIN" artisan storage:link >/dev/null 2>&1 || true
"$PHP_BIN" artisan optimize

# ---- cron line for this app only ---------------------------------------------------------------------
CRON="* * * * * cd ${APP_DIR} && ${PHP_BIN} artisan schedule:run >> /dev/null 2>&1"
if ! crontab -l 2>/dev/null | grep -qF "cd ${APP_DIR} && "; then
    (crontab -l 2>/dev/null; echo "$CRON") | crontab - && echo "Added the cron line for ${APP_DIR}."
fi

# ---- subdomain -----------------------------------------------------------------------------------------
if [ "$HAS_UAPI" = 1 ]; then
    DOCROOT="$(uapi_json DomainInfo single_domain_data domain="$DOMAIN" 2>/dev/null | "$PHP_BIN" -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["result"]["data"]["documentroot"]??"";' || true)"
    if [ -z "$DOCROOT" ]; then
        if uapi_json SubDomain addsubdomain domain="$SUB" rootdomain="$ROOT" dir="${APP_DIR#$HOME/}/public" | uapi_ok; then
            echo "Created the subdomain ${DOMAIN} → ${APP_DIR}/public."
        elif uapi_json SubDomain addsubdomain domain="$SUB" rootdomain="$ROOT" dir="public_html/${DOMAIN}" | uapi_ok; then
            # the server only allows document roots inside public_html: point that new, empty folder at the app
            NEWROOT="$HOME/public_html/${DOMAIN}"
            if [ -d "$NEWROOT" ] && [ -z "$(ls -A "$NEWROOT" | grep -v '^cgi-bin$' || true)" ]; then rm -rf "$NEWROOT"; ln -s "${APP_DIR}/public" "$NEWROOT"; fi
            echo "Created the subdomain ${DOMAIN} → public_html/${DOMAIN} → ${APP_DIR}/public."
        else
            echo "::error::Could not create ${DOMAIN}. Is ${ROOT} on this cPanel account?"; exit 1
        fi
    else
        case "$(readlink -f "$DOCROOT")" in
            "$(readlink -f "${APP_DIR}/public")") echo "${DOMAIN} serves ${APP_DIR}/public." ;;
            *) echo "::warning::${DOMAIN} already exists with document root ${DOCROOT}; left unchanged. Point it at ${APP_DIR}/public in cPanel → Domains." ;;
        esac
    fi
    if [ -n "${PHP_VHOST:-}" ]; then
        uapi_json LangPHP php_set_vhost_versions vhost="$DOMAIN" version="$PHP_VHOST" | uapi_ok \
            && echo "Website PHP for ${DOMAIN}: ${PHP_VHOST}." \
            || echo "::warning::Could not set the website PHP; choose 8.3+ for ${DOMAIN} in cPanel → MultiPHP Manager."
    fi
    uapi_json SSL start_autossl_check >/dev/null 2>&1 || true
fi

"$PHP_BIN" artisan up
echo "Deployed $(date -u +%FT%TZ) into ${APP_DIR}."
