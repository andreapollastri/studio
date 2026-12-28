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
for fn in env_file runtime_env env_value own_as_app symfony_site_env symfony_env_sync has_env preview_env apply_preview_env preview_env_of_sandboxes; do
    def=$(extract "$fn"); [ -n "$def" ] || fail "no function $fn in studio-admin"
    eval "$def"
done
def=$(grep -E '^SYMFONY_KEYS=\(.*\)$' "$ADMIN") || fail "no SYMFONY_KEYS in studio-admin"; eval "$def"

[ "$(INPUT='{"public":"1"}'; preview_env)" = staging ] || fail "a public preview is staging"
[ "$(INPUT='{"public":"0"}'; preview_env)" = local ] || fail "a preview behind the login is local"
[ "$(INPUT='{}'; preview_env)" = local ] || fail "a preview is local when nothing is said"
ok "preview_env: staging when public, local otherwise"

STACK=laravel
A="$T/preview"; mkdir -p "$A"; printf 'APP_NAME=Shop\nAPP_ENV=local\nAPP_DEBUG=true\n' > "$A/.env"
apply_preview_env "$A" staging
grep -qx 'APP_ENV=staging' "$A/.env" && grep -qx 'APP_DEBUG=false' "$A/.env" && grep -qx 'APP_NAME=Shop' "$A/.env" || fail "a public preview is staging without debug: $(cat "$A/.env")"
apply_preview_env "$A" local
grep -qx 'APP_ENV=local' "$A/.env" && grep -qx 'APP_DEBUG=true' "$A/.env" || fail "back behind the login, local with debug: $(cat "$A/.env")"
[ "$(grep -c '^APP_' "$A/.env")" = 3 ] || fail "each key once: $(cat "$A/.env")"
STACK=symfony; : > "$A/.env.local"; apply_preview_env "$A" staging
[ "$(tr '\n' ' ' < "$A/.env.local")" = 'APP_ENV=prod APP_DEBUG=0 ' ] || fail "a public Symfony preview is prod: $(cat "$A/.env.local")"
apply_preview_env "$A" local
[ "$(tr '\n' ' ' < "$A/.env.local")" = 'APP_ENV=dev APP_DEBUG=1 ' ] || fail "a private one is dev: $(cat "$A/.env.local")"
[ "$(grep -c '^APP_' "$A/.env")" = 3 ] || fail "Symfony's .env belongs to the repository"
STACK=wordpress; : > "$A/.env"; apply_preview_env "$A" staging
[ "$(tr '\n' ' ' < "$A/.env")" = 'WP_ENV=staging WP_ENVIRONMENT_TYPE=staging WP_DEBUG=false ' ] || fail "a public WordPress preview: $(cat "$A/.env")"
STACK=laravel
ok "apply_preview_env: staging without debug, local with debug, in the words of each kind of app"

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

# ---------------------------------------------------------------- what an app is made with

for fn in valid_framework valid_public_dir composer_has wordpress_reads_dotenv wordpress_root detect_framework web_root app_stack set_app_url app_url stack_env_ready caddy_private_snippet caddy_app_snippet messenger_transports command_file; do
    def=$(extract "$fn"); [ -n "$def" ] || fail "no function $fn in studio-admin"
    eval "$def"
done
APP_ENV_PHP=/usr/local/lib/studio/app-env.php
R="$T/repos"
repo() { mkdir -p "$(dirname "$R/$1")"; printf '%s' "${2:-}" > "$R/$1"; } # PATH [CONTENT]
repo laravel/artisan; repo laravel/public/index.php
repo symfony/bin/console; repo symfony/composer.json '{"require":{"symfony/framework-bundle":"^7.4"}}'; repo symfony/public/index.php
repo symfony3/bin/console; repo symfony3/composer.json '{"require":{"symfony/symfony":"3.4.*"}}'; repo symfony3/web/app.php
repo console/bin/console; repo console/composer.json '{"require":{"symfony/console":"^7.4"}}'; repo console/htdocs/index.php
repo whole/wp-load.php; repo whole/index.php
repo content/wp-content/themes/shop/style.css
repo nested/public/wp-content/plugins/shop/shop.php
repo bedrock/config/application.php; repo bedrock/web/wp-config.php
repo flat/index.php; repo flat/composer.json '{}'
repo static/public/index.html
mkdir -p "$R/empty"

INPUT='{}'
while read -r name kind root; do
    ( fail() { admin_fail "$@"; }; app_stack "$R/$name"; [ "$STACK $WEB" = "$kind $root" ] || { printf '%s is %s from %s\n' "$name" "$STACK" "$WEB"; exit 1; } ) || fail "app_stack read $name wrong"
