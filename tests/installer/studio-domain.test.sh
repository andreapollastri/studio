#!/usr/bin/env bash
#
# The pure helpers of installer/studio-domain: which hosts and which lines of an app's .env
# move to the new domain, and which stay. Then the parts that write: where the dashboard
# answers (Studio's .env, /etc/studio/studio.env, the Caddyfile), what the DNS check asks, the
# certificates as the System page reads them. Each of those functions is taken out of the script
# as it is and run on a temporary directory, with stand-ins for Caddy, the DNS and Studio's
# answer (the moves themselves restart services: a real server).
#
#   bash tests/installer/studio-domain.test.sh
#
# The functions under test arrive through eval: the variables they read look unused to shellcheck.
# shellcheck disable=SC2034
set -euo pipefail
HERE=$(cd "$(dirname "$0")" && pwd)
T=$(mktemp -d "${TMPDIR:-/tmp}/studio-domain-test.XXXXXX")
trap 'rm -rf "$T"' EXIT
# shellcheck disable=SC1091
. "$HERE/../../installer/lib/system.sh"
# shellcheck disable=SC1091
STUDIO_DOMAIN_LIB=1 . "$HERE/../../installer/studio-domain"

fail() { printf '\033[31mFAIL\033[0m %s\n' "$*"; exit 1; }
ok() { printf '\033[32mok\033[0m   %s\n' "$*"; }

