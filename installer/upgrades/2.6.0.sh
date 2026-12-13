#!/usr/bin/env bash
# 2.6.0
#   - Two more agents: Codex (a ChatGPT subscription or an OpenAI API key) and the Local model
#     (open models on this server, Administration → Local inference). The workspace bridges
#     drive them, and the root helper signs people in to Codex: restart the bridges once so
#     that each runs the new code. The system step has already installed Codex's command line
#     and bubblewrap, which its sandbox is made of.
set -euo pipefail

case "${1:-}" in
    before) ;;
    after) systemctl try-restart 'studio-bridge-*' >/dev/null 2>&1 || true ;;
esac