done <<'EOF'
laravel laravel public
symfony symfony public
symfony3 symfony web
console php htdocs
whole wordpress .
content wordpress .
nested wordpress public
bedrock wordpress web
flat php .
static php public
empty php .
EOF
( fail() { admin_fail "$@"; }; INPUT='{"framework":"php","public_dir":"wp-content/themes"}'; app_stack "$R/content"; [ "$STACK $WEB $WEB_PATH" = "php wp-content/themes $R/content/wp-content/themes" ] ) || fail "what the project says comes before what the repository looks like"
ok "app_stack: the kind of app and the folder served, read from the repository unless the project says"

ln -s "$T" "$R/flat/out"
for input in '{"framework":"rails"}' '{"public_dir":"../x"}' '{"public_dir":"/etc"}' '{"public_dir":"a b"}' '{"public_dir":"x{}"}' '{"public_dir":"nowhere"}' '{"public_dir":"out"}' '{"framework":"wordpress","db_engine":"pgsql"}'; do
    if ( fail() { admin_fail "$@"; }; INPUT=$input; app_stack "$R/flat" ) >/dev/null 2>&1; then fail "app_stack accepted $input"; fi
done
ok "app_stack refuses an unknown kind, a folder that is not there or leads out, WordPress on PostgreSQL"

