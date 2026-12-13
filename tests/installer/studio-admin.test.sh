#!/usr/bin/env bash
#
# The parts of installer/studio-admin that can run without root: the person's Claude config
# directories (one per subscription, sharing .claude's transcripts and settings), the managed
# policy, the git identity a workspace gets, and git-cli's answer. Each function is taken out
# of the helper as it is and run against a temporary directory.
#
#   bash tests/installer/studio-admin.test.sh
#
# The functions under test arrive through eval: the variables they read look unused to shellcheck.
# shellcheck disable=SC2034
set -euo pipefail
HERE=$(cd "$(dirname "$0")" && pwd)
ADMIN="$HERE/../../installer/studio-admin"
T=$(mktemp -d "${TMPDIR:-/tmp}/studio-admin-test.XXXXXX")
trap 'rm -rf "${T:?}"' EXIT

fail() { printf '\033[31mFAIL\033[0m %s\n' "$*"; exit 1; }
ok() { printf '\033[32mok\033[0m   %s\n' "$*"; }

bash -n "$ADMIN" || fail "bash -n installer/studio-admin"
ok "the helper parses"

# A live terminal keeps stdin open. Reading it as the JSON input waits forever, and the
# command never starts: the sign-in page stays on an empty terminal.
grep -F '[ "${1:-}" = claude-login ] || [ "${1:-}" = cursor-login ] || [ "${1:-}" = codex-login ] || [ "${1:-}" = site-shell ]' "$ADMIN" >/dev/null \
    || fail "cursor-login and codex-login must not read stdin"
ok "cursor-login and codex-login do not read stdin"

# extract NAME — the definition of one function of the helper, as written there (a here-document
# inside it is skipped over: its closing brace is not the function's)
extract() {
    awk -v n="$1" '
        !on && index($0, n "() {") == 1 { print; if ($0 ~ /}$/) exit; on = 1; next }
        on && doc != "" { print; if ($0 == doc) doc = ""; next }
        on { print; if (match($0, /<<.?[A-Z]+/)) { doc = substr($0, RSTART + 2, RLENGTH - 2); gsub(/[^A-Z]/, "", doc) } else if ($0 == "}") exit }
    ' "$ADMIN"
}
for fn in valid_host site_hosts valid_claude_dir claude_dir_layout claude_dir_remove ensure_claude_dir valid_cursor_dir cursor_dir_layout cursor_dir_remove ensure_cursor_dir cursor_read_status valid_codex_dir codex_dir_layout codex_dir_remove ensure_codex_dir valid_model valid_inference_settings inference_settings keep_inference_settings inference_lib inference_settle inference_run_ended cmd_inference_run cmd_inference_install ensure_claude_policy field has_field git_identity cmd_git_cli cmd_php_install set_env unset_env write_workspace_env workspace_agent_env; do
    def=$(extract "$fn"); [ -n "$def" ] || fail "no function $fn in studio-admin"
    eval "$def"
done

# the helper's fail answers on its stdout and exits: here, in a subshell, the same answer
admin_fail() { printf '{"ok":false,"error":"%s"}\n' "$1"; exit 1; }

# ---------------------------------------------------------------- the Claude directories

for d in .claude .claude-work .claude-a1 ".claude-$(printf 'a%.0s' $(seq 40))"; do
    ( fail() { admin_fail "$@"; }; valid_claude_dir "$d" ) >/dev/null || fail "valid_claude_dir refused $d"
done
for d in .claude- .claude-Work claude ../.claude .claude/x .claudex .claude-a.b ".claude-$(printf 'a%.0s' $(seq 41))" ""; do
    if ( fail() { admin_fail "$@"; }; valid_claude_dir "$d" ) >/dev/null 2>&1; then fail "valid_claude_dir accepted '$d'"; fi
done
ok "a Claude directory is .claude or .claude-<a-z0-9, 1-40>"

H="$T/home/ws-maria"; mkdir -p "$H"
claude_dir_layout "$H" .claude
[ -d "$H/.claude" ] && [ ! -e "$H/.claude-work" ] || fail ".claude alone for the default account"
ok "the default account is .claude, nothing linked"

mkdir -p "$H/.claude/projects/-srv-app"; echo transcript > "$H/.claude/projects/-srv-app/s1.jsonl"
echo '{"theme":"dark"}' > "$H/.claude/settings.json"
# what the CLI may have written in the other directory before it was linked
mkdir -p "$H/.claude-work/projects/-srv-other" "$H/.claude-work/skills/mine"
echo old > "$H/.claude-work/projects/-srv-other/s0.jsonl"
echo '{"theme":"light"}' > "$H/.claude-work/settings.json"
echo '{"oauth":"work"}' > "$H/.claude-work/.credentials.json"

claude_dir_layout "$H" .claude-work
claude_dir_layout "$H" .claude-work   # idempotent
for e in projects todos shell-snapshots agents commands skills plugins settings.json CLAUDE.md; do
    [ -L "$H/.claude-work/$e" ] || fail "$e is not a link in .claude-work"
    [ "$(readlink "$H/.claude-work/$e")" = "../.claude/$e" ] || fail "$e points to $(readlink "$H/.claude-work/$e")"
