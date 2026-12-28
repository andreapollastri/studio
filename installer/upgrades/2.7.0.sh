#!/usr/bin/env bash
# 2.7.0: the workspace bridges learnt to stop a turn without ending its session, to take a message
# while they work and to keep attachments. Studio asks them for it from now on: restart them on the
# new code, once. The system step has already installed WP-CLI and what runs a WordPress or plain PHP app.
#   - Symfony projects with Partitura and repositories on a Hub: the bridges read the skills in
#     .partitura/skills, know bin/console and bin/phpunit, and give a sandbox its .env.local. A server
#     already on a 2.7.0 build of main restarted its bridges before that code existed: this note changes
#     the script, so the updater runs it again there and they restart once more.
set -euo pipefail
case "${1:-}" in
    before) ;;
    after) systemctl try-restart 'studio-bridge-*' >/dev/null 2>&1 || true ;;
esac