address() { ( fail() { admin_fail "$@"; }; STACK=$1; set_app_url "$R/$2" https://shop.test; set_app_url "$R/$2" https://new.test; app_url "$R/$2"; tr '\n' ' ' < "$(env_file "$R/$2" "$STACK")" ) | tr '\n' ' '; }
[ "$(address laravel laravel)" = 'https://new.test APP_URL=https://new.test ' ] || fail "Laravel's address: $(address laravel laravel)"
[ "$(address symfony symfony)" = 'https://new.test DEFAULT_URI=https://new.test ' ] || fail "Symfony's address: $(address symfony symfony)"
[ "$(address wordpress whole)" = 'https://new.test WP_HOME=https://new.test WP_SITEURL=https://new.test ' ] || fail "WordPress's address: $(address wordpress whole)"
[ "$(address wordpress bedrock)" = 'https://new.test WP_HOME=https://new.test WP_SITEURL=https://new.test/wp ' ] || fail "Bedrock's address: $(address wordpress bedrock)"
if ( STACK=symfony; stack_env_ready "$R/symfony" ); then fail "settings without a database are not ready"; fi
echo 'DATABASE_URL="mysql://x"' >> "$R/symfony/.env.local"
( STACK=symfony; stack_env_ready "$R/symfony" ) || fail "Symfony's settings are ready with a DATABASE_URL"
ok "each kind of app is told its address in its own file and its own words"

# WordPress downloaded beside a repository that has only wp-content: none of its files end up in a commit
(
    eval "$(extract keep_out_of_git)"; eval "$(extract wordpress_prepare)"
    run_as() { shift 3; ( cd "$R/content" && "$@" ); }
    ensure_wp() { :; }
    wp_run() { ( cd "$R/content" && mkdir -p wp-admin wp-includes wp-content/plugins && touch index.php wp-load.php wp-login.php wp-config-sample.php xmlrpc.php license.txt readme.html wp-admin/a.php wp-includes/a.php wp-content/index.php wp-content/plugins/index.php wp-content/themes/index.php ); }
    git -C "$R/content" init -q && git -C "$R/content" add -A && git -C "$R/content" -c user.name=t -c user.email=t@t -c commit.gpgsign=false commit -qm first
    echo '<?php // by hand, and ignored' > "$R/content/wp-config.php"; echo /wp-config.php >> "$R/content/.git/info/exclude"
    STACK=wordpress; WEB=.; WEB_PATH="$R/content"
    wordpress_prepare u "$R/content" "$R/content/.env" php8.4 >/dev/null 2>&1
    [ -f "$R/content/wp-load.php" ] && [ -z "$(git -C "$R/content" status --porcelain)" ]
) || fail "the downloaded WordPress shows in git: $(git -C "$R/content" status --porcelain | tr '\n' ' ')"
ok "WordPress downloaded for a repository of wp-content alone stays out of git"

# the regular expression of a host's private paths, as Caddy will read it (path_regexp, without its flag)
private() { ( STACK=$1; WEB=$2; caddy_private_snippet shop | grep -o '(?i).*' | cut -c5- ); }
[ -z "$( STACK=laravel; WEB=public; caddy_private_snippet shop )" ] || fail "Laravel's public folder holds only what is public"
for path in /.env /.git/config /sub/.htpasswd /composer.json /vendor/autoload.php /dump.sql /backup.sql.gz /tests/ShopTest.php /docker-compose.yml /wp-content/uploads/shell.php /wp-content/debug.log; do
    grep -qiE "$(private wordpress .)" <<<"$path" || fail "$path is served from the top of a WordPress repository"
done
for path in / /index.php /wp-admin/admin.php /wp-content/themes/shop/style.css /wp-content/uploads/2026/12/photo.jpg /wp-content/plugins/x/vendor/lib/app.js /wp-json/wp/v2/posts /latest/ /sitemap.xml /robots.txt; do
    if grep -qiE "$(private wordpress .)" <<<"$path"; then fail "$path is refused on a WordPress host"; fi
done
grep -qiE "$(private symfony public)" <<<'/.env' || fail "a dotfile is served on a Symfony host"
if grep -qiE "$(private symfony public)" <<<'/bundles/admin/package.json'; then fail "a public folder serves what is in it"; fi
grep -q "STUDIO_APP $R/flat" <<<"$( STACK=php; caddy_app_snippet "$R/flat" )" || fail "a PHP app gets its settings in the environment"
[ "$( STACK=symfony; project_timezone() { echo Europe/Rome; }; caddy_app_snippet "$R/symfony" )" = '        env PHP_VALUE "date.timezone=Europe/Rome"' ] || fail "Symfony reads its own settings, and has none for the timezone"
ok "a host refuses dotfiles, code among the uploads and, from the top of a repository, what is not a page"

# ---------------------------------------------------------------- Symfony, with Partitura

for fn in write_app_env start_env run_app keep_out_of_git write_test_env test_db database_url stack_env_ready symfony_site_sync symfony_add_staging; do
    def=$(extract "$fn"); [ -n "$def" ] || fail "no function $fn in studio-admin"
    eval "$def"
done
log() { printf '%s\n' "$*" >> "$T/log"; }; : > "$T/log"
run_as() { local dir=$2; shift 3; ( cd "$dir" && "$@" ); }
sudo() { :; }; mariadb() { :; }; openssl() { echo 5ec5e7; }; TEST_DBS=(); test_db_create() { TEST_DBS+=("$1 $2"); }
command -v md5sum >/dev/null || md5sum() { md5; }
ME=$(id -un); STACK=symfony

# symfony_app NAME — the tree of a Symfony app, its .env committed
symfony_app() { SF="$T/$1"; mkdir -p "$SF/bin" "$SF/config/packages" "$SF/src"; : > "$SF/bin/console"; printf 'APP_ENV=dev\nAPP_SECRET=\nDATABASE_URL="postgresql://app"\n' > "$SF/.env"; git -C "$SF" init -q; printf '/.env.local\n' > "$SF/.gitignore"; }

symfony_app sf; cp "$SF/.env" "$T/sf.env"
( set -euo pipefail; write_app_env "$ME" "$SF" https://shop.test local mariadb ws_shop pw ws_shop_ ) || fail "write_app_env stopped on a Symfony app"
cmp -s "$SF/.env" "$T/sf.env" || fail "the committed .env was written: $(cat "$SF/.env")"
for line in APP_ENV=dev APP_DEBUG=1 APP_SECRET=5ec5e7 DEFAULT_URI=https://shop.test PARTITURA_AGENT=false 'DATABASE_URL="mysql://ws_shop:pw@127.0.0.1:3306/ws_shop?serverVersion=10.11.2-MariaDB&charset=utf8mb4"'; do
    grep -qxF -- "$line" "$SF/.env.local" || fail "no $line in $(cat "$SF/.env.local")"
done
[ ! -e "$SF/.env.dev.local" ] || fail "nothing is committed for dev: .env.local is enough"
grep -qxF '/.env.*.local' "$SF/.git/info/exclude" || fail "the settings of one environment stay out of git too"
openssl() { echo another; }; set_env "$SF/.env.local" DATABASE_URL '"old"'
write_app_env "$ME" "$SF" https://moved.test staging pgsql prj_shop pw prj_shop_
{ grep -qx APP_ENV=prod "$SF/.env.local" && grep -qx APP_DEBUG=0 "$SF/.env.local" && grep -qx APP_SECRET=5ec5e7 "$SF/.env.local" && grep -qF 'postgresql://prj_shop:pw@127.0.0.1:5432/prj_shop?serverVersion=16&' "$SF/.env.local"; } || fail "a site: $(cat "$SF/.env.local")"
[ "$(grep -c . "$SF/.env.local")" = "$(cut -d= -f1 "$SF/.env.local" | sort -u | grep -c .)" ] || fail "each key once: $(cat "$SF/.env.local")"
ok "write_app_env: a Symfony app's settings in .env.local, the committed .env as it was, the secret kept"

# the repository commits a DATABASE_URL for dev, which wins over .env.local
symfony_app committed; printf '# docker\nDATABASE_URL="mysql://root@database/app"\nexport APP_SECRET=abc\nMAILER_DSN=smtp://mailer\n' > "$SF/.env.dev"; cp "$SF/.env.dev" "$T/sf.env.dev"
write_app_env "$ME" "$SF" https://shop.test local mariadb ws_shop pw ws_shop_
{ grep -qF 'mysql://ws_shop:pw@' "$SF/.env.dev.local" && grep -q '^APP_SECRET=' "$SF/.env.dev.local" && [ "$(grep -c . "$SF/.env.dev.local")" = 2 ]; } || fail "the keys committed for dev, and those alone: $(cat "$SF/.env.dev.local")"
cmp -s "$SF/.env.dev" "$T/sf.env.dev" || fail "the committed .env.dev was written"
mode=$(stat -c %a "$SF/.env.dev.local" 2>/dev/null || stat -f %Lp "$SF/.env.dev.local")
[ "$mode" = 600 ] || fail ".env.dev.local is $mode, not 600"
# root writes it: left root's, the app could not read it and would not start
( chown() { echo "$*" > "$T/owner"; }; own_as_app "$SF" "$SF/.env.dev.local" )
[ "$(cat "$T/owner")" = "--reference=$SF $SF/.env.dev.local" ] || fail "the settings belong to the app's user: $(cat "$T/owner")"
# a sandbox: the workspace's .env.dev.local copied, on a branch that commits no .env.dev any more
rm "$SF/.env.dev"; write_app_env "$ME" "$SF" https://sandbox.test local mariadb sb_7_shop pw sb_7_
{ grep -qF 'mysql://sb_7_shop:pw@' "$SF/.env.dev.local" && [ "$(grep -c . "$SF/.env.dev.local")" = 2 ]; } || fail "a sandbox on the workspace's database: $(cat "$SF/.env.dev.local")"
ok "symfony_env_sync: a key committed in .env.dev, or left in .env.dev.local, is Studio's in .env.dev.local"

# this runs as root: a link in place of a file of the machine's is never written through
symfony_app linked; printf 'SECRET=1\n' > "$T/elsewhere"; printf 'DATABASE_URL=x\n' > "$SF/.env.dev"
for f in .env.dev.local .env.test.local; do ln -s "$T/elsewhere" "$SF/$f"; done
write_app_env "$ME" "$SF" https://shop.test local mariadb ws_shop pw ws_shop_
for f in .env.dev.local .env.test.local; do { [ -f "$SF/$f" ] && [ ! -L "$SF/$f" ]; } || fail "$f is still a link"; done
rm "$SF/.env.local"; ln -s "$T/elsewhere" "$SF/.env.local"
if ( fail() { admin_fail "$@"; }; write_app_env "$ME" "$SF" https://shop.test local mariadb ws_shop pw ws_shop_ ) >/dev/null 2>&1; then fail "a linked .env.local was accepted"; fi
[ "$(cat "$T/elsewhere")" = 'SECRET=1' ] || fail "a link was written through: $(cat "$T/elsewhere")"
ok "a linked .env.local is refused, a linked .env.dev.local or .env.test.local replaced: none is followed"

t=$(test_db ws_shop); SF="$T/committed"; TEST_DBS=()
{ [[ "$t" =~ ^tst_[0-9a-f]{16}$ ]] && [ "$t" != "$(test_db ws_shop2)" ]; } || fail "test_db answered $t"
write_app_env "$ME" "$SF" https://shop.test local mariadb ws_shop pw ws_shop_
{ [ "${TEST_DBS[*]}" = 'mariadb ws_shop' ] && grep -qF "mysql://ws_shop:pw@127.0.0.1:3306/$t?" "$SF/.env.test.local"; } || fail "the tests' database: $(cat "$SF/.env.test.local")"
TEST_DBS=(); symfony_app site; write_app_env "$ME" "$SF" https://shop.test staging mariadb prj_shop pw prj_shop_
{ [ "${#TEST_DBS[@]}" = 0 ] && [ ! -e "$SF/.env.test.local" ]; } || fail "nobody runs the tests on the site"
ok "write_test_env: a Symfony app's tests get a database of their own, in workspaces and sandboxes"

symfony_app env-none
[ "$(symfony_site_env "$SF")" = prod ] || fail "no staging in the repository: prod"
printf 'when@dev:\n    x: 1\n# when@staging: not yet\n' > "$SF/config/packages/x.yaml"
[ "$(symfony_site_env "$SF")" = prod ] || fail "a comment is not an environment"
printf "<?php\nreturn [\n    A::class => ['all' => true],\n    P::class => ['dev' => true, 'staging' => true],\n];\n" > "$SF/config/bundles.php"
[ "$(symfony_site_env "$SF")" = staging ] || fail "a bundle on for staging is one"
printf "<?php\nclass Kernel { function getAllowedEnvs(): array { return ['prod', 'dev', 'test']; } }\n" > "$SF/src/Kernel.php"
[ "$(symfony_site_env "$SF")" = prod ] || fail "an environment the kernel refuses would not boot"
sed -i "s/'test'/'test', 'staging'/" "$SF/src/Kernel.php"
[ "$(symfony_site_env "$SF")" = staging ] || fail "and the kernel lets it in"
ok "symfony_site_env: staging where the repository has that environment and the kernel allows it, else prod"

# a deploy brings the staging environment: the settings and the host follow, once
P_APP=$SF; P_SITE="$T/caddy/site.caddy"; RELOADS=0
printf 'handle @shop {\n        env APP_ENV prod\n}\n' > "$P_SITE"; printf 'APP_ENV=prod\nDATABASE_URL="x"\n' > "$SF/.env.local"
symfony_site_sync; symfony_site_sync
{ grep -qx APP_ENV=staging "$SF/.env.local" && grep -qx '        env APP_ENV staging' "$P_SITE" && [ "$RELOADS" = 1 ]; } || fail "the site follows the repository: $(cat "$SF/.env.local" "$P_SITE") ($RELOADS reloads)"
printf 'APP_ENV=demo\n' > "$SF/.env.local"; symfony_site_sync
grep -qx APP_ENV=demo "$SF/.env.local" || fail "an environment chosen by hand stays"
ok "symfony_site_sync: the site changes environment with its repository, never one chosen by hand"

symfony_app fresh
printf "<?php\nreturn [\n    A::class => ['all' => true],\n    Partitura\\\\PartituraBundle::class => ['dev' => true, 'test' => true],\n];\n" > "$SF/config/bundles.php"
printf "<?php\nclass Kernel { function getAllowedEnvs(): array { return ['prod', 'dev', 'test']; } }\n" > "$SF/src/Kernel.php"
printf 'monolog:\n' > "$SF/config/packages/monolog.yaml"
( set -euo pipefail; symfony_add_staging "$SF" ) || fail "symfony_add_staging stopped"
[ "$(symfony_site_env "$SF")" = staging ] || fail "a new project has a staging environment: $(cat "$SF/config/bundles.php" "$SF/src/Kernel.php")"
grep -q "PartituraBundle::class => \['dev' => true, 'test' => true, 'staging' => true\]" "$SF/config/bundles.php" || fail "Partitura is on in staging: $(cat "$SF/config/bundles.php")"
grep -q 'type: rotating_file' "$SF/config/packages/staging.yaml" || fail "staging has no log"
ok "symfony_add_staging: a new project's staging, where Partitura's dashboard is served, with its log"

mkdir -p "$SF/vendor/symfony/messenger"; APP_RUN=app-run; php_dir() { echo /php; }
RECEIVERS='{"definitions":{"a":{"tags":[{"name":"messenger.receiver","parameters":{"alias":"async"}}]},"b":{"tags":[{"name":"messenger.receiver","parameters":{"alias":"failed"}},{"name":"other","parameters":{"alias":"mail"}}]},"c":{"tags":[{"name":"messenger.receiver","parameters":{"alias":"scheduler_default"}}]},"d":{"tags":[{"name":"messenger.receiver","parameters":{"alias":"scheduler_Bad Name"}}]}}}'
run_as() { printf '%s' "$RECEIVERS"; }; : > "$T/log"
[ "$(messenger_transports u "$SF" 8.6 default 0)" = async ] || fail "default is async, as Symfony calls it"
[ "$(messenger_transports u "$SF" 8.6 default,mail,failed 1)" = 'async failed scheduler_default' ] || fail "the transports the app has, and its schedules"
{ grep -q 'no Messenger transport named mail' "$T/log" && grep -q 'the schedule Bad Name' "$T/log"; } || fail "what is left out is said: $(cat "$T/log")"
[ -z "$(messenger_transports u "$SF" 8.6 '' 0)" ] || fail "no queue, no schedule: no worker"
[ -z "$(messenger_transports u "$R/flat" 8.6 default 1)" ] || fail "no Messenger, no workers"
RECEIVERS='not json'; [ -z "$( ( set -euo pipefail; messenger_transports u "$SF" 8.6 default 1 ) )" ] || fail "an app that does not start has no workers"
ok "messenger_transports: a worker for each transport and each schedule the app has, no others"
unset -f sudo mariadb openssl run_as php_dir test_db_create
log() { :; }; STACK=laravel

ETC="$T/etc-commands"; chown() { :; }
( INPUT='{"schedule_command":"php cron.php\nphp \"other $X\".php"}'; command_file prj-shop schedule prj-shop ) || fail "command_file wrote nothing"
[ "$(cat "$ETC/commands/prj-shop.schedule")" = $'php cron.php\nphp "other $X".php' ] || fail "a command arrives as typed: $(cat "$ETC/commands/prj-shop.schedule")"
if ( INPUT='{"schedule_command":""}'; command_file prj-shop schedule prj-shop ); then fail "an empty command is no command"; fi
[ ! -e "$ETC/commands/prj-shop.schedule" ] || fail "a command taken away is still there"
unset -f chown
ok "command_file: a project's own command as typed, gone when emptied"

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

# ---------------------------------------------------------------- the domain, from the System page

for fn in domain_task_running valid_domain_task domain_state domain_task_why domain_settle domain_run_ended cmd_domain_run; do
    def=$(extract "$fn"); [ -n "$def" ] || fail "no function $fn in studio-admin"
    eval "$def"
done
DOMAIN_UNIT=studio-domain-task; DOMAIN_DIR="$T/domain"; STUDIO_DOMAIN_BIN="$T/studio-domain"

for t in "change agency.test" "renew shop.dev.example.test" "dashboard panel.agency.test" "dashboard default"; do
    # shellcheck disable=SC2086
    ( fail() { admin_fail "$@"; }; valid_domain_task $t ) >/dev/null || fail "valid_domain_task refused: $t"
done
for t in "change default" "renew default" "change --skip-dns" "dashboard --default" "dashboard Panel.Agency.test" "renew shop;id" "prune agency.test" "status x.test" "change localhost"; do
    # shellcheck disable=SC2086
    if ( fail() { admin_fail "$@"; }; valid_domain_task $t ) >/dev/null 2>&1; then fail "valid_domain_task accepted: $t"; fi
done
if ( fail() { admin_fail "$@"; }; valid_domain_task change 'a.test b.test' ) >/dev/null 2>&1; then fail "valid_domain_task accepted two hosts as one"; fi
ok "a domain task is change <domain>, dashboard <host>|default or renew <host>, and nothing else"

domain_state change agency.test running
[ "$(jq -c '[.action, .target, .status, .message, .finished_at]' "$DOMAIN_DIR/state.json")" = '["change","agency.test","running",null,null]' ] || fail "domain_state running: $(cat "$DOMAIN_DIR/state.json")"
[ "$(stat -c %a "$DOMAIN_DIR/state.json" 2>/dev/null || stat -f %Lp "$DOMAIN_DIR/state.json")" = 644 ] || fail "Studio must be able to read the state"
started=$(jq -r .started_at "$DOMAIN_DIR/state.json")
jq --arg t 2026-01-01T00:00:00Z '.started_at = $t' "$DOMAIN_DIR/state.json" > "$T/s" && cat "$T/s" > "$DOMAIN_DIR/state.json"
domain_state change agency.test failed "the new Caddyfile did not validate"
[ "$(jq -c '[.status, .message, .started_at]' "$DOMAIN_DIR/state.json")" = '["failed","the new Caddyfile did not validate","2026-01-01T00:00:00Z"]' ] || fail "the start time stays while the task runs: $(cat "$DOMAIN_DIR/state.json")"
[ "$(jq -r '.finished_at' "$DOMAIN_DIR/state.json")" != null ] || fail "a task that ended has no end"
domain_state renew shop.dev.example.test running
[ "$(jq -r '.started_at' "$DOMAIN_DIR/state.json")" != 2026-01-01T00:00:00Z ] || fail "another task took the start time of the one before"
ok "domain_state: what the page reads of the task, readable by Studio (started $started)"

printf '\033[1;36m==> DNS of agency.test\033[0m\n    \033[1;33m! *.agency.test → nothing\033[0m\n\033[1;31mERROR: create the record, wait for it, run this again\033[0m\n\n' > "$T/log"
[ "$(domain_task_why "$T/log" 1 change)" = "create the record, wait for it, run this again" ] || fail "why, from an ERROR: $(domain_task_why "$T/log" 1 change)"
printf 'ERROR: the new Caddyfile did not validate\n\033[1;33m    ! the domain change stopped halfway (exit 1): putting dev.example.test back\033[0m\n\033[1;33m    ! Studio is on dev.example.test again\033[0m\n' > "$T/log"
[ "$(domain_task_why "$T/log" 1 change)" = "the new Caddyfile did not validate" ] || fail "why, with the rollback after it: $(domain_task_why "$T/log" 1 change)"
printf '==> Services\n    ! Caddy did not restart\n' > "$T/log"
[ "$(domain_task_why "$T/log" 3 renew)" = "Caddy did not restart" ] || fail "why, from the last line: $(domain_task_why "$T/log" 3 renew)"
: > "$T/log"
[ "$(domain_task_why "$T/log" 7 renew)" = "studio-domain renew stopped (exit 7)" ] || fail "why, with nothing said: $(domain_task_why "$T/log" 7 renew)"
ok "domain_task_why: studio-domain's own error, else its last word, without a terminal's colours"

# studio-domain stands in: it says what it was asked and ends as FAKE_RC says
printf '#!/usr/bin/env bash\nprintf "asked: %%s\\n" "$*"\n[ "${FAKE_RC:-0}" = 0 ] || { printf "\\033[1;31mERROR: the record does not point here\\033[0m\\n" >&2; exit "$FAKE_RC"; }\nprintf "\\033[1;32m  Studio is on https://studio.agency.test\\033[0m\\n"\n' > "$STUDIO_DOMAIN_BIN"
chmod +x "$STUDIO_DOMAIN_BIN"
rm -rf "$DOMAIN_DIR"
( fail() { admin_fail "$@"; }; cmd_domain_run change agency.test ) >/dev/null || fail "domain-run change failed"
grep -qx 'asked: change agency.test --yes' "$DOMAIN_DIR/task.log" || fail "what studio-domain was asked: $(cat "$DOMAIN_DIR/task.log")"
[ "$(jq -c '[.action, .target, .status, .message]' "$DOMAIN_DIR/state.json")" = '["change","agency.test","ok",null]' ] || fail "the state of a change that went through: $(cat "$DOMAIN_DIR/state.json")"
[ "$(stat -c %a "$DOMAIN_DIR/task.log" 2>/dev/null || stat -f %Lp "$DOMAIN_DIR/task.log")" = 644 ] || fail "Studio must be able to read the task's log"
( fail() { admin_fail "$@"; }; cmd_domain_run dashboard default ) >/dev/null || fail "domain-run dashboard default failed"
grep -qx 'asked: dashboard --default --yes' "$DOMAIN_DIR/task.log" || fail "back to studio.<domain> is --default: $(cat "$DOMAIN_DIR/task.log")"
( fail() { admin_fail "$@"; }; FAKE_RC=1 cmd_domain_run renew shop.dev.example.test ) >/dev/null || fail "a studio-domain that fails must not fail the unit's own run"
[ "$(jq -c '[.action, .target, .status, .message]' "$DOMAIN_DIR/state.json")" = '["renew","shop.dev.example.test","failed","the record does not point here"]' ] || fail "the state of a task that failed: $(cat "$DOMAIN_DIR/state.json")"
if ( fail() { admin_fail "$@"; }; cmd_domain_run prune agency.test ) >/dev/null 2>&1; then fail "domain-run ran a task that is not the page's"; fi
[ "$(jq -r '.status' "$DOMAIN_DIR/state.json")" = failed ] || fail "a refused task changed the state: $(cat "$DOMAIN_DIR/state.json")"
ok "domain-run: studio-domain with --yes, its output as the log, ok or failed with the reason"

# a state left on "running" by a server that restarted in the middle
domain_state change agency.test running
domain_task_running() { return 0; }
DOMAIN_SETTLE_AFTER=0 domain_settle
[ "$(jq -r .status "$DOMAIN_DIR/state.json")" = running ] || fail "a task whose unit runs was settled"
domain_task_running() { return 1; }
DOMAIN_SETTLE_AFTER=3600 domain_settle
[ "$(jq -r .status "$DOMAIN_DIR/state.json")" = running ] || fail "a task that is just starting was settled"
DOMAIN_SETTLE_AFTER=0 domain_settle
[ "$(jq -r .status "$DOMAIN_DIR/state.json")" = failed ] && jq -r .message "$DOMAIN_DIR/state.json" | grep -q 'stopped before the end' || fail "a task with no unit behind it stays running: $(cat "$DOMAIN_DIR/state.json")"
ok "domain_settle: a task with no unit behind it is said to have stopped"

# ---------------------------------------------------------------- a creation tried again

# The first attempt left its clone and stopped on an error of the repository; the push that corrects it must
# be what the second one builds.
for fn in git_https_with_user fetch_branch site_checkout workspace_checkout remote_head; do
    def=$(extract "$fn"); [ -n "$def" ] || fail "no function $fn in studio-admin"
    eval "$def"
done
(
    set -euo pipefail
    export GIT_CONFIG_GLOBAL=/dev/null GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@example.test GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@example.test
    INPUT='{}'; run_as() { local dir=$2; shift 3; ( cd "$dir" && "$@" ); }
    G="$T/again"; mkdir -p "$G"; git init -q --bare -b develop "$G/shop.git"
    git clone -q "$G/shop.git" "$G/dev" 2>/dev/null
    push() { printf '%s\n' "$2" > "$G/dev/$1"; git -C "$G/dev" add -A; git -C "$G/dev" commit -qm "$2"; git -C "$G/dev" push -q origin HEAD:develop; }
    [ -z "$(remote_head u "$T" e "$G/shop.git" develop)" ] || fail "an empty repository has no branch"
    push composer.json broken
    [ "$(remote_head u "$T" e "$G/shop.git" develop)" = "$(git -C "$G/dev" rev-parse HEAD)" ] || fail "remote_head is not the branch's commit"
    P_USER=u; P_ENV=e; P_APP="$G/site"; W_USER=u; W_ENV=e; W_DIR="$G/ws"
    for d in site ws mine; do git clone -q -b develop "$G/shop.git" "$G/$d"; done
    echo half > "$G/site/composer.json"; echo kept > "$G/site/.env"
    push composer.json corrected

    site_checkout "$G/shop.git" develop
    [ "$(cat "$G/site/composer.json")" = corrected ] || fail "a second creation still builds the old clone"
    [ "$(cat "$G/site/.env")" = kept ] || fail "the site's settings went with the update"
    workspace_checkout "$G/shop.git" develop || fail "a workspace nobody has worked in was not updated"
    [ "$(cat "$G/ws/composer.json")" = corrected ] || fail "a second workspace still builds the old clone"

    W_DIR="$G/mine"; echo work > "$G/mine/work.txt"; git -C "$G/mine" add -A; git -C "$G/mine" commit -qm work; was=$(git -C "$G/mine" rev-parse HEAD)
    if workspace_checkout "$G/shop.git" develop; then fail "a clone with commits of its own was taken for updated"; fi
    [ "$(git -C "$G/mine" rev-parse HEAD)" = "$was" ] || fail "a person's commits were moved"
    out=$( fail() { admin_fail "$@"; }; site_checkout "$G/shop.git" gone ) && fail "a branch that is not there was fetched"
    grep -q 'git fetch of gone failed' <<< "$out" || fail "why, for a branch that is not there: $out"
) || exit 1
ok "a creation tried again builds what the repository has now; a person's commits stay"

# what a migration that fails leaves to say: the line with the reason, without colours
def=$(extract migrate_run); [ -n "$def" ] || fail "no function migrate_run in studio-admin"; eval "$def"
broken() { printf '\n   INFO  Running migrations.\n\n  2026_01_01_000000_add_error_to_orders .......... 3.20ms FAIL\n\n   \033[41;1m Illuminate\\Database\\QueryException \033[0m\n\n  SQLSTATE[42S01]: Base table or view already exists: 1050 Table "orders" already exists\n\n  at vendor/x.php:10\n'; return 1; }
if migrate_run broken 2> "$T/migrate.log"; then fail "migrations that fail were taken for done"; fi
[ "$MIGRATE_WHY" = 'SQLSTATE[42S01]: Base table or view already exists: 1050 Table "orders" already exists' ] || fail "why the migrations failed: $MIGRATE_WHY"
grep -q 'at vendor/x.php:10' "$T/migrate.log" || fail "the whole output is not in the log"
migrate_run true || fail "migrations that went through"
[ -z "$MIGRATE_WHY" ] || fail "a reason was left behind: $MIGRATE_WHY"
silent() { return 1; }
if migrate_run silent 2>/dev/null; then fail "a silent failure was taken for done"; fi
[ -z "$MIGRATE_WHY" ] || fail "a reason out of nothing: $MIGRATE_WHY"
ok "migrate_run: a failure is said with its reason, the rest is in the log"

printf '\nall studio-admin tests passed\n'
