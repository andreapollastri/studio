#!/usr/bin/env bash
# 2.6.0
#   - Two more agents: Codex (a ChatGPT subscription or an OpenAI API key) and the Local model
#     (open models on this server, Administration → Local inference). The workspace bridges
#     drive them, and the root helper signs people in to Codex: restart the bridges once so
#     that each runs the new code. The system step has already installed Codex's command line
#     and bubblewrap, which its sandbox is made of.
#   - A model server elsewhere (Administration → Local inference): the bridges hand its token
#     to the local agent, and say whose refusal a 401 is. A server already on a 2.6.0 build of
#     main restarted its bridges before that code existed and kept running the old one: a turn
#     on the Local model reached the model server with no token, and its 401 came back as
#     "Codex is not signed in". This note changes the script, so the updater runs it again on
#     those servers and their bridges restart on the new code.
#   - The bridges watch the local agent's model server while a turn waits for it: a model that
#     does not get into memory is said in the chat, then ends the turn. New code in the bridges
#     again, so this note changes the script again and they restart once more.
#   - Symfony projects with Partitura: the bridges read the skills in .partitura/skills, know
#     bin/console and bin/phpunit, and give a sandbox its .env.local. New code in the bridges
#     again, so this note changes the script again and they restart once more.
set -euo pipefail

case "${1:-}" in
    before) ;;
    after) systemctl try-restart 'studio-bridge-*' >/dev/null 2>&1 || true ;;
esac