done
for e in projects todos shell-snapshots agents commands skills plugins; do
    [ -d "$H/.claude/$e" ] && [ ! -L "$H/.claude/$e" ] || fail "$e is not a directory in .claude"
done
[ ! -e "$H/.claude/CLAUDE.md" ] || fail "a file .claude does not have is left absent"
[ -f "$H/.claude-work/projects/-srv-app/s1.jsonl" ] || fail "the transcripts of .claude are seen from .claude-work"
[ "$(cat "$H/.claude/projects/-srv-other/s0.jsonl")" = old ] || fail "what .claude-work had in projects/ is merged into .claude"
[ -d "$H/.claude/skills/mine" ] || fail "skills of .claude-work merged"
[ "$(cat "$H/.claude-work/settings.json")" = '{"theme":"dark"}' ] || fail "settings.json is .claude's"
[ "$(cat "$H/.claude-work/settings.json.local")" = '{"theme":"light"}' ] || fail "its own settings.json is kept aside"
[ ! -L "$H/.claude-work/.credentials.json" ] && [ "$(cat "$H/.claude-work/.credentials.json")" = '{"oauth":"work"}' ] || fail "the login stays in its own directory"
mode=$(stat -c %a "$H/.claude-work" 2>/dev/null || stat -f %Lp "$H/.claude-work")
[ "$mode" = 700 ] || fail ".claude-work is $mode, not 700"
# a transcript written on one account is there for --resume on the other
echo new > "$H/.claude-work/projects/-srv-app/s2.jsonl"
[ -f "$H/.claude/projects/-srv-app/s2.jsonl" ] || fail "a session written in .claude-work lands in .claude"
ok "another subscription links the transcripts, agents, skills, commands, plugins and settings of .claude"

# a link the person pointed elsewhere is put back
ln -sfn /tmp "$H/.claude-work/agents"
claude_dir_layout "$H" .claude-work
[ "$(readlink "$H/.claude-work/agents")" = ../.claude/agents ] || fail "a redirected link is restored"
ok "a link pointed elsewhere is put back"

if claude_dir_remove "$H" .claude 2>/dev/null; then fail "claude_dir_remove must refuse .claude"; fi
claude_dir_remove "$H" .claude-work
[ ! -e "$H/.claude-work" ] || fail ".claude-work is still there"
[ -f "$H/.claude/projects/-srv-app/s1.jsonl" ] && [ -f "$H/.claude/projects/-srv-app/s2.jsonl" ] || fail "rm -rf followed the links: transcripts gone"
for e in projects todos shell-snapshots agents commands skills plugins; do [ -d "$H/.claude/$e" ] || fail "$e gone from .claude"; done
[ -f "$H/.claude/settings.json" ] || fail "settings.json gone from .claude"
ok "forgetting a subscription removes its directory, not what it shared"

# ensure_claude_dir runs the layout as the person, through sudo, in a clean shell: here sudo is
# left out (sudo -u USER …) and the same command line runs as whoever runs the tests
H2="$T/people/ws-ada"; mkdir -p "$H2"
out=$( ( HOMES="$T/people"; sudo() { shift 2; "$@"; }; fail() { admin_fail "$@"; }; ensure_claude_dir ada .claude-side ) 2>&1 )
[ -z "$out" ] || fail "ensure_claude_dir said: $out"
[ "$(readlink "$H2/.claude-side/projects")" = ../.claude/projects ] && [ -d "$H2/.claude/projects" ] || fail "ensure_claude_dir laid out .claude-side"
out=$( ( HOMES="$T/people"; sudo() { shift 2; "$@"; }; fail() { admin_fail "$@"; }; ensure_claude_dir ada ../etc ) 2>&1 || true )
case "$out" in *'"ok":false'*) ;; *) fail "ensure_claude_dir took ../etc: $out" ;; esac
ok "ensure_claude_dir lays the directory out in a clean shell as the person"

# ---------------------------------------------------------------- the Cursor directories

for d in .cursor .cursor-work .cursor-a1 ".cursor-$(printf 'a%.0s' $(seq 40))"; do
    ( fail() { admin_fail "$@"; }; valid_cursor_dir "$d" ) >/dev/null || fail "valid_cursor_dir refused $d"
done
for d in .cursor- .cursor-Work cursor ../.cursor .cursor/x .cursorx .cursor-a.b ".cursor-$(printf 'a%.0s' $(seq 41))" ""; do
    if ( fail() { admin_fail "$@"; }; valid_cursor_dir "$d" ) >/dev/null 2>&1; then fail "valid_cursor_dir accepted '$d'"; fi
done
ok "a Cursor directory is .cursor or .cursor- and lowercase letters and digits"

H3="$T/people/ws-ada"
out=$( ( HOMES="$T/people"; sudo() { shift 2; "$@"; }; fail() { admin_fail "$@"; }; ensure_cursor_dir ada .cursor-work ) 2>&1 )
[ -z "$out" ] || fail "ensure_cursor_dir said: $out"
[ -d "$H3/.cursor-work" ] && [ ! -L "$H3/.cursor-work" ] || fail "ensure_cursor_dir did not make .cursor-work"
ln -s /tmp "$H3/.cursor-link"
out=$( ( HOMES="$T/people"; sudo() { shift 2; "$@"; }; fail() { admin_fail "$@"; }; ensure_cursor_dir ada .cursor-link ) 2>&1 )
[ -d "$H3/.cursor-link" ] && [ ! -L "$H3/.cursor-link" ] || fail "ensure_cursor_dir followed a link"
ok "ensure_cursor_dir makes a real directory, never a link"

