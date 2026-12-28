#!/usr/bin/env bash
#
# installer/install.sh is always the script of main, and the Studio it installs is the newest
# release: what its wizard offers has to follow the release, not the script. The script as a
# whole only shows itself on a real server; these are the parts of it that decide, cut out of
# the file itself and run on stand-ins (a repository with the tags of the case, an answer, an
# artisan that ends as the case says).
#
#   bash tests/installer/install.test.sh
#
set -euo pipefail
HERE=$(cd "$(dirname "$0")" && pwd)
SCRIPT="$HERE/../../installer/install.sh"
T=$(mktemp -d "${TMPDIR:-/tmp}/studio-install-test.XXXXXX")
trap 'rm -rf "$T"' EXIT

fail() { printf '\033[31mFAIL\033[0m %s\n' "$*"; exit 1; }
ok() { printf '\033[32mok\033[0m   %s\n' "$*"; }

# part FROM TO -> the lines of install.sh from the one that starts with FROM to the one before
# the next that starts with TO (to the end of the file when TO is empty)
part() {
    local out
    out=$(awk -v a="$1" -v b="$2" 'on && b != "" && index($0, b) == 1 { exit } index($0, a) == 1 { on = 1 } on' "$SCRIPT")
    [ -n "$out" ] || fail "install.sh has no line starting with: $1 (the installer changed: follow it here)"
    printf '%s\n' "$out"
}
HELPERS=$(part '# ---------------------------------------------------------------- helpers ---' '# ---------------------------------------------------------------- preflight --')
BUILD=$(part '# The build: always the newest published release' '# ---------------------------------------------------------------- wizard -----')
HOST=$(part 'say "4/6 · The git provider"' 'say "6/6 · Local inference')
WIZARD=$(part 'say "6/6 · Local inference' 'credentials_banner')
FINISH=$(part '# Local inference, when the wizard was answered yes' '')

# installer -> what install.sh prints from its sixth question to its last line. The case is in
# the environment: TAGS (the repository's tags), CHANNEL, INFERENCE (STUDIO_INFERENCE), ANSWER
# (y or n at the question), RAM_GB (the server's memory), ARTISAN (how studio:inference ends).
# The variables below are read by the parts of install.sh that eval runs.
# shellcheck disable=SC2034
installer() {
    (
        set -Eeuo pipefail
        STUDIO_REPO=stand-in; STUDIO_REF=""; STUDIO_CHANNEL=${CHANNEL:-stable}; STUDIO_INFERENCE=${INFERENCE:-}
        STUDIO_HOME=$T/studio; STUDIO_PHP=8.6; RELEASE_NAME=the-build
        DOMAIN=dev.example.com; SERVER_IP=203.0.113.10; ADMIN_NAME=Ada; ADMIN_EMAIL=ada@example.com; ADMIN_PASSWORD=secret
        GIT_LABEL=GitHub; API_BASE=""; GIT_LOGIN=""
        eval "$HELPERS"
        git() {
            [ "$1" = ls-remote ] || return 1
            case "$*" in
                *refs/heads/main*) printf 'abc1234def\trefs/heads/main\n' ;;
                *) for t in ${TAGS:-}; do printf 'abc1234def\trefs/tags/%s\n' "$t"; done ;;
            esac
        }
        awk() { case "$*" in */proc/meminfo*) printf '%s' "${RAM_GB:-16}" ;; *) command awk "$@" ;; esac; }
        confirm_no() { echo "ASKED: $1"; [ "${ANSWER:-n}" = y ]; }
        credentials_banner() { :; }
        as_studio() { echo "RAN: ${*:2}"; return "${ARTISAN:-0}"; }
        eval "$BUILD"
        eval "$WIZARD"
        eval "$FINISH"
    ) 2>&1
}
has() { grep -qF -- "$2" <<<"$1"; }

