#!/usr/bin/env bash
# 2.7.0: the workspace bridges learnt to stop a turn without ending its session, to take a message
# while they work and to keep attachments. Studio asks them for it from now on: restart them on the
# new code, once. The system step has already installed WP-CLI and what runs a WordPress or plain PHP app.
set -euo pipefail
case "${1:-}" in
    before) ;;
    after) systemctl try-restart 'studio-bridge-*' >/dev/null 2>&1 || true ;;
esac