# ---------------------------------------------------------------- the Codex directories

for d in .codex .codex-work .codex-local ".codex-$(printf 'a%.0s' $(seq 40))"; do
    ( fail() { admin_fail "$@"; }; valid_codex_dir "$d" ) >/dev/null || fail "valid_codex_dir refused $d"
done
for d in .codex- .codex-Work codex ../.codex .codex/x .codexx .cursor .claude ".codex-$(printf 'a%.0s' $(seq 41))" ""; do
    if ( fail() { admin_fail "$@"; }; valid_codex_dir "$d" ) >/dev/null 2>&1; then fail "valid_codex_dir accepted '$d'"; fi
done
ok "a Codex directory is .codex or .codex- and lowercase letters and digits"

H4="$T/people/ws-ada"; mkdir -p "$H4"
out=$( ( HOMES="$T/people"; sudo() { shift 2; "$@"; }; fail() { admin_fail "$@"; }; ensure_codex_dir ada .codex-work ) 2>&1 )
[ -z "$out" ] || fail "ensure_codex_dir said: $out"
[ -d "$H4/.codex-work" ] && [ ! -L "$H4/.codex-work" ] || fail "ensure_codex_dir did not make .codex-work"
mode=$(stat -c %a "$H4/.codex-work" 2>/dev/null || stat -f %Lp "$H4/.codex-work")
[ "$mode" = 700 ] || fail ".codex-work is $mode, not 700"
grep -qx 'cli_auth_credentials_store = "file"' "$H4/.codex-work/config.toml" || fail "the sign-in must go to a file of that folder, not a keyring"
echo 'model = "gpt-x"' > "$H4/.codex-work/config.toml"
codex_dir_layout "$H4" .codex-work
[ "$(cat "$H4/.codex-work/config.toml")" = 'model = "gpt-x"' ] || fail "a config the person wrote is left alone"
ln -s /tmp "$H4/.codex-link"
codex_dir_layout "$H4" .codex-link
[ -d "$H4/.codex-link" ] && [ ! -L "$H4/.codex-link" ] || fail "codex_dir_layout followed a link"
ok "a Codex account gets a real directory of the person's, with its sign-in kept in a file there"

mkdir -p "$H4/.codex" "$H4/.codex-local"
codex_dir_remove "$H4" .codex-work || fail "codex_dir_remove .codex-work"
[ ! -e "$H4/.codex-work" ] || fail ".codex-work is still there"
if codex_dir_remove "$H4" .codex; then fail "codex_dir_remove took .codex"; fi
if codex_dir_remove "$H4" .codex-local; then fail "codex_dir_remove took the local agent's directory"; fi
if codex_dir_remove "$H4" ../.ssh; then fail "codex_dir_remove took a path"; fi
[ -d "$H4/.codex" ] && [ -d "$H4/.codex-local" ] || fail "the first directory and the local agent's stay"
ok "removing an account removes its directory alone: never .codex, never the local agent's"

# ---------------------------------------------------------------- local inference

for m in qwen3-coder:30b gpt-oss:20b qwen3.5:4b devstral-small-2 hf.co/unsloth:UD-Q4_K_M mimo-v2.6:9b-q4_K_M; do
    ( fail() { admin_fail "$@"; }; valid_model "$m" ) >/dev/null || fail "valid_model refused $m"
done
for m in "" "-rf" "a b" 'x;reboot' '$(id)' "a/b/c:d" "../etc" "model:" ":tag" "a:b:c"; do
    if ( fail() { admin_fail "$@"; }; valid_model "$m" ) >/dev/null 2>&1; then fail "valid_model accepted '$m'"; fi
done
ok "a model is a tag of the Ollama library, nothing a shell would read otherwise"

( fail() { admin_fail "$@"; }; valid_inference_settings 65536 30m 1 1 && valid_inference_settings 32768 -1 4 0 ) >/dev/null || fail "valid settings refused"
for bad in "100 30m 1 1" "65536 forever 1 1" "65536 30m 9 1" "65536 30m 1 yes"; do
    # shellcheck disable=SC2086
    if ( fail() { admin_fail "$@"; }; valid_inference_settings $bad ) >/dev/null 2>&1; then fail "valid_inference_settings accepted '$bad'"; fi
done
INFERENCE_DIR="$T/inference"
INPUT='{"context_length":131072,"keep_alive":"2h","parallel":2,"compact_cache":false,"model":"qwen3-coder:30b"}'
[ "$(inference_settings)" = "131072 2h 2 0" ] || fail "inference_settings from the input: $(inference_settings)"
keep_inference_settings
[ "$(stat -c %a "$INFERENCE_DIR/settings.json" 2>/dev/null || stat -f %Lp "$INFERENCE_DIR/settings.json")" = 600 ] || fail "the kept settings are root's alone"
jq -e 'has("model") | not' "$INFERENCE_DIR/settings.json" >/dev/null || fail "only the service's settings are kept"
INPUT='{}'
[ "$(inference_settings)" = "131072 2h 2 0" ] || fail "the unit reads the settings that were kept: $(inference_settings)"
rm -f "$INFERENCE_DIR/settings.json"
[ "$(inference_settings)" = "65536 30m 1 1" ] || fail "the defaults: $(inference_settings)"
ok "the service's settings are checked, kept for the unit that installs, and default to 64k, 30 minutes, one at a time"