# git_host ANSWER... -> what the fourth and the fifth question print and leave, answered in order.
# KNOWN is the token the git host accepts; the release is in TAGS as above.
# shellcheck disable=SC2034,SC2329
git_host() {
    (
        set -Eeuo pipefail
        STUDIO_REPO=stand-in; STUDIO_REF=""; STUDIO_CHANNEL=stable; STUDIO_INFERENCE=no
        eval "$HELPERS"
        git() { [ "$1" = ls-remote ] || return 1; for t in ${TAGS:-}; do printf 'abc1234def\trefs/tags/%s\n' "$t"; done; }
        answers=("$@")
        next() { [ ${#answers[@]} -gt 0 ] || { echo "NO MORE ANSWERS"; exit 9; }; printf -v "$1" '%s' "${answers[0]}"; answers=("${answers[@]:1}"); }
        ask() { echo "ASKED: $2"; next "$1"; }
        ask_secret() { echo "ASKED: $2"; next "$1"; }
        curl() { echo "CURL: ${!#}" >&2; [[ "$*" == *"Bearer ${KNOWN:-none}"* ]] && printf '%s' '{"data":{"name":"Ada","email":"ada@example.com"}}' || return 22; }
        eval "$BUILD"
        eval "$HOST"
        echo "LEFT: provider=$GIT_PROVIDER url=$GIT_URL login=$GIT_LOGIN"
    ) 2>&1
}

# Hub is a choice from 2.7.0 on, always with an address, and its token is tried on its API
out=$(TAGS="v2.7.0" KNOWN=hub_pat_good git_host 5 hub.example.com https://hub.example.com/ hub_pat_bad hub_pat_good)
has "$out" "5) Hub" || fail "the fourth question does not offer Hub: $out"
has "$out" "an https:// address, like https://hub.example.com" || fail "an address without https:// was taken: $out"
has "$out" "the level Git and API" || fail "the fifth question does not say which token Hub wants: $out"
has "$out" "Hub did not accept that token" || fail "a token Hub refuses was taken: $out"
has "$out" "LEFT: provider=hub url=https://hub.example.com login=ada@example.com" || fail "the answers for Hub are not what Studio's .env needs: $out"
ok "Hub is offered from 2.7.0 on, with its address and a token tried there"

out=$(TAGS="v2.5.0 v2.6.0" git_host 5 1 "")
has "$out" "5) Hub" && fail "a release that does not know Hub offers it: $out"
has "$out" "1, 2, 3 or 4" || fail "5 was taken on a release that does not know Hub: $out"
has "$out" "LEFT: provider=github url= login=" || fail "GitHub after a wrong choice: $out"
ok "a release older than 2.7.0 does not offer Hub"

# The newest release is older than local inference: the case of 2.5.0 with the installer of 2.6.0,
# which asked, then ran a command the release did not have.
out=$(TAGS="v2.4.17 v2.5.0" ANSWER=y installer)
has "$out" "ASKED:" && fail "a release without local inference was asked about it: $out"
has "$out" "RAN:" && fail "studio:inference was run on a release that has no such command: $out"
has "$out" "this installs v2.5.0" || fail "the sixth step does not say which release has it: $out"
has "$out" "Local models:  from Studio 2.6.0 on" || fail "the summary still offers Administration → Local inference: $out"
has "$out" "are downloading" && fail "the closing notes speak of a download: $out"
has "$out" "Claude Code and Cursor, installed" || fail "the summary names an agent 2.5.0 does not install: $out"
has "$out" "(Claude or Cursor:" || fail "the closing notes name an agent 2.5.0 does not install: $out"
ok "a release older than 2.6.0 is not asked about local inference, and nothing is run"

out=$(TAGS="v2.5.0" INFERENCE=yes installer)
has "$out" "STUDIO_INFERENCE=yes is set aside" || fail "STUDIO_INFERENCE=yes on 2.5.0 is not said to be set aside: $out"
has "$out" "RAN:" && fail "STUDIO_INFERENCE=yes ran studio:inference on 2.5.0: $out"
ok "STUDIO_INFERENCE=yes beforehand is set aside there, and said"

out=$(TAGS="v2.5.0 v2.6.0" ANSWER=y installer)
has "$out" "ASKED: Install it now" || fail "2.6.0 was not asked: $out"
has "$out" "RAN: $T/studio/current/artisan studio:inference install --model=recommended" || fail "2.6.0, answered yes, did not install it: $out"
has "$out" "are downloading" || fail "the closing notes do not follow the download: $out"
has "$out" "Claude Code, Cursor and Codex, installed" && has "$out" "(Claude, Cursor or Codex:" || fail "2.6.0 installs Codex too: $out"
ok "from 2.6.0 on the question is asked, and yes installs it"

out=$(TAGS="v2.6.0 v2.10.0" ANSWER=n installer)
has "$out" "the newest release" && has "$out" "v2.10.0" || fail "2.10.0 is newer than 2.6.0: $out"
has "$out" "ASKED:" || fail "2.10.0 was taken for older than 2.6.0: $out"
has "$out" "RAN:" && fail "answered no, and installed: $out"
has "$out" "Local models:  not now" || fail "the summary of a no: $out"
ok "versions compare as versions (2.10.0 has what 2.6.0 brought), and no stays no"

out=$(TAGS="v2.5.0" CHANNEL=beta ANSWER=y installer)
has "$out" "ASKED:" && has "$out" "RAN:" || fail "the beta channel installs main, which has it: $out"
out=$(TAGS="" ANSWER=y installer)
has "$out" "no release of Studio is published yet" && has "$out" "ASKED:" || fail "no release means main, which has it: $out"
ok "main (the beta channel, or no release yet) has everything the script offers"

out=$(TAGS="v2.6.0" RAM_GB=4 ANSWER=y installer)
has "$out" "Too little memory" || fail "4 GB and no GPU: $out"
has "$out" "ASKED:" && fail "a server too small was asked: $out"
ok "a server too small for a model is still not asked"

out=$(TAGS="v2.6.0" ANSWER=y ARTISAN=1 installer)
has "$out" "local inference could not be started" || fail "a start that failed is not said: $out"
has "$out" "are downloading" && fail "a start that failed is announced as a download in progress: $out"
ok "a start that fails is said, and the closing notes do not announce a download"
