#!/usr/bin/env bash
# Runs on the cPanel server, called by .github/workflows/deploy.yml.
# Touches only: the app folder (~/karkhana), the subdomain karkhana.fida.af, the MySQL database and user
# <prefix>karkhana, this app's own cron line, and the PHP version of karkhana.fida.af. Nothing else.
set -euo pipefail

APP_DIR="${APP_DIR:-$HOME/karkhana}"
DOMAIN="${DOMAIN:-karkhana.fida.af}"
RELEASE="${APP_DIR}/.deploy/release.tgz"
SUB="${DOMAIN%%.*}"; ROOT="${DOMAIN#*.}"
ADMIN_NAME="${ADMIN_NAME:-MASTAAN}"; ADMIN_EMAIL="${ADMIN_EMAIL:-coderxboy@gmail.com}"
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
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chmod -R u+rwX,go-w storage bootstrap/cache

# ---- database and .env (first deploy only) ----------------------------------------------------------
FIRST=0
if [ ! -f .env ]; then
    FIRST=1
    [ "$HAS_UAPI" = 1 ] || { echo "::error::No .env and no cPanel uapi to create the database. Create ${APP_DIR}/.env by hand."; exit 1; }
    PREFIX="$(uapi_json Mysql get_restrictions | "$PHP_BIN" -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["result"]["data"]["prefix"]??"";')"
    DB="${PREFIX}karkhana"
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
"$PHP_BIN" artisan migrate --force

if [ "$FIRST" = 1 ] || [ ! -f storage/app/.seeded ]; then
    "$PHP_BIN" artisan db:seed --force
    # the seeded administrator has a password written in the repository: give it the owner's name and a new password
    PASS="$("$PHP_BIN" -r 'echo bin2hex(random_bytes(8));')"
    ADMIN_NAME="$ADMIN_NAME" ADMIN_EMAIL="$ADMIN_EMAIL" PASS="$PASS" "$PHP_BIN" artisan tinker --execute='
        $u = App\Models\User::where("email", Database\Seeders\UserSeeder::EMAIL)->first();
        if ($u && ! App\Models\User::where("email", getenv("ADMIN_EMAIL"))->exists()) {
            $u->forceFill(["name" => getenv("ADMIN_NAME"), "email" => getenv("ADMIN_EMAIL"), "password" => getenv("PASS")])->save();
            echo "admin-updated";
        }' | grep -q admin-updated && {
        umask 077
        printf 'https://%s\nEmail: %s\nPassword: %s\nChange this password after signing in, then delete this file.\n' "$DOMAIN" "$ADMIN_EMAIL" "$PASS" > storage/app/admin-login.txt
        echo "Administrator ${ADMIN_EMAIL} ready; the password is in ${APP_DIR}/storage/app/admin-login.txt (only the cPanel user can read it)."
    }
    touch storage/app/.seeded
else
    # later deploys: the starting records again (each seeder leaves existing rows alone), except the administrator
    for cls in $(grep -oE '[A-Za-z]+Seeder::class' database/seeders/DatabaseSeeder.php | sed 's/::class//' | grep -vx UserSeeder); do
        "$PHP_BIN" artisan db:seed --class="Database\\Seeders\\$cls" --force >/dev/null
    done
    echo "Starting records checked."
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