[ "$(rehost https://shop.dev.example.test dev.example.test agency.test)" = https://shop.agency.test ] || fail "rehost a URL"
[ "$(rehost https://a-b.dev.example.test:443/x dev.example.test agency.test)" = https://a-b.agency.test:443/x ] || fail "rehost with a port and a path"
[ "$(rehost 'a.dev.example.test,b.dev.example.test' dev.example.test agency.test)" = 'a.agency.test,b.agency.test' ] || fail "rehost a list"
[ "$(rehost shop.mydev.example.test dev.example.test agency.test)" = shop.mydev.example.test ] || fail "a longer name is not under the domain"
[ "$(rehost shop.dev.example.test.org dev.example.test agency.test)" = shop.dev.example.test.org ] || fail "a name that goes on is not under the domain"
[ "$(rehost shop.devXexample.test dev.example.test agency.test)" = shop.devXexample.test ] || fail "the dots of the domain are literal"
ok "rehost moves <name>.OLD and nothing else"

cat > "$T/ws-andrea--shop.caddy" <<'CADDY'
@ws_andrea_shop host andrea-shop.dev.example.test
handle @ws_andrea_shop {
    root * /srv/studio/workspaces/andrea/shop/public
    php_fastcgi unix//run/php/studio-ws-andrea--shop.sock {
        env APP_ENV local
    }
    file_server
}
CADDY
app=$(rehost_site "$T/ws-andrea--shop.caddy" dev.example.test agency.test)
[ "$app" = /srv/studio/workspaces/andrea/shop ] || fail "rehost_site prints the app directory, got $app"
[ "$(head -n1 "$T/ws-andrea--shop.caddy")" = '@ws_andrea_shop host andrea-shop.agency.test' ] || fail "rehost_site: $(head -n1 "$T/ws-andrea--shop.caddy")"
grep -q '        env APP_ENV local' "$T/ws-andrea--shop.caddy" || fail "rehost_site leaves the other lines as they are"
ok "rehost_site moves the host of a site file and says where its app is"

printf '@prj_shop host staging.client.test shop.dev.example.test\nhandle @prj_shop {\n    root * /srv/studio/projects/shop/app/public\n}\n' > "$T/prj-shop.caddy"
rehost_site "$T/prj-shop.caddy" dev.example.test agency.test >/dev/null
[ "$(head -n1 "$T/prj-shop.caddy")" = '@prj_shop host staging.client.test shop.agency.test' ] || fail "rehost_site with an address of its own: $(head -n1 "$T/prj-shop.caddy")"
ok "a site on a client's domain keeps that address; only its alias on Studio's domain moves"

printf 'APP_NAME=Shop\nAPP_URL=https://shop.dev.example.test\nMAIL_FROM_ADDRESS=hello@dev.example.test\nREVERB_HOST=shop.dev.example.test\nSESSION_DOMAIN=\nVITE_REVERB_HOST="${REVERB_HOST}"\n' > "$T/.env"
rehost_env "$T/.env" dev.example.test agency.test
[ "$(env_get "$T/.env" APP_URL)" = https://shop.agency.test ] || fail "rehost_env APP_URL"
[ "$(env_get "$T/.env" REVERB_HOST)" = shop.agency.test ] || fail "rehost_env REVERB_HOST"
[ "$(env_get "$T/.env" MAIL_FROM_ADDRESS)" = hello@dev.example.test ] || fail "rehost_env must leave the app's own mail alone"
[ "$(env_get "$T/.env" SESSION_DOMAIN)" = "" ] || fail "rehost_env leaves an empty key empty"
grep -qx 'VITE_REVERB_HOST="${REVERB_HOST}"' "$T/.env" || fail "rehost_env leaves the other lines as they are"
ok "rehost_env moves the app's own hosts, not the rest of its .env"

# ------------------------------------------------------------- the dashboard's address

[ "$(moved_host studio.dev.example.test dev.example.test agency.test)" = studio.agency.test ] || fail "studio.<domain> follows the domain"
[ "$(moved_host panel.dev.example.test dev.example.test agency.test)" = panel.agency.test ] || fail "an address under the domain follows it"
[ "$(moved_host dev.example.test dev.example.test agency.test)" = agency.test ] || fail "the domain itself, as the dashboard's address, follows"
[ "$(moved_host panel.other.test dev.example.test agency.test)" = panel.other.test ] || fail "an address on another domain stays"
ok "the dashboard follows the domain it is under, and stays at an address elsewhere"

STUDIO_ETC=$T/etc; ETC=$STUDIO_ETC; mkdir -p "$ETC/templates"
cp "$HERE/../../installer/templates/Caddyfile.tpl" "$ETC/templates/"
printf 'DOMAIN=dev.example.test\nACME_EMAIL=ops@example.test\n' > "$ETC/studio.env"
[ "$(dashboard_host)" = studio.dev.example.test ] || fail "without a setting the dashboard is at studio.<domain>, got $(dashboard_host)"
env_set "$ETC/studio.env" DASHBOARD_HOST panel.agency.test
[ "$(dashboard_host)" = panel.agency.test ] || fail "DASHBOARD_HOST is where the dashboard is, got $(dashboard_host)"
env_set "$ETC/studio.env" DASHBOARD_HOST ""
[ "$(dashboard_host)" = studio.dev.example.test ] || fail "an empty DASHBOARD_HOST is studio.<domain>, got $(dashboard_host)"
ok "dashboard_host: studio.<domain>, or the address it was given"

# extract NAME — the definition of one function of the script, as written there
SCRIPT="$HERE/../../installer/studio-domain"
extract() {
    awk -v n="$1" '!on && index($0, n "() {") == 1 { print; if ($0 ~ /}$/) exit; on = 1; next } on { print; if ($0 == "}") exit }' "$SCRIPT"
}
for fn in issuer_of dns_ok host_ok set_dashboard certificate_rows certificate_table cmd_certificates; do
    def=$(extract "$fn"); [ -n "$def" ] || fail "no function $fn in studio-domain"
    eval "$def"
done

# Caddy stands in: it validates what CADDY_RC says; nothing of /etc/caddy is touched
caddy() { return "${CADDY_RC:-0}"; }
caddy_readable() { :; }
SHARED_ENV=$T/shared.env; CADDYFILE=$T/Caddyfile; CURRENT=/opt/studio/current; ACME_EMAIL=ops@example.test; DOMAIN=dev.example.test
printf 'DOMAIN=dev.example.test\nACME_EMAIL=ops@example.test\n' > "$ETC/studio.env"
printf 'APP_URL=https://studio.dev.example.test\nSTUDIO_DOMAIN=dev.example.test\nREVERB_HOST=studio.dev.example.test\nVITE_REVERB_HOST="${REVERB_HOST}"\n' > "$SHARED_ENV"

set_dashboard studio.dev.example.test
grep -q 'DASHBOARD_HOST' "$SHARED_ENV" "$ETC/studio.env" && fail "the default address wrote a setting: $(grep -h DASHBOARD_HOST "$SHARED_ENV" "$ETC/studio.env")"
grep -qx '    @studio host studio.dev.example.test' "$CADDYFILE" || fail "the Caddyfile of the default address: $(grep -n '@studio' "$CADDYFILE")"
if grep -q '__[A-Z_]*__' "$CADDYFILE"; then fail "a placeholder is left in the Caddyfile: $(grep -n '__[A-Z_]*__' "$CADDYFILE")"; fi
ok "studio.<domain> is no setting at all, and the Caddyfile names it"

set_dashboard panel.agency.test
[ "$(env_get "$SHARED_ENV" APP_URL)" = https://panel.agency.test ] || fail "APP_URL: $(env_get "$SHARED_ENV" APP_URL)"
[ "$(env_get "$SHARED_ENV" REVERB_HOST)" = panel.agency.test ] || fail "REVERB_HOST: $(env_get "$SHARED_ENV" REVERB_HOST)"
[ "$(env_get "$SHARED_ENV" STUDIO_DASHBOARD_HOST)" = panel.agency.test ] || fail "STUDIO_DASHBOARD_HOST: $(cat "$SHARED_ENV")"
[ "$(env_get "$SHARED_ENV" STUDIO_DOMAIN)" = dev.example.test ] || fail "the domain must stay: $(cat "$SHARED_ENV")"
grep -qx 'VITE_REVERB_HOST="${REVERB_HOST}"' "$SHARED_ENV" || fail "the other lines of the .env stay as they are"
[ "$(dashboard_host)" = panel.agency.test ] || fail "/etc/studio/studio.env: $(cat "$ETC/studio.env")"
grep -qx '    @studio host panel.agency.test' "$CADDYFILE" || fail "the dashboard's block: $(grep -n '@studio' "$CADDYFILE")"
grep -qx '    @not_studio not host panel.agency.test' "$CADDYFILE" || fail "the sites' matcher: $(grep -n '@not_studio' "$CADDYFILE")"
[ "$(grep -c "frame-ancestors 'self' https://panel.agency.test" "$CADDYFILE")" = 2 ] || fail "the sites may be framed by the dashboard where it is now"
if grep -q 'studio\.dev\.example\.test' "$CADDYFILE"; then fail "the old address is still in the Caddyfile: $(grep -n 'studio\.dev' "$CADDYFILE")"; fi
[ ! -e "$CADDYFILE.new" ] || fail "Caddyfile.new was left behind"
ok "an address of its own goes into Studio's .env, /etc/studio/studio.env and the Caddyfile"

set_dashboard studio.dev.example.test
[ "$(env_get "$SHARED_ENV" APP_URL)" = https://studio.dev.example.test ] || fail "back: APP_URL $(env_get "$SHARED_ENV" APP_URL)"
[ "$(env_get "$SHARED_ENV" STUDIO_DASHBOARD_HOST)" = "" ] && [ "$(grep -c '^STUDIO_DASHBOARD_HOST=' "$SHARED_ENV")" = 1 ] || fail "back: the setting is emptied, not doubled: $(cat "$SHARED_ENV")"
[ "$(dashboard_host)" = studio.dev.example.test ] || fail "back: $(cat "$ETC/studio.env")"
grep -qx '    @studio host studio.dev.example.test' "$CADDYFILE" || fail "back: the Caddyfile"
ok "back to studio.<domain>: the setting is emptied and the default is in force"

before=$(cat "$CADDYFILE" "$SHARED_ENV" "$ETC/studio.env")
if ( CADDY_RC=1; set_dashboard panel.agency.test ) >/dev/null 2>&1; then fail "a Caddyfile that does not validate was accepted"; fi
[ "$(cat "$CADDYFILE" "$SHARED_ENV" "$ETC/studio.env")" = "$before" ] && [ ! -e "$CADDYFILE.new" ] || fail "a Caddyfile that does not validate changed something"
printf '%s\n' 'https:// {' '    @studio host __DASHBOARD_HOST__' '    @other host __SOMETHING_NEW__' '}' > "$ETC/templates/Caddyfile.tpl"
if ( set_dashboard panel.agency.test ) >/dev/null 2>&1; then fail "a template with a placeholder nobody fills was accepted"; fi
[ "$(cat "$CADDYFILE" "$SHARED_ENV" "$ETC/studio.env")" = "$before" ] && [ ! -e "$CADDYFILE.new" ] || fail "a Caddyfile with a placeholder left in it changed something"
cp "$HERE/../../installer/templates/Caddyfile.tpl" "$ETC/templates/"
ok "a Caddyfile that does not validate, or with a placeholder left in it, changes nothing: not the one in use, not the .env"

# ------------------------------------------------------------------------- the DNS

resolve() {
    case "$1" in
        probe-*.agency.test | studio.agency.test | panel.agency.test) echo 203.0.113.10 ;;
        panel.other.test) echo 198.51.100.7 ;;
    esac
}
dns_ok agency.test 203.0.113.10 >/dev/null || fail "the wildcard and studio.<domain> point here"
dns_ok agency.test 203.0.113.10 panel.agency.test >/dev/null || fail "the wildcard and a dashboard under it point here"
if out=$(dns_ok agency.test 203.0.113.10 panel.other.test 2>&1); then fail "a dashboard that points elsewhere passed"; fi
grep -q 'panel.other.test → 198.51.100.7' <<<"$out" && grep -q 'panel.other.test    A    203.0.113.10' <<<"$out" || fail "the record of a dashboard outside the domain is not named: $out"
if out=$(dns_ok nowhere.test 203.0.113.10 2>&1); then fail "a domain that does not resolve passed"; fi
grep -q '\*.nowhere.test    A    203.0.113.10' <<<"$out" || fail "the wildcard record is not named: $out"
host_ok panel.other.test 198.51.100.7 >/dev/null || fail "host_ok on a host that points here"
if out=$(host_ok panel.other.test 203.0.113.10 2>&1); then fail "host_ok on a host that points elsewhere"; fi
grep -q 'panel.other.test    A    203.0.113.10' <<<"$out" || fail "host_ok does not name the record: $out"
ok "the DNS check asks for the wildcard and for the dashboard's host, wherever it is"

# ---------------------------------------------------------------- the certificates

CADDY_CERTIFICATES=$T/caddy
cert() { # cert HOST DAYS — a certificate Caddy would keep for HOST, DAYS from its end
    mkdir -p "$CADDY_CERTIFICATES/acme-test/$1"
    openssl req -x509 -newkey rsa:2048 -nodes -keyout "$T/key.pem" -out "$CADDY_CERTIFICATES/acme-test/$1/$1.crt" -days "$2" \
        -subj "/O=Test Encrypt/CN=$1" >/dev/null 2>&1 || fail "openssl could not make a certificate"
}
DASH=studio.dev.example.test
[ "$(cmd_certificates --json | jq -c '[.ok, .domain, .dashboard, .certificates]')" = '[true,"dev.example.test","studio.dev.example.test",[]]' ] \
    || fail "no certificate yet: $(cmd_certificates --json)"
cert studio.dev.example.test 90; cert shop.dev.example.test 60; cert gone.dev.example.test 30
host_wanted() { [ "$1" != gone.dev.example.test ]; }
json=$(cmd_certificates --json)
[ "$(jq -r '.certificates | map(.host) | join(" ")' <<<"$json")" = "gone.dev.example.test shop.dev.example.test studio.dev.example.test" ] || fail "the hosts: $json"
[ "$(jq -c '.certificates | map(.served)' <<<"$json")" = '[false,true,true]' ] || fail "served or not: $json"
[ "$(jq -c '.certificates | map(.state)' <<<"$json")" = '["ok","ok","ok"]' ] || fail "the states: $json"
[ "$(jq -c '.certificates | map(.days)' <<<"$json")" = '[30,60,90]' ] || fail "the days left: $json"
[ "$(jq -r '.certificates[0].issuer' <<<"$json")" = "Test Encrypt" ] || fail "the issuer: $json"
jq -e '.certificates | all(.expires_at | test("^20[0-9]{2}-[0-9]{2}-[0-9]{2}T[0-9:]{8}Z$"))' <<<"$json" >/dev/null || fail "expires_at is a date: $json"
table=$(cmd_certificates)
grep -q 'gone.dev.example.test .* not served (prune)' <<<"$table" && grep -q 'shop.dev.example.test .* 60 days .* served' <<<"$table" || fail "the table: $table"
ok "certificates --json is what the System page reads: host, days, state, issuer, served or not"

# ------------------------------------------------- the moves, end to end in a sandbox
# The script itself, as root runs it, on a server made of a temporary directory: its
# /etc/studio, its release, its Caddyfile, a project's site. On the PATH, stand-ins for what
# needs a real server (id, sudo with artisan behind it, systemctl, caddy, curl, dig, logger, and
# openssl where it asks Caddy for a host's certificate): each writes what it was asked. What is
# checked is what the script leaves in the files, what it asked and in which order, and that a
# step that fails, or a dashboard left without a certificate, puts everything back.

S=$T/server; BIN=$S/bin; CALLS=$S/calls
mkdir -p "$BIN" "$S/etc/templates" "$S/opt/shared" "$S/opt/current" "$S/caddy/sites" "$S/site/bootstrap/cache"
ln -s "$HERE/../../installer" "$S/opt/current/installer"
: > "$S/opt/current/artisan"
cp "$HERE/../../installer/templates/Caddyfile.tpl" "$S/etc/templates/"
printf 'DOMAIN=dev.example.test\nACME_EMAIL=ops@example.test\nSTUDIO_HOME=%s\n' "$S/opt" > "$S/etc/studio.env"
printf 'APP_URL=https://studio.dev.example.test\nSTUDIO_DOMAIN=dev.example.test\nREVERB_HOST=studio.dev.example.test\nMAIL_FROM_ADDRESS=studio@dev.example.test\n' > "$S/opt/shared/.env"
render_tpl "$S/etc/templates/Caddyfile.tpl" "$S/caddy/Caddyfile" DOMAIN=dev.example.test DASHBOARD_HOST=studio.dev.example.test ACME_EMAIL=ops@example.test STUDIO_DIR="$S/opt/current"
printf '@prj_shop host shop.dev.example.test\nhandle @prj_shop {\n    root * %s/public\n}\n' "$S/site" > "$S/caddy/sites/prj-shop.caddy"
printf 'APP_URL=https://shop.dev.example.test\n' > "$S/site/.env"
# a Symfony site: .env is the repository's, the machine's settings are in .env.local and .env.<environment>.local
mkdir -p "$S/sf/bin"; : > "$S/sf/bin/console"
printf '@prj_sf host sf.dev.example.test\nhandle @prj_sf {\n    root * %s/public\n}\n' "$S/sf" > "$S/caddy/sites/prj-sf.caddy"
printf 'DEFAULT_URI=https://sf.dev.example.test\n' | tee "$S/sf/.env" "$S/sf/.env.staging.local" > "$S/sf/.env.local"

stand_in() { cat > "$BIN/$1"; chmod +x "$BIN/$1"; }
stand_in id <<'SH'
#!/usr/bin/env bash
echo 0
SH
# sudo -u studio env -i … phpX.Y <release>/artisan ARGS…: what artisan was asked, and its answer
stand_in sudo <<'SH'
#!/usr/bin/env bash
while [ $# -gt 0 ] && [[ "$1" != */artisan ]]; do shift; done
shift || true
echo "artisan $*" >> "$CALLS"
case "$1" in
    studio:move-dashboard)
        case " $* " in
            *" --check "*) [ "$2" != taken.dev.example.test ] || { echo "taken.dev.example.test is the address of the site of shop: the dashboard cannot answer there too."; exit 1; } ;;
        esac ;;
    studio:visibility) echo '{"hidden":false}' ;;
    optimize) exit "${FAKE_OPTIMIZE_RC:-0}" ;;
