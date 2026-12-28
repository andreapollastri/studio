# Studio bridge

A small Node service that runs **inside** a workspace and drives the agents' command lines for Studio:
Claude Code, Cursor, Codex, and Codex's harness on the server's own models (the Local model).

- Starts `claude -p --output-format stream-json --input-format stream-json --permission-prompt-tool stdio …`
  once per conversation and keeps its stdin open; the next turn is one more line.
- Normalises the CLI's stream into a handful of events (`init`, `text_delta`, `text`, `thinking`,
  `tool_use`, `tool_result`, `permission_request`, `permission_resolved`, `result`, `status`,
  `error`, `raw`) and posts them to Studio in small batches.
- Holds a permission question (`control_request` / `can_use_tool`) until Studio answers it.
- Releases the process after an idle period; the next turn starts a new one with `--resume`.
- Exposes the repository's custom skills (`.larapilot/skills` or `.partitura/skills`, `.claude/skills`) and the git state.

- **Codex and the Local model** (`src/codex.js`): one `codex exec --json` per turn, the prompt on its stdin,
  `resume <thread>` for the turns after the first. Its JSONL items become the same events (commands as `Bash`,
  patches as `Edit`/`Write`, MCP calls, web searches, the plan); there are no text deltas and no permission
  questions, so the conversation's mode picks the CLI's sandbox: `plan` and `default` read-only, `acceptEdits`
  workspace-write (network on, package caches writable), `auto` no sandbox. Every turn runs on a profile the
  bridge writes into the account's folder (`$CODEX_HOME/studio-<key>.config.toml`, removed when the session
  closes): approvals never asked, the repository's `.mcp.json` servers, Studio's MCP servers and browser.
  The Local model's profile adds a model provider at the server's Ollama (`inference.url`, the Responses API)
  with the context the service gives its models, in a folder of its own (`~/.codex-local`), with no key at all.
  A `/skill` typed in the chat is expanded to "read that skill's SKILL.md": Codex has no slash commands in this mode.

Zero dependencies, Node 20+.

## Run

```bash
BRIDGE_TOKEN=secret WORKSPACE_DIR=/path/to/project node bin/bridge.js
# optional: CLAUDE_BIN, CODEX_BIN, BRIDGE_PORT (4455), BRIDGE_IDLE_TTL (600s), BRIDGE_FLUSH_MS (100),
# BRIDGE_BROWSER_MCP (playwright-mcp), BRIDGE_BROWSER_EXECUTABLE, BRIDGE_BROWSER_NO_SANDBOX, BRIDGE_SANDBOX_ROOT
```

Studio passes the callback (URL and token) with every turn, so the bridge knows nothing about
Studio in advance.

## HTTP API (bearer `BRIDGE_TOKEN`, except `/health`)

| Method | Path | Body | Answer |
| --- | --- | --- | --- |
| GET | `/health` | | version, uptime (open) |
| GET | `/info` | | version, workspace, sessions |
| POST | `/conversations/{key}/turns` | `{text, agent?, session_id?, permission_mode?, model?, stack?, attachments?, callback: {url, token}}` (`stack`: `{framework, public_dir, env_file}`, what the project is made with, for the agent's context); with `agent: codex` also `codex_dir`, `api_key?`; with `agent: local` also `inference: {url, context_window}` and a `model` | 202, session snapshot; 409 while a turn runs |
| POST | `/conversations/{key}/warm` | the turn's settings, without `text` | starts the CLI for the next turn (`warmed`), reused when nothing changed; ends after `BRIDGE_IDLE_TTL` unused |
| POST | `/conversations/{key}/permissions/{request_id}` | `{behavior: allow\|deny, message?, answers?, rules?}` | snapshot; `rules` ("Always allow") apply to the session at once |
| POST | `/conversations/{key}/interrupt` | | snapshot; Claude Code is asked to stop and keeps its session, the others end with their process |
| POST | `/conversations/{key}/steer` | `{text, uuid, attachments?}` | 202; one more message for the turn that is running, read at its next step (Claude Code) |
| POST | `/conversations/{key}/mode` | `{permission_mode}` | another mode from now on, without a new process |
| PUT | `/conversations/{key}/attachments?name=` | the file | 201; kept outside the repository, under a name of its own, until the conversation is forgotten |
| GET | `/conversations/{key}/context` | | what fills the model's context |
| POST | `/conversations/{key}/rewind` | `{uuid, dry_run?}` | the files as they were before that message |
| POST | `/conversations/{key}/tasks/{id}/stop` | | stops one background task |
| GET | `/files/search?q=` | | the files whose name matches |
| GET | `/conversations[/{key}]` | | snapshots |
| GET | `/skills` | | `{skills: [{name, description, source}]}` |
| GET | `/git` | | `{branch, status[], stat, diff}` |
| PUT | `/files/upload?path=…&overwrite=0\|1` | raw bytes | 201 `{path, size}`; 409 when it exists (without overwrite), 413 over `BRIDGE_UPLOAD_MAX` (512 MB) |
| GET | `/files/download?path=…` | | the file's bytes; 400 for a folder |
| POST | `/files/zip` | `{paths: [...]}` (one folder's items) | 201 `{path, size}`: `<name>.zip` or `Archive.zip` next to them, numbered when taken |
| POST | `/files/unzip` | `{path}` | 201 `{path}`: the one item at the archive's top, or a folder named after it; 413 over `BRIDGE_UNZIP_MAX` (2 GB unpacked) |
| GET | `/shell?cols=…&rows=…` | `Upgrade: studio-shell` | 101, then one socket of NDJSON: `data`, `resize` in; `data`, `exit` out. The login shell on a terminal (`src/terminal.py`, python3); at most `BRIDGE_MAX_SHELLS` (8) |
| POST | `/sandboxes` | `{name: "c<id>", branch, base?}` | 201, the sandbox's state: a worktree on `branch` under `BRIDGE_SANDBOX_ROOT` |
| GET | `/sandboxes/{name}` | | `{path, branch, workspace_branch, ahead, behind, files, status, stat}` |
| POST | `/sandboxes/{name}/commit` | `{message}` | everything committed on its branch (nothing to commit is fine) |
| DELETE | `/sandboxes/{name}?branch=0\|1` | | stops the agent in it, removes the worktree (and the branch) |

With `X-Studio-Sandbox: c<id>`, the `/git`, `/files`, `/run` and `/shell` routes work in that sandbox's worktree.
A turn may carry `browser: {url, cookies}` (the agent gets Playwright MCP as the MCP server `browser`,
signed in with those cookies, when `BRIDGE_BROWSER_MCP` names its command) and `sandbox: "c<id>"`
(Claude Code runs in that worktree). Studio's subagents (`--agents`) and context (`--append-system-prompt`)
go with every process; `BRIDGE_STUDIO_AGENTS=0` leaves them out. Tool results carry their images
(`images: [{media_type, data}]`), and subagents their `task` events.

## Tests

```bash
npm test
```

`test/fake-claude.js` is a stand-in for the CLI that speaks the same protocol, so the session,
the permission round trip, resume and crash paths run without a real Claude.
The protocol notes this follows are Spatie Bloom's `docs/PROTOCOL.md`; `--permission-prompt-tool stdio`
is not documented by Anthropic, so pin the Claude Code version in the workspace image.