# "Install with this" names two models: the one conversations run on, and the small one the editor
# completes code with. inference-run took one: the unit ended at once on "usage", nobody wrote
# the state, and the page stayed on "Installing Ollama · Starting…" for good. Here the unit is
# this shell: what the install starts runs as inference-run would, with the release's own
# inference_state and an inference_install that only says what it was given.
INFERENCE_UNIT=studio-inference-task
STUDIO_DIR="$T/release-inference"; mkdir -p "$STUDIO_DIR/installer/lib"
cat > "$STUDIO_DIR/installer/lib/system.sh" <<SH
. "$HERE/../../installer/lib/system.sh"
inference_install() { printf '%s\\n' "\$*" > "$T/ran"; inference_state install "\${5:-}" 'done' 100 'installed'; }
inference_pull() { printf 'pull %s\\n' "\$*" > "$T/ran"; }
SH
REPORTED=0
update_running() { return 1; }
inference_task_running() { return 1; }
inference_start() { ( cmd_inference_run "$@" ) >/dev/null; }
state() { jq -r "$1" "$INFERENCE_DIR/state.json"; }
INPUT='{"model":"qwen3.5:9b","also":"qwen2.5-coder:1.5b"}'
out=$( ( fail() { admin_fail "$@"; }; cmd_inference_install ) 2>/dev/null ) || fail "inference-install with two models: $out"
printf '%s' "$out" | jq -e '.ok == true and .started == true' >/dev/null || fail "inference-install answers that it started: $out"
[ "$(cat "$T/ran")" = "65536 30m 1 1 qwen3.5:9b qwen2.5-coder:1.5b" ] || fail "the unit installs with both models: $(cat "$T/ran" 2>/dev/null)"
[ "$(state .status)" = "done" ] || fail "the state follows the unit: $(state .status)"
INPUT='{}'; rm -f "$T/ran"
( fail() { admin_fail "$@"; }; cmd_inference_install ) >/dev/null 2>&1 || fail "inference-install with no model"
[ "$(cat "$T/ran")" = "65536 30m 1 1" ] || fail "the unit installs the runtime alone: '$(cat "$T/ran" 2>/dev/null)'"
( cmd_inference_run pull qwen3.5:9b ) >/dev/null 2>&1 || fail "inference-run pull"
[ "$(cat "$T/ran")" = "pull pull qwen3.5:9b" ] || fail "the unit downloads one model: $(cat "$T/ran")"
# the dispatcher hands inference-run everything it was given: a count kept there is what refused the second model
grep -qE '^    inference-run\)[[:space:]]+cmd_inference_run "\$@" ;;' "$ADMIN" || fail "the dispatcher must not count the arguments of inference-run"
ok "an install with two models reaches the unit whole, and inference-run checks its own arguments"

# A unit that stops before any step wrote the state says so itself: the page reads only the state.
inference_lib inference_state install qwen3.5:9b running '' 'Starting…' 2>/dev/null
( fail() { REPORTED=1; exit 1; }; cmd_inference_run install 'not a model' ) >/dev/null 2>&1 && fail "inference-run accepted a name that is no model"
[ "$(state .status)" = failed ] || fail "a unit that could not start leaves the state on: $(state .status)"
state .error | grep -q 'journalctl -u studio-inference-task' || fail "the state says where to look: $(state .error)"
[ "$(state .kind)" = install ] && [ "$(state .model)" = "not a model" ] || fail "the failure is the install's: $(state '.kind + " " + .model')"
( fail() { REPORTED=1; exit 1; }; cmd_inference_run pull ) >/dev/null 2>&1 && fail "inference-run pull with no model"
( fail() { REPORTED=1; exit 1; }; cmd_inference_run ) >/dev/null 2>&1 && fail "inference-run with nothing"
[ "$(state .status)" = failed ] || fail "inference-run with nothing leaves a state"
# what a step wrote stays: it says more
inference_lib inference_state pull qwen3.5:9b failed '' '' 'no space left on device' 2>/dev/null
( fail() { REPORTED=1; exit 1; }; cmd_inference_run pull 'not a model' ) >/dev/null 2>&1 || true
[ "$(state .error)" = 'no space left on device' ] || fail "a failure a step wrote was overwritten: $(state .error)"
ok "a unit that stops before its first step writes the failure the page shows"