esac
exit 0
SH
stand_in systemctl <<'SH'
#!/usr/bin/env bash
echo "systemctl $*" >> "$CALLS"
case "$1" in
    is-active) exit 1 ;;
    restart) case " $* " in *" studio-queue "*) exit "${FAKE_RESTART_RC:-0}" ;; esac ;;
esac
exit 0
SH
stand_in caddy <<'SH'
#!/usr/bin/env bash
echo "caddy $1" >> "$CALLS"
exit "${FAKE_CADDY_RC:-0}"
SH
stand_in curl <<'SH'
#!/usr/bin/env bash
case "$*" in
    *ipify* | *ifconfig*) printf '203.0.113.10' ;;
    *tls/ask*) printf '200' ;;
esac
exit 0
SH
stand_in dig <<'SH'
#!/usr/bin/env bash
for host in "$@"; do :; done
case "$host" in
    probe-*.agency.test | studio.agency.test | panel.agency.test | probe-*.dev.example.test | studio.dev.example.test | taken.dev.example.test) echo 203.0.113.10 ;;
    nocert.agency.test | probe-*.nocert.test | studio.nocert.test) echo 203.0.113.10 ;;
    away.agency.test) echo 198.51.100.7 ;;
esac
SH
stand_in logger <<'SH'
#!/usr/bin/env bash
exit 0
SH
# what Caddy would serve at a client hello: a certificate for the hosts of $CERTIFIED, nothing for the others
REAL_OPENSSL=$(command -v openssl)
"$REAL_OPENSSL" req -x509 -newkey rsa:2048 -nodes -keyout "$S/key.pem" -out "$S/cert.pem" -days 90 -subj "/O=Test Encrypt/CN=dashboard" >/dev/null 2>&1
printf 'studio.dev.example.test\nstudio.agency.test\npanel.agency.test\n' > "$S/certified"
stand_in openssl <<'SH'
#!/usr/bin/env bash
if [ "${1:-}" = s_client ]; then
    host=""
    while [ $# -gt 0 ]; do if [ "$1" = -servername ]; then host=$2; fi; shift; done
    if grep -qx "$host" "$CERTIFIED"; then cat "$CERT_PEM"; fi
    exit 0
fi
exec "$REAL_OPENSSL" "$@"
SH

# studio_domain ARGS… -> what the script prints; its exit code in RC
studio_domain() {
    : > "$CALLS"; RC=0
    OUT=$(env PATH="$BIN:$PATH" CALLS="$CALLS" STUDIO_ETC="$S/etc" CADDY_SITES="$S/caddy/sites" CADDYFILE="$S/caddy/Caddyfile" \
        STUDIO_DOMAIN_BACKUPS="$S/backups" REAL_OPENSSL="$REAL_OPENSSL" CERT_PEM="$S/cert.pem" CERTIFIED="$S/certified" CERT_TRIES=2 CERT_RETRY_WAIT=0 \
        bash "$SCRIPT" "$@" 2>&1 < /dev/null) || RC=$?
}
snapshot() { cat "$S/etc/studio.env" "$S/opt/shared/.env" "$S/caddy/Caddyfile" "$S/caddy/sites/prj-shop.caddy" "$S/site/.env" "$S/caddy/sites/prj-sf.caddy" "$S/sf/.env" "$S/sf/.env.local" "$S/sf/.env.staging.local"; }
asked() { grep -c -- "$1" "$CALLS" || true; }
env_of() { env_get "$S/opt/shared/.env" "$1"; }
order() { grep -n -m1 -- "$1" "$CALLS" | cut -d: -f1; }

studio_domain status
[ "$RC" = 0 ] && grep -q 'Dashboard:  https://studio.dev.example.test' <<<"$OUT" && grep -q '✓ \*.dev.example.test and studio.dev.example.test point at 203.0.113.10' <<<"$OUT" || fail "status: $OUT"
ok "status, on the sandbox: the domain, the dashboard, the DNS"

before=$(snapshot)
studio_domain dashboard taken.dev.example.test --yes
[ "$RC" != 0 ] && grep -q 'is the address of the site of shop' <<<"$OUT" || fail "a host a site answers at was taken: $OUT"
studio_domain dashboard away.agency.test --yes
[ "$RC" != 0 ] && grep -q 'away.agency.test → 198.51.100.7' <<<"$OUT" && grep -q 'create the record' <<<"$OUT" || fail "a host that points elsewhere was taken: $OUT"
[ "$(asked 'artisan down')" = 0 ] || fail "a refused move put Studio in maintenance"
studio_domain dashboard studio.dev.example.test --yes
[ "$RC" != 0 ] && grep -q 'already at studio.dev.example.test' <<<"$OUT" || fail "the address it has: $OUT"
studio_domain dashboard 'not a host' --yes
[ "$RC" != 0 ] || fail "a name that is no host was taken"
[ "$(snapshot)" = "$before" ] && [ ! -d "$S/backups" ] || fail "a refused move changed something"
ok "dashboard: a host a project answers at, one that points elsewhere, the one it has: refused, nothing touched"

studio_domain dashboard Panel.Agency.test --yes
[ "$RC" = 0 ] || fail "dashboard panel.agency.test failed ($RC): $OUT"
[ "$(env_of APP_URL) $(env_of REVERB_HOST) $(env_of STUDIO_DASHBOARD_HOST) $(env_of STUDIO_DOMAIN)" = "https://panel.agency.test panel.agency.test panel.agency.test dev.example.test" ] || fail "Studio's .env: $(cat "$S/opt/shared/.env")"
[ "$(env_get "$S/etc/studio.env" DASHBOARD_HOST) $(env_get "$S/etc/studio.env" DOMAIN)" = "panel.agency.test dev.example.test" ] || fail "/etc/studio/studio.env: $(cat "$S/etc/studio.env")"
grep -qx '    @studio host panel.agency.test' "$S/caddy/Caddyfile" || fail "the Caddyfile: $(grep -n '@studio' "$S/caddy/Caddyfile")"
grep -qx '@prj_shop host shop.dev.example.test' "$S/caddy/sites/prj-shop.caddy" && grep -qx 'APP_URL=https://shop.dev.example.test' "$S/site/.env" || fail "the dashboard's move touched a site"
backup=$(find "$S/backups" -mindepth 1 -maxdepth 1 -name '*-dashboard-studio.dev.example.test')
grep -qx 'APP_URL=https://studio.dev.example.test' "$backup/.env" && grep -qx '    @studio host studio.dev.example.test' "$backup/Caddyfile" && [ -f "$backup/studio.env" ] || fail "the backup of what it changed: $(ls -la "$backup")"
[ "$(order 'studio:move-dashboard panel.agency.test --check')" -lt "$(order 'artisan down')" ] && [ "$(order 'artisan down')" -lt "$(order 'caddy validate')" ] \
    && [ "$(order 'caddy validate')" -lt "$(order 'artisan optimize')" ] && [ "$(order 'artisan optimize')" -lt "$(order 'systemctl restart studio-queue')" ] \
    && [ "$(order 'systemctl restart studio-queue')" -lt "$(order 'artisan up')" ] && [ "$(order 'artisan up')" -lt "$(order 'studio:move-dashboard panel.agency.test --webhooks')" ] \
    || fail "the order of the move: $(cat "$CALLS")"
grep -q 'Studio is on https://panel.agency.test' <<<"$OUT" || fail "where Studio is now: $OUT"
grep -q 'panel.agency.test: Test Encrypt · until ' <<<"$OUT" || fail "the certificate Caddy got for the new address: $OUT"
[ "$(order 'systemctl restart caddy')" -lt "$(order 'artisan up')" ] || fail "Studio came up before Caddy served the new address: $(cat "$CALLS")"
grep -q 'panel.agency.test is not under dev.example.test' <<<"$OUT" || fail "an address outside the domain is not warned about (the previews in the pane): $OUT"
studio_domain status
grep -q 'Dashboard:  https://panel.agency.test' <<<"$OUT" || fail "status after the move: $OUT"
ok "dashboard HOST: Studio's .env, /etc/studio/studio.env and the Caddyfile, backed up first; the sites stay; webhooks last"

# the domain moves; the dashboard, at an address that is not under the old one, stays
studio_domain change agency.test --yes
[ "$RC" = 0 ] || fail "change agency.test failed ($RC): $OUT"
[ "$(env_of STUDIO_DOMAIN) $(env_of APP_URL) $(env_of STUDIO_DASHBOARD_HOST) $(env_of MAIL_FROM_ADDRESS)" = "agency.test https://panel.agency.test panel.agency.test studio@agency.test" ] || fail "Studio's .env after the change: $(cat "$S/opt/shared/.env")"
[ "$(env_get "$S/etc/studio.env" DOMAIN)" = agency.test ] || fail "/etc/studio/studio.env after the change"
grep -qx '@prj_shop host shop.agency.test' "$S/caddy/sites/prj-shop.caddy" && grep -qx 'APP_URL=https://shop.agency.test' "$S/site/.env" || fail "the site did not follow the domain"
grep -qx '@prj_sf host sf.agency.test' "$S/caddy/sites/prj-sf.caddy" && grep -qx 'DEFAULT_URI=https://sf.agency.test' "$S/sf/.env.local" && grep -qx 'DEFAULT_URI=https://sf.agency.test' "$S/sf/.env.staging.local" || fail "the Symfony site did not follow the domain: $(head "$S"/sf/.env*)"
grep -qx 'DEFAULT_URI=https://sf.dev.example.test' "$S/sf/.env" || fail "a Symfony app's .env is the repository's: it was written"
grep -qx '    @studio host panel.agency.test' "$S/caddy/Caddyfile" || fail "the dashboard moved with a domain it is not under"
grep -qx 'artisan studio:move-domain dev.example.test agency.test --no-interaction --no-ansi' "$CALLS" || fail "the database's hosts were not moved: $(grep move-domain "$CALLS")"
[ "$(asked '--webhooks')" = 0 ] || fail "the webhooks were registered again for a dashboard that stayed: $(grep -- --webhooks "$CALLS")"
grep -q 'The dashboard stays at https://panel.agency.test' <<<"$OUT" || fail "the change does not say the dashboard stays: $OUT"
ok "change: the sites follow the domain; a dashboard at an address elsewhere stays, and its webhooks with it"

studio_domain dashboard --default --yes
[ "$RC" = 0 ] || fail "dashboard --default failed ($RC): $OUT"
[ "$(env_of APP_URL) $(env_of REVERB_HOST) [$(env_of STUDIO_DASHBOARD_HOST)] [$(env_get "$S/etc/studio.env" DASHBOARD_HOST)]" = "https://studio.agency.test studio.agency.test [] []" ] || fail "back to the default: $(cat "$S/opt/shared/.env" "$S/etc/studio.env")"
grep -qx '    @studio host studio.agency.test' "$S/caddy/Caddyfile" || fail "the Caddyfile of the default"

# with the dashboard at studio.<domain>, it follows the domain, and the webhooks are registered again
studio_domain change dev.example.test --yes
[ "$RC" = 0 ] || fail "change back failed ($RC): $OUT"
[ "$(env_of STUDIO_DOMAIN) $(env_of APP_URL) $(env_of MAIL_FROM_ADDRESS)" = "dev.example.test https://studio.dev.example.test studio@dev.example.test" ] || fail "Studio's .env after the change back: $(cat "$S/opt/shared/.env")"
grep -qx '    @studio host studio.dev.example.test' "$S/caddy/Caddyfile" || fail "the dashboard did not follow its domain"
grep -qx 'artisan studio:move-domain agency.test dev.example.test --no-interaction --no-ansi' "$CALLS" || fail "the database's hosts were not moved back: $(grep move-domain "$CALLS")"
[ "$(order 'artisan up')" -lt "$(order 'studio:move-dashboard studio.dev.example.test --webhooks')" ] || fail "the webhooks of a dashboard that moved come last, at its new address: $(cat "$CALLS")"
grep -q 'https://studio.agency.test       →  https://studio.dev.example.test' <<<"$OUT" || fail "the change does not say where the dashboard goes: $OUT"
ok "--default puts the dashboard back at studio.<domain>, where it follows the domain again"

# a step that fails: every file back as it was, Studio up again
before=$(snapshot)
FAKE_CADDY_RC=1 studio_domain dashboard panel.agency.test --yes
[ "$RC" != 0 ] && grep -q 'the new Caddyfile did not validate' <<<"$OUT" && grep -q 'putting studio.dev.example.test back' <<<"$OUT" || fail "a Caddyfile that does not validate: $OUT"
[ "$(snapshot)" = "$before" ] || fail "a failed move left its changes: $(diff <(echo "$before") <(snapshot))"
[ "$(asked 'artisan up')" -ge 1 ] || fail "a failed move left Studio in maintenance"
[ "$(asked 'move-dashboard panel.agency.test --webhooks')" = 0 ] || fail "a failed move registered the webhooks at an address Studio is not at"
FAKE_RESTART_RC=1 studio_domain dashboard panel.agency.test --yes
[ "$RC" != 0 ] && [ "$(snapshot)" = "$before" ] || fail "services that do not restart: the files are not back ($RC): $OUT"
FAKE_RESTART_RC=1 studio_domain change agency.test --yes
[ "$RC" != 0 ] && [ "$(snapshot)" = "$before" ] || fail "a change that fails at the services: the files are not back ($RC): $(diff <(echo "$before") <(snapshot))"
grep -qx 'artisan studio:move-domain agency.test dev.example.test --no-interaction --no-ansi' "$CALLS" || fail "the database's hosts were not moved back: $(grep move-domain "$CALLS")"
ok "a step that fails puts every file back and brings Studio up where it was"

# the DNS points here and yet Caddy gets no certificate (the CA's weekly limit, say): no browser
# would open the dashboard there, so the move does not stay
studio_domain dashboard nocert.agency.test --yes
[ "$RC" != 0 ] && grep -q 'Caddy got no certificate for nocert.agency.test' <<<"$OUT" && grep -q 'putting studio.dev.example.test back' <<<"$OUT" || fail "a dashboard without a certificate stayed ($RC): $OUT"
[ "$(snapshot)" = "$before" ] || fail "a dashboard without a certificate left its changes: $(diff <(echo "$before") <(snapshot))"
[ "$(asked 'move-dashboard nocert.agency.test --webhooks')" = 0 ] && [ "$(asked 'artisan up')" -ge 1 ] || fail "after a dashboard without a certificate: $(cat "$CALLS")"
studio_domain change nocert.test --yes
[ "$RC" != 0 ] && grep -q 'Caddy got no certificate for studio.nocert.test' <<<"$OUT" || fail "a domain whose dashboard gets no certificate stayed ($RC): $OUT"
[ "$(snapshot)" = "$before" ] || fail "a domain whose dashboard gets no certificate left its changes: $(diff <(echo "$before") <(snapshot))"
[ "$(asked "systemctl try-restart studio-prj-")" = 0 ] || fail "the sites' services were restarted on a domain Studio did not keep"
[ "$(asked '--webhooks')" = 0 ] || fail "webhooks were registered at an address Studio did not keep: $(grep -- --webhooks "$CALLS")"
ok "a dashboard Caddy gets no certificate for does not stay: everything is put back"

# --skip-dns is the way to go on without it, for whoever sits on the server
studio_domain dashboard nocert.agency.test --skip-dns --yes
[ "$RC" = 0 ] && grep -q 'no certificate yet' <<<"$OUT" && [ "$(env_of APP_URL)" = https://nocert.agency.test ] || fail "--skip-dns did not go on without the certificate ($RC): $OUT"
studio_domain dashboard --default --yes
[ "$RC" = 0 ] && [ "$(env_of APP_URL)" = https://studio.dev.example.test ] || fail "back from the address without a certificate ($RC): $OUT"
ok "--skip-dns goes on without the certificate, and says so"

studio_domain bogus
[ "$RC" = 64 ] && grep -q '^studio-domain — ' <<<"$OUT" && grep -q 'Every change is written to syslog' <<<"$OUT" && ! grep -q 'pipefail' <<<"$OUT" || fail "usage is the header of the script, all of it and nothing else ($RC): $OUT"
ok "usage prints the script's own header"