# The state says "running" and no unit runs (the server restarted in the middle of a download, the
# unit was killed): inference-status settles it, once the state is old enough not to be a unit starting.
old() { touch -t 202601010000 "$INFERENCE_DIR/state.json"; }
inference_lib inference_state pull qwen3-coder:30b running 40 'pulling' 2>/dev/null
inference_settle
[ "$(state .status)" = running ] || fail "a state written a moment ago is a unit starting: leave it"
old; inference_task_running() { return 0; }
inference_settle
[ "$(state .status)" = running ] || fail "a running unit is not settled"
inference_task_running() { return 1; }
inference_settle
[ "$(state .status)" = failed ] && [ "$(state .kind)" = pull ] && [ "$(state .model)" = qwen3-coder:30b ] || fail "a state with no unit behind it stays running: $(state .status)"
state .error | grep -q 'Start it again' || fail "the settled state says what to do: $(state .error)"
inference_lib inference_state pull qwen3-coder:30b 'done' 100 'on the server' 2>/dev/null; old
inference_settle
[ "$(state .status)" = "done" ] || fail "only a running state is settled"
rm -f "$INFERENCE_DIR/state.json"; inference_settle || fail "no state, nothing to settle"
grep -A3 -E '^cmd_inference_status\(\) \{' "$ADMIN" | grep -q '^    inference_settle$' || fail "inference-status settles the state before it answers"
ok "a state left on running with no unit behind it is settled by inference-status"

status_of() { cursor_read_status "$1" "$2"; }
got=$(status_of '{"authenticated":true,"email":"maria@cursor.test","accessToken":"secret"}' 0)
printf '%s' "$got" | jq -e '.logged_in == true and .email == "maria@cursor.test" and (has("accessToken") | not) and (has("authenticated") | not)' >/dev/null || fail "status kept a token: $got"
got=$(status_of '{"loggedIn":false,"email":"maria@cursor.test"}' 0)
printf '%s' "$got" | jq -e '.logged_in == false and .email == null' >/dev/null || fail "a false flag is signed out: $got"
got=$(status_of '{"user":{"email":"ada@cursor.test"}}' 0)
printf '%s' "$got" | jq -e '.logged_in == true and .email == "ada@cursor.test"' >/dev/null || fail "exit 0 with no flag is signed in: $got"
got=$(status_of '{"status":"not_authenticated"}' 0)
printf '%s' "$got" | jq -e '.logged_in == false' >/dev/null || fail "not_authenticated is signed out: $got"
got=$(status_of '{"authenticated":true}' 1)
printf '%s' "$got" | jq -e '.logged_in == true and .email == null' >/dev/null || fail "a true flag wins over the exit code: $got"
got=$(status_of 'not json' 1)
printf '%s' "$got" | jq -e '.logged_in == false and .email == null' >/dev/null || fail "a failed status with no JSON is signed out: $got"
ok "agent status answers only signed-in and an e-mail, never the CLI's own object"

# ---------------------------------------------------------------- the policy

CLAUDE_POLICY="$T/etc/claude-code/managed-settings.json"
ensure_claude_policy
jq -e '.permissions.deny | index("Read(/home/*/.claude-*/**)") != null' "$CLAUDE_POLICY" >/dev/null || fail "a new policy denies the other subscriptions"
jq -e '.permissions.deny | index("Read(/home/*/.claude/**)") != null' "$CLAUDE_POLICY" >/dev/null || fail "a new policy denies .claude"
jq -e '.permissions.deny | index("Read(/home/*/.cursor/**)") != null' "$CLAUDE_POLICY" >/dev/null || fail "a new policy denies .cursor"
jq -e '.permissions.deny | index("Read(/home/*/.cursor-*/**)") != null' "$CLAUDE_POLICY" >/dev/null || fail "a new policy denies the other Cursor subscriptions"
jq -e '.permissions.deny | (index("Read(/home/*/.codex/**)") != null and index("Read(/home/*/.codex-*/**)") != null)' "$CLAUDE_POLICY" >/dev/null || fail "a new policy denies the Codex logins"
cat > "$CLAUDE_POLICY" <<'JSON'
{"forceLoginMethod":"claudeai","permissions":{"deny":["Read(/etc/studio/**)","Read(/home/*/.claude/**)"],"disableBypassPermissionsMode":"disable"}}
JSON
ensure_claude_policy; ensure_claude_policy
[ "$(jq '[.permissions.deny[] | select(. == "Read(/home/*/.claude-*/**)")] | length' "$CLAUDE_POLICY")" = 1 ] || fail "the rule is added to an older policy, once"
[ "$(jq '[.permissions.deny[] | select(. == "Read(/home/*/.cursor/**)")] | length' "$CLAUDE_POLICY")" = 1 ] || fail "the Cursor rule is added once"
[ "$(jq '[.permissions.deny[] | select(. == "Read(/home/*/.codex-*/**)")] | length' "$CLAUDE_POLICY")" = 1 ] || fail "the Codex rule is added once"
[ "$(jq '.permissions.deny | length' "$CLAUDE_POLICY")" = 7 ] || fail "the other rules stay"
jq -e 'has("forceLoginMethod") | not' "$CLAUDE_POLICY" >/dev/null || fail "forceLoginMethod is still taken out"
[ ! -e "$CLAUDE_POLICY.new" ] || fail "a temporary file is left behind"
ok "the policy denies reading every Claude and Cursor directory, an older one patched once"

# A policy in shape is left as it is: claude-status runs this on every check, and a helper on a
# read-only /etc (PHP-FPM's ProtectSystem, before Studio's drop-in) stopped at its chmod.
before=$(ls -li "$CLAUDE_POLICY")
( chmod() { echo "chmod $*" >&2; return 1; }; mv() { echo "mv $*" >&2; return 1; }; ensure_claude_policy ) 2>"$T/policy-writes" \
    || fail "a policy in shape was written again: $(cat "$T/policy-writes")"
[ ! -s "$T/policy-writes" ] && [ "$(ls -li "$CLAUDE_POLICY")" = "$before" ] || fail "a policy in shape was touched: $(cat "$T/policy-writes")"
ok "a policy already in shape is not written again"

# ---------------------------------------------------------------- git identity

identity() { # JSON -> "name|email" or the error
    ( INPUT=$1; fail() { admin_fail "$@"; }; git_identity; printf '%s|%s\n' "$GIT_ID_NAME" "$GIT_ID_EMAIL" ) 2>/dev/null
}
[ "$(identity '{"git_name":"Maria Rossi","git_email":"maria@agency.test"}')" = "Maria Rossi|maria@agency.test" ] || fail "a name and an address"
[ "$(identity '{}')" = "|" ] || fail "nothing sent, nothing checked"
for bad in '{"git_email":"maria agency.test"}' '{"git_email":"maria@@agency.test"}' '{"git_email":"a b@agency.test"}' \
           '{"git_email":"m@x\ny"}' '{"git_name":"Maria\nRossi"}' "{\"git_name\":\"$(printf 'x%.0s' $(seq 256))\"}" \
           "{\"git_email\":\"$(printf 'x%.0s' $(seq 250))@a.test\"}"; do
    out=$(identity "$bad" || true)
    case "$out" in *'"ok":false'*) ;; *) fail "accepted $bad: $out" ;; esac
done
ok "the git name and address are one line, 255 characters at most, the address with one @"
INPUT='{"git_name":""}'
has_field git_name && ! has_field git_email || fail "has_field tells sent-empty from absent"
ok "a git field sent empty is told apart from one not sent"

# ---------------------------------------------------------------- git-cli

mkdir -p "$T/release/installer/lib"
cat > "$T/release/installer/lib/system.sh" <<'EOF'
ensure_git_cli() { echo "installing the $1 tool"; echo "$1" >> "$INSTALLED"; }
EOF
export INSTALLED="$T/installed"
out=$( ( STUDIO_DIR="$T/release"; fail() { admin_fail "$@"; }; cmd_git_cli gitlab ) 2>/dev/null )
[ "$out" = '{"ok":true}' ] || fail "git-cli answers one JSON line, got: $out"
[ "$(cat "$INSTALLED")" = gitlab ] || fail "git-cli ran ensure_git_cli gitlab"
out=$( ( STUDIO_DIR="$T/release"; fail() { admin_fail "$@"; }; cmd_git_cli sourcehut ) 2>/dev/null || true )
case "$out" in *'"ok":false'*) ;; *) fail "git-cli accepted an unknown provider: $out" ;; esac
echo 'ensure_git_cli() { return 1; }' > "$T/release/installer/lib/system.sh"
out=$( ( STUDIO_DIR="$T/release"; fail() { admin_fail "$@"; }; cmd_git_cli azure ) 2>/dev/null || true )
case "$out" in *'"ok":false'*'azure'*) ;; *) fail "a failed install is an error: $out" ;; esac
ok "git-cli installs the forge's CLI through the release's ensure_git_cli and answers {\"ok\":true}"

# ---------------------------------------------------------------- php-install

cat > "$T/release/installer/lib/system.sh" <<'LIB'
load_requirements() { PHP_OPTIONAL="8.3 8.4 8.5"; }
add_php() { echo "adding PHP $1"; echo "$1" >> "$INSTALLED"; }
LIB
: > "$INSTALLED"; : > "$T/cached"
log() { :; }
update_running() { [ -f "$T/updating" ]; }
sudo() { echo "$*" >> "$T/cached"; }
out=$( ( STUDIO_DIR="$T/release"; fail() { admin_fail "$@"; }; cmd_php_install 8.4 ) 2>/dev/null )
[ "$out" = "$(jq -n '{ok:true, version:"8.4"}')" ] || fail "php-install answers ok with the version, got: $out"
[ "$(cat "$INSTALLED")" = 8.4 ] || fail "php-install ran add_php 8.4"
grep -q 'artisan config:cache' "$T/cached" || fail "php-install rebuilds Studio's cached configuration"
for bad in '8' '8.4;id' '../8.4'; do
    out=$( ( STUDIO_DIR="$T/release"; fail() { admin_fail "$@"; }; cmd_php_install "$bad" ) 2>/dev/null || true )
    case "$out" in *'"ok":false'*) ;; *) fail "php-install took '$bad': $out" ;; esac
done
touch "$T/updating"
out=$( ( STUDIO_DIR="$T/release"; fail() { admin_fail "$@"; }; cmd_php_install 8.3 ) 2>/dev/null || true )
case "$out" in *'"ok":false'*'update is running'*) ;; *) fail "php-install during an update: $out" ;; esac
rm -f "$T/updating"
echo 'load_requirements() { :; }; add_php() { return 1; }' > "$T/release/installer/lib/system.sh"
out=$( ( STUDIO_DIR="$T/release"; fail() { admin_fail "$@"; }; cmd_php_install 8.3 ) 2>/dev/null || true )
case "$out" in *'"ok":false'*'PHP 8.3 could not be installed'*) ;; *) fail "a failed install is an error: $out" ;; esac
[ "$(cat "$INSTALLED")" = 8.4 ] || fail "only 8.4 was installed: $(cat "$INSTALLED")"
ok "php-install adds a PHP through the release's add_php, never during an update, and refreshes the forms"

grep -qE '^    git-cli\)' "$ADMIN" && grep -qE '^    php-install\)' "$ADMIN" && grep -qE '^    claude-forget\)' "$ADMIN" && grep -qE '^    cursor-login\)' "$ADMIN" || fail "git-cli, php-install, claude-forget and cursor-login are dispatched"
for cmd in codex-status codex-logout codex-forget codex-login inference-status inference-install inference-pull inference-cancel inference-configure inference-uninstall inference-run; do
    grep -qE "^    $cmd\\)" "$ADMIN" || fail "$cmd is not dispatched"
done
ok "the new commands are dispatched"

# ---------------------------------------------------------------- the workspace's environment

# Studio sends claude_api_key empty (a key goes with each turn): the helper ran under set -e and
# stopped at the empty test that ended write_workspace_env ("stopped at: [ -n "$claude_api_key" ]").
GIT_AGENT_VARS=(GITHUB_TOKEN GH_TOKEN); ASKPASS=/askpass; BROWSERS="$T/no-browsers"
W_ENV="$T/ws.env"; W_USER=ws-maria; W_HOME="$T/home/ws-maria"; W_DIR="$T/ws"; W_SANDBOXES="$T/sandboxes"
chown() { :; }
# the helper runs on Ubuntu with GNU sed; BSD sed (macOS) wants the suffix of -i as an argument of its own
if ! sed --version >/dev/null 2>&1; then
    sed() { if [ "$1" = -i ]; then shift; command sed -i '' "$@"; else command sed "$@"; fi; }
fi
for input in '{"bridge_token":"b","bridge_port":"42001","claude_api_key":null}' '{"bridge_token":"b","claude_api_key":""}' '{"bridge_token":"b"}'; do
    rm -f "$W_ENV"
    ( set -euo pipefail; INPUT=$input; write_workspace_env ) || fail "write_workspace_env stopped with $input"
    grep -q '^BRIDGE_TOKEN=b$' "$W_ENV" || fail "the bridge token is written with $input"
    if grep -q STUDIO_ANTHROPIC_API_KEY "$W_ENV"; then fail "no key is written with $input"; fi
done
( set -euo pipefail; INPUT='{"claude_api_key":"sk-ant-x"}'; write_workspace_env ) || fail "write_workspace_env with a key"
grep -q '^STUDIO_ANTHROPIC_API_KEY=sk-ant-x$' "$W_ENV" || fail "a key sent is written"
( set -euo pipefail; INPUT='{"claude_api_key":null}'; write_workspace_env ) || fail "write_workspace_env dropping a key"
if grep -q STUDIO_ANTHROPIC_API_KEY "$W_ENV"; then fail "a key sent empty is removed"; fi
ok "the workspace's environment is written under set -e whether a Claude key is sent, sent empty or not sent"

# ---------------------------------------------------------------- hosts

for h in shop.dev.example.test maria-shop--c7.client.test client.co.uk xn--bcher-kva.example; do
    ( fail() { admin_fail "$@"; }; valid_host "$h" ) >/dev/null || fail "valid_host refused $h"
done
for h in "" localhost Shop.example.test "a b.test" "a.test;reload" "-a.test" "a-.test" "a..test" "*.client.test" "a.test/x" "$(printf 'a%.0s' $(seq 64)).test"; do
    if ( fail() { admin_fail "$@"; }; valid_host "$h" ) >/dev/null 2>&1; then fail "valid_host accepted '$h'"; fi
done
ok "a host is a plain lowercase DNS name, nothing a Caddy file or a shell would read otherwise"

[ "$( fail() { admin_fail "$@"; }; INPUT='{"site_aliases":"shop.dev.example.test"}'; site_hosts staging.client.test)" = 'staging.client.test shop.dev.example.test' ] || fail "site_hosts with an alias"
[ "$( fail() { admin_fail "$@"; }; INPUT='{}'; site_hosts shop.dev.example.test)" = shop.dev.example.test ] || fail "site_hosts without aliases"
[ "$( fail() { admin_fail "$@"; }; INPUT='{"site_aliases":"a.test a.test"}'; site_hosts a.test)" = a.test ] || fail "site_hosts drops the host itself from its aliases"
if ( fail() { admin_fail "$@"; }; INPUT='{"site_aliases":"ok.test bad;host"}'; site_hosts a.test ) >/dev/null 2>&1; then fail "site_hosts accepted a bad alias"; fi
touch "$T/x.test"
if ( cd "$T" && fail() { admin_fail "$@"; }; INPUT='{"site_aliases":"*.test"}'; site_hosts a.test ) >/dev/null 2>&1; then fail "site_hosts globbed an alias"; fi
ok "site_hosts: the site's host, then its aliases, each one checked"

# ---------------------------------------------------------------- public previews

# the helper's `sed -i` is GNU's; BSD sed (macOS) wants a suffix after -i
if ! sed --version >/dev/null 2>&1; then sed() { if [ "$1" = -i ]; then shift; command sed -i '' "$@"; else command sed "$@"; fi; }; fi
for fn in preview_env apply_preview_env preview_env_of_sandboxes; do
    def=$(extract "$fn"); [ -n "$def" ] || fail "no function $fn in studio-admin"
    eval "$def"
done

[ "$(INPUT='{"public":"1"}'; preview_env)" = staging ] || fail "a public preview is staging"
[ "$(INPUT='{"public":"0"}'; preview_env)" = local ] || fail "a preview behind the login is local"
[ "$(INPUT='{}'; preview_env)" = local ] || fail "a preview is local when nothing is said"
ok "preview_env: staging when public, local otherwise"

A="$T/preview"; mkdir -p "$A"; printf 'APP_NAME=Shop\nAPP_ENV=local\nAPP_DEBUG=true\n' > "$A/.env"
apply_preview_env "$A" staging
grep -qx 'APP_ENV=staging' "$A/.env" && grep -qx 'APP_DEBUG=false' "$A/.env" && grep -qx 'APP_NAME=Shop' "$A/.env" || fail "a public preview is staging without debug: $(cat "$A/.env")"
apply_preview_env "$A" local
grep -qx 'APP_ENV=local' "$A/.env" && grep -qx 'APP_DEBUG=true' "$A/.env" || fail "back behind the login, local with debug: $(cat "$A/.env")"
[ "$(grep -c '^APP_' "$A/.env")" = 3 ] || fail "each key once: $(cat "$A/.env")"
ok "apply_preview_env: staging without debug, local with debug"

# the sandboxes' paths, under the test directory
W_SANDBOXES="$T/sandboxes"
sandbox_paths() { S_DIR="$W_SANDBOXES/c$3"; S_SITE="$T/caddy/sb-$3.caddy"; }
reload_caddy() { RELOADS=$((RELOADS + 1)); }
mkdir -p "$T/caddy" "$W_SANDBOXES/c7" "$W_SANDBOXES/c8" "$W_SANDBOXES/c9" "$W_SANDBOXES/cx"
for n in 7 8 9; do printf 'APP_ENV=local\nAPP_DEBUG=true\n' > "$W_SANDBOXES/c$n/.env"; done
for n in 7 9; do printf 'handle @sb {\n    php_fastcgi unix//run/php/p.sock {\n        env APP_ENV local\n    }\n}\n' > "$T/caddy/sb-$n.caddy"; done
# c9's .env is a link the workspace could have planted: left alone
rm "$W_SANDBOXES/c9/.env"; printf 'SECRET=1\n' > "$T/elsewhere"; ln -s "$T/elsewhere" "$W_SANDBOXES/c9/.env"
RELOADS=0
preview_env_of_sandboxes maria shop staging
grep -qx 'APP_ENV=staging' "$W_SANDBOXES/c7/.env" && grep -qx 'APP_DEBUG=false' "$W_SANDBOXES/c7/.env" || fail "a sandbox follows its workspace: $(cat "$W_SANDBOXES/c7/.env")"
grep -qx '        env APP_ENV staging' "$T/caddy/sb-7.caddy" || fail "its host's APP_ENV follows: $(cat "$T/caddy/sb-7.caddy")"
grep -qx 'APP_ENV=local' "$W_SANDBOXES/c8/.env" || fail "a sandbox with no host is left as it is"
{ [ "$(cat "$T/elsewhere")" = 'SECRET=1' ] && grep -qx '        env APP_ENV local' "$T/caddy/sb-9.caddy"; } || fail "a linked .env is not followed"
[ "$RELOADS" = 1 ] || fail "Caddy reloads once, not $RELOADS times"
preview_env_of_sandboxes maria shop local
{ grep -qx 'APP_DEBUG=true' "$W_SANDBOXES/c7/.env" && grep -qx '        env APP_ENV local' "$T/caddy/sb-7.caddy"; } || fail "and back to local"
RELOADS=0; W_SANDBOXES="$T/none"; preview_env_of_sandboxes maria shop staging
[ "$RELOADS" = 0 ] || fail "no sandbox, no reload"
ok "preview_env_of_sandboxes: every sandbox with a host follows the workspace, Caddy reloaded once"

# ---------------------------------------------------------------- the Db tab's Develop database

for fn in valid_name dbname project_paths cmd_project_db; do eval "$(extract "$fn")"; done
ETC="$T/etc"; PROJECTS="$T/projects"; mkdir -p "$ETC/projects"
printf 'DB_PASSWORD=0123abcd\nGIT_TOKEN=ghp_x\n' > "$ETC/projects/shop-acme.env"
answer=$( ( fail() { admin_fail "$@"; }; cmd_project_db shop-acme ) )
[ "$(jq -r '.database + " " + .username + " " + .password' <<<"$answer")" = 'prj_shop_acme prj_shop_acme 0123abcd' ] || fail "project-db answered $answer"
jq -e 'has("GIT_TOKEN") | not' <<<"$answer" >/dev/null || fail "project-db hands over the database, nothing else"
if ( fail() { admin_fail "$@"; }; cmd_project_db no-site ) >/dev/null; then fail "project-db of a project without a site"; fi
if ( fail() { admin_fail "$@"; }; cmd_project_db '../x' ) >/dev/null; then fail "project-db took a path"; fi
ok "project-db: the site's database, user and password, for a valid slug with a site"

printf '\nall studio-admin tests passed\n'
