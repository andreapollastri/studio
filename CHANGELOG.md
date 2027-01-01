# Changelog

Every release is a `vX.Y.Z` tag whose `VERSION` says the same; servers install it on their next
update (*Administration → System*, or every night). What a release needs done as root on every
server is in `installer/upgrades/<version>.sh`.

## 2.7.1

- **Security.** The packages with published vulnerabilities are on their fixed versions. Nothing to do on the server but update.
  - **Livewire 4.4.14**, for a critical one.
  - **`spomky-labs/cbor-php` 3.5.2**, which reads what a passkey sends at sign-in.
  - **Vite+ 1.12**, which builds the interface.
- **Studio has the MIT license.**

## 2.7.0

- **Symfony, WordPress and any PHP app.** A project was a Laravel application; now it is a PHP one, and Laravel is the first of four kinds.
  - **Read from the repository.** *Made with* and *Public folder* in the New project form and in *Settings → General* start on *Automatic*: `artisan` is Laravel, `bin/console` with the framework bundle is Symfony, `wp-content`, WordPress itself or Bedrock is WordPress, anything else is PHP, served from `public`, `public_html`, `htdocs`, `web`, `www` or the repository itself. What was read wrong is corrected there, and the site and every preview follow. Existing projects stay Laravel.
  - **Each one its own way, on the site, in every workspace and in every sandbox.** Symfony: `.env.local` (the repository's `.env` is left alone), Doctrine migrations, AssetMapper and Tailwind, a worker for each Messenger transport and for each schedule. WordPress: installed on its empty database with an administrator of ours (the password is in *Settings → General*), WP-CLI as `wp` in the terminal and for the agent, WP-Cron from the server's cron, the database of a preview with every address moved and the uploads beside it; the repository may hold all of WordPress, `wp-content` alone or Bedrock. PHP: its `.env` from the example it has, also in the environment of its pages. Laravel is as it was.
  - **Commands of the project.** *Settings → Server*: a script after each build (a theme's assets, a cache to warm, a migration tool of one's own), one every minute, one always running. For every kind, Laravel included.
  - **New projects** start from Laravel with Boost and Larapilot, as before, or from Symfony with Partitura, Bedrock, or a small PHP app with a test.
  - **The rest follows.** The terminal's shortcuts, what the agent runs without asking (`frameworks` in `config/studio.php`), *Always allow* (`php bin/console make:entity …`, `wp plugin activate …`), the Db tab, the commands suggested after a pull, and the agent itself, told what it is working on, with reviewers that look for what goes wrong there.
  - **What a host never serves.** Outside Laravel: dotfiles, PHP among WordPress's uploads, its debug log and, when the public folder is the repository itself, `vendor`, `composer.json`, dumps, logs and the like. `.htaccess` is Apache's and is not read. WordPress needs MariaDB, and multisite in subfolders is not covered.
- **Symfony with Partitura.** [Partitura](https://partitura.web.ap.it/) does on a Symfony project what Larapilot does on a Laravel one: its skills in the chat, its dashboard on the site.
  - **A new one.** *New project → Create it now → Symfony with Partitura*: the latest Symfony with its webapp pack, Symfony AI Mate and Partitura, the skills for Claude Code, Cursor and Codex, the MCP server, the git host's integration and a `staging` environment, pushed by the server.
  - **On the server.** `.env.<env>.local` beside `.env.local`, where the repository commits a file that would win over it; a `messenger:consume` worker only for the transports the app has, and one for each of its schedules; the project's timezone as PHP's own. The site runs as `staging` when the repository has that environment, otherwise as `prod`; previews and sandboxes as `dev`; PHPUnit on databases of its own. When Composer says only that Symfony's scripts failed, the reason is in the message.
  - **The dashboard.** `/partitura` is linked from the project like `/larapilot`. Partitura does not serve it in `prod`: Studio then hides the link and says what is missing. In `staging` it answers 503 until its first user exists: `php bin/console partitura:dashboard-user add <name> --role=admin` in the Terminal's *Develop* shell.
  - **In the workspace.** `/` lists the `mate-partitura-*` skills and those of `.partitura/skills`; the everyday `bin/console` and `bin/phpunit` commands run without asking or offer *Always allow*, and the destructive ones ask; the Terminal has Symfony's shortcuts; the Db tab reads `.env.local`; the Git tab says when a pull brought migrations or an import map to install. Horizon, Reverb and Pulse are Laravel's and are not shown.
- **Hub, the fifth git host.** [Hub](https://hub.web.ap.it) keeps repositories, private packages and pipelines on a server of one's own. Projects live on it like on the other four, and *Tools → Git* drives it. It needs a Hub whose release has the API (`/api/v1`): adding an account says so when it is missing.
  - **Projects.** An account is the address of the Hub and an access token of the level *Git and API*. Studio creates repositories in the projects the person owns or maintains there, registers the push webhook on the deploy branch (replacing one left at the same address), verifies its `X-Hub-Signature-256`, clones and pushes with the token, and gives the agent `HUB_TOKEN` and `HUB_URL`. A repository on Hub follows the members of its project, so the form does not ask whether it is private; Larapilot and Partitura have no integration for Hub, so none is turned on.
  - **The dashboard.** What moved last; projects and repositories, to list and to create; for each repository its pipelines (run on a branch, jobs with the last lines of a step that failed, logs, run again, cancel), branches, commits, tags, webhooks (create, test, delete, with the last answer) and deploy tokens (shown once). A project's *Repository* tab opens the same for its own repository. What the person's role on the Hub does not allow is not offered; for the same reason a Bitbucket project without an issue tracker no longer has an *Issues* tab there.
  - **The installer** offers it as the fifth choice, with its address, when the release it installs is 2.7.0 or later.
  - Run against a real Hub over HTTPS: the account, a new repository, a push that queues the deploy (and one on another branch, or that deletes one, that does not), a clone, and every tab of the dashboard.
- **Laravel 13.49, and PHP 8.6 all the way.** Composer requires PHP 8.6, the version Studio has installed and run on since 2.4.17. Pest 5 and PHPUnit 13 support it, so `composer setup` no longer passes `--ignore-platform-req=php`: every requirement of every package is met. Fortify 1.45, Reverb 1.15, Livewire 4.4.13, Tailwind 4.3.5 and the other packages are the newest of their ranges. The projects' own PHP does not change: 8.5, 8.4 and 8.3 are still one click away in *Administration → System*.
- **The chat shows the work.** An edit is a diff, with its colours and its line numbers; a command is a terminal; a plan is a page to approve, in the mode it goes on in, or to send back with a word on what to change; the to-do list is a board; subagents and tasks in the background have their state and can be stopped. The files read and the folders searched one after the other fold into a line. A call shows while it is being written, and one that waits says for whom. What needs an answer stays over the input, with the change it asks about drawn before it is made.
- **An input that does what a terminal agent's does.** `@` finds a file or a folder of the workspace; pictures, PDFs and any other file are attached with a button, a paste or a drop (32 MB each, kept outside the repository, gone with the conversation); ⇧Tab goes to the next mode, also while the agent works; ↑ brings back what was written; Esc stops. ⌘/Ctrl+⏎ allows what a card asks, or sends a message to the turn that is running: Claude Code reads it at its next step, without being interrupted. The keys are told under the input, and on a touch keyboard Enter is a new line. The draft of each conversation waits in it.
- **Stop, undo, memory.** *Stop* asks Claude Code to stop instead of killing it, so its session is whole and the next message starts at once. *Restore the files to before this message* takes back what the agent edited since. A ring says how full the model's context is, what fills it, and makes room. A browser notification when it asks or finishes, for those who ask for it; the conversation as Markdown.
- **Nothing lost, nothing twice.** The bridge keeps what Studio could not take while it restarted and delivers it in order, and Studio stores a delivery once. While text streams the page makes one request per burst instead of one per word.
- **Cipi, up to its current API** (checked against `cipi/api` 1.63).
  - **An app.** Its health at the top; previews and copies; the deploy key, the webhook and the steps of its deploy; caches, PHP and nginx of its own; security in one tab; its database as it was at a moment of the past, into a new one; the whole `.env` as text. *New app* covers every type Cipi has.
  - **A server.** Metrics, packages, Docker, firewall, bans, Shield, scans, audit log, notifications, Valkey, backup destinations and the update policy.
  - **A push that does not deploy** says why it is waiting. On an older Cipi everything that worked still does, and what needs a newer one names the version.
  - Requests that change something carry who asked, in `X-Cipi-Actor` and `X-Cipi-Actor-Ip`, for the audit log of the customer's own Cipi server; they go nowhere else.
- **A site or a workspace that did not come up the first time.** Trying again built the clone of the first attempt, so an error corrected in the repository came back for ever, and the project had to be deleted: it now builds what the repository has now (in a workspace only forward, never over somebody's commits). A new repository whose creation was interrupted after its push goes on from there instead of blaming the token. Migrations that fail say why: under the project when its site has just been created, which until now was *Ready* without a word, and in the error of a deploy.
- **Fixed.** A PHP version changed in a project's settings now moves the site's and the workspaces' PHP-FPM pools, which stayed on the old one. A `package.json` with no `build` script no longer fails the build. A sandbox's settings are copied as the person, never as root through a link. An option in the middle of a command (`git -C dir push`) no longer makes *Always allow* wider than what was asked. The tokens of a project are left out wherever it is written as JSON. New PHP-FPM pools take uploads up to 64 MB. *Ask, edits allowed* says what it lets run: Claude Code counts `mv`, `cp`, `rm` and `mkdir` on the workspace's files among the edits, where the page said that commands still ask.
- **Updating.** `installer/upgrades/2.7.0.sh` restarts the workspace bridges once on the new code; the system step installs WP-CLI (checked against its published SHA-512). The migrations mark every existing project as Laravel.
- **Not yet run for real:** the new kinds of project on a live server (the helper itself ran as root on a test machine, with real Caddy, PHP-FPM, MariaDB and PostgreSQL behind a stand-in for systemd: projects, workspaces and sandboxes, a new repository from Symfony with Partitura, one from Bedrock and WordPress downloaded beside a repository of `wp-content` alone included), and the new Cipi screens against a real Cipi server (tested with its own documented answers).

## 2.6.0

- **Local inference: Studio's own AI agent, on the server.** Open models that run on the server itself, so that Studio needs no account anywhere: for the day a provider is down or a limit is reached, for code that must not leave the machine, for a team that wants to depend on nobody. Prompts, code and answers stay on the server.
  - **Install.** The installer asks (*6/6 · Local inference*, off unless answered yes; `STUDIO_INFERENCE=yes` beforehand), and *Administration → Local inference* installs it on a server already running: [Ollama](https://ollama.com) as a service of its own on `127.0.0.1`, the model that fits the server, and a small one for the editor where there is room for both. A model downloads in the background; the page follows it, and *Stop* keeps what was downloaded. `php artisan studio:inference` (status, recommend, install, pull) does the same from the shell. The updates keep Ollama current.
  - **Models for every server.** A list of open-weight coding models that call tools reliably, from a small VPS to a GPU server (`qwen3.5`, `mimo-v2.6`, `gpt-oss`, `devstral-small-2`, `qwen3-coder`, `qwen3.8`, `muse-glimmer`, `qwen4`, `devstral-2`), each with the GPU memory, the memory without a GPU, the download and the context it takes. The page reads the server's processor, memory, GPUs and free disk and marks each one: *Runs on the GPU*, *Runs on the CPU*, *GPU and CPU together: slower*, *Fits, but slow without a GPU*, *Not for this server*; one is *Suggested for this server*. Any other tag of the Ollama library installs by name. The list is `config/inference.php`.
  - **The Local model agent.** In *Model & mode* and *Settings → Accounts* next to the others, with nothing to connect: Codex's open-source harness pointed at the server's model. It reads and edits the repository, runs commands and tests, resumes its session, follows `AGENTS.md` and the repository's skills (`/skill`), uses the project's MCP servers, `.mcp.json` and Studio's browser, and writes the commit messages of the *Changes* tab. It cannot stop to ask, so each mode is a sandbox: *Plan only* and *Ask before actions* change nothing, *Ask, edits allowed* works inside the workspace, *Autopilot* has no sandbox.
  - **Used directly, not only in an emergency.** With nothing connected the local model simply is the agent: the workspace opens and conversations start on it. With a provider connected it is one click away: *New → Conversation on the local model*, *Go local* under a chat (it moves the open conversation), or *Local model* as one's default in *Settings → Accounts*. *Administration → Local inference → New conversations start on the local model* makes an installation work on its own model first, for everyone who has not chosen another agent; the *New* menu then offers the providers instead. For this a person's agent becomes a choice that can be absent: the migration reads the old default (`claude`) as no choice, so nothing changes until an administrator turns the switch on, and whoever chose Cursor keeps it.
  - **Continue on the local model.** A conversation whose turn failed on Claude, Cursor or Codex offers to go on with the server's model, one click away.
  - **Code completion in the editor.** The *Files* tab (and the SSH file manager) suggests the rest of the line in grey while one types, from a small model on the server (`qwen2.5-coder`): Tab takes it, Esc leaves it, *Completion* under the editor turns it off for oneself. Only the lines around the cursor go to the model, and only to the server's.
  - **Settings.** The context every model is loaded with (64k by default), how long a model stays in memory, how many conversations it answers at once, a compact context; who may use it is one switch. `STUDIO_INFERENCE_URL` names an Ollama on another machine.
  - **Security.** No port is opened; the runtime has no password and listens on the loopback alone, so whoever can run commands on the server can ask it for text, and nothing else. The local agent runs with no credential, in a folder of its own (`~/.codex-local`).
- **Codex.** A third agent on the person's own account: a ChatGPT plan, signed in with OpenAI's official `codex login` in a terminal in the person's home on the server (a device code typed on OpenAI's page; a folder per plan, `~/.codex`, `~/.codex-<slug>`), or an OpenAI API key, stored encrypted. *Settings → Accounts → Codex* adds, checks, signs out and removes them; *Model & mode* lists Codex's own models and takes the effort. The bridge runs `codex exec` per turn and resumes its thread; commands, patches, MCP calls and web searches show as the tools they are. Like the Local model it cannot stop to ask: each mode is a sandbox (bubblewrap, which the system step installs with its AppArmor profile on Ubuntu 24.04). Claude Code is denied the Codex login folders by its policy; Codex's sandbox limits what it writes, not what it reads in the same person's home. README and docs have *Codex and OpenAI's terms*.
- **Any agent will do.** A workspace is built for a person who has something to run on: an account with any agent, or the server's local model; it no longer asks for Claude in particular. A new conversation starts on the person's agent when it can run, otherwise on one that can. The commit message wand uses the agent the person works with. The texts that named Claude where any agent does the work now say so.
- **Updating.** `installer/upgrades/2.6.0.sh` restarts the workspace bridges once on the new code; the system step installs Codex's command line and bubblewrap. Nothing changes for conversations on Claude or Cursor.
- **A model server elsewhere.** The models can run on another machine: *Administration → Local inference → Or use a model server elsewhere* takes an address (a name or an IP, with its port) and, when that server asks for one, a token. Studio tries it before keeping anything (an address that does not answer, a token it refuses and a server that is no model server are each said), keeps the token encrypted and sends it as `Authorization: Bearer` with the agent's turns, the commit messages and the editor's completion. Ollama's API gives everything; an OpenAI-compatible server with `/v1/models` and the Responses API runs conversations and commit messages. The token reaches the agent's own process with each turn through an environment variable its profile names: it is written to no file, and the commands the agent runs do not see it. While connected, the page shows that server's models and hides this server's install, catalogue and downloads; *Disconnect* goes back. `STUDIO_INFERENCE_TOKEN` goes with `STUDIO_INFERENCE_URL` for the same from a file.
- **The local agent, after a first real server.** Three things a first installation on a VPS without a GPU showed:
  - **The editor's small model drove conversations.** `qwen2.5-coder:1.5b`, installed for the editor's completion, says it can use tools and was offered to conversations, and became their model where it was the only one installed. A model of that size writes the call of a tool as text, and that text was the answer. The models the catalogue lists for the editor, and any under three billion parameters, are no longer offered to conversations or made their default; the page marks them *for the editor: too small for conversations*.
  - **A message sent right after *Interrupt* failed** on Codex's `thread … already has an active writer`: the process of the interrupted turn had not exited yet and still held the session. The next turn now waits for it to be gone (it is killed after four seconds), and the error, should Codex still give it, reads as a sentence.
  - **What a processor alone gives was oversold.** The list said *usable* of models on a server without a GPU. An agent reads thousands of words of instructions and tools before a message: minutes on a processor. The labels now read *works, slowly* and *very slow*, the page and the docs say what a server without a GPU is good for, and the local agent no longer carries the browser's tools or Codex's goals, which were a third of what it read and which a small model called for no reason.
- **The domain, the dashboard's address and the certificates, from the page and from the server.** What only `studio-domain change` and `renew` did, as root, and one thing nothing did:
  - **The dashboard's own address.** Studio itself can answer somewhere else than `studio.<domain>`: `studio-domain dashboard panel.agency.com` (and `--default` to go back) moves the dashboard alone, with Studio's `APP_URL`, the sockets' host, the Caddyfile, the push webhooks and a new certificate; sites, previews and sandboxes stay where they are. The host needs its own DNS record unless it is under the domain, and one a project's site or a preview answers at is refused. `STUDIO_DASHBOARD_HOST` in Studio's `.env` and `DASHBOARD_HOST` in `/etc/studio/studio.env` keep it; absent, it is `studio.<domain>` as before, and the Caddyfile of an installation that never changed it is the same as it was. A later `studio-domain change` takes a dashboard under the old domain with it and leaves one on another domain where it is. On another registrable domain than the previews', browsers keep the cookies from the previews framed in the right pane: the command and the page say so before moving.
  - **From *Administration → System → Domain & visibility*.** *Move to another domain…*, *Change its address…* (and *Back to studio.<domain>*), and every certificate Caddy keeps (days left, issuer, still served or not) with *New certificate* on the row of a host Studio serves. For an administrator who types their password again; Studio checks the name, that the host is free and that the DNS points here before asking (no `--skip-dns` from the page). `studio-admin domain-start` then runs `studio-domain` as a unit of its own (`studio-domain-task`), which survives the restart of Caddy and of Studio; the page follows what it prints from `/var/lib/studio-domain`, gives the new address once this one stops answering, and says why when a step failed and everything was put back. An update and a move never run together. Each request is in the audit log and in the security log.
  - **No move without a certificate.** `change` and `dashboard` now ask Caddy for the certificate of the dashboard's new address before they are done, and put everything back when there is none (the CA's weekly limit after a few moves, a CAA record): until now a move ended on *none yet*, with a dashboard no browser opened. `--skip-dns` still goes on without it.
  - **`studio-domain certificates [--json]`**, the list the page reads; `status` and `check` name the dashboard's host where it is, and `studio-recover` prints the right address to sign in at.
  - **The sockets follow the dashboard.** The host of Studio's realtime connection was the one its assets were built with: after `studio-domain change` every page kept asking the old host for it, and conversations and workspace states fell back to asking every few seconds until the next update rebuilt the assets. The page now says where the sockets are (`<meta name="reverb-host">`), and the built host is only the fallback.
  - `studio:move-dashboard` is Studio's half (`--check` before, `--webhooks` after), next to `studio:move-domain`. The moves are tested end to end in a sandbox (`tests/installer/studio-domain.test.sh`): the files they leave, the order of what they ask, and that a step that fails puts everything back.
- **Docs.** [Hardware: rent or buy](https://studio.web.ap.it/docs/hardware/): which GPU runs which model, what a GPU server costs to rent in Italy, Europe and worldwide, what to buy for the office, with the prices of December 2026 and the source of each. *Local inference* gains *A model server elsewhere* (with a Caddy example for an Ollama behind a token) and real screenshots of the page, of a conversation on the local model, of the *New* menu and of *Go local*; *Accounts* shows the Codex tab. The screenshots come from `tools/screenshots` as the others do: three more Studios on copies of the demo database with local inference on, one of them connected elsewhere (`LocalInferenceDemoSeeder`), and `CHROME=` for Chrome on Linux.
- **An install from the page that never started.** *Install with this* names two models (the one conversations run on, and the small one of the editor) and the unit that installs took one: it ended at once, nothing wrote the state, and the page stayed on *Installing Ollama · Starting…* for good, with nothing installed. `inference-run` now takes every model it is given. A unit that stops before its first step writes the failure the page shows, and a state left on *running* with no unit behind it (the server restarted in the middle of a download) is settled by the next status check, which says to start again and where to look (`journalctl -u studio-inference-task`). A server left on *Starting…* shows that failure after the update: start the install again.
- **An installer ahead of its release.** `installer/install.sh` is always the script of `main`, and the Studio it installs is the newest release: with 2.5.0 the newest one, the installer of 2.6.0 asked about local inference, then ran `studio:inference` on a release that has no such command (*Command "studio:inference" is not defined*), pointed to an *Administration → Local inference* that release does not have, and closed on *Ollama and its model are downloading*. The installer now works out the build before its questions, and what a release brought in is behind `release_has`: on a release older than 2.6.0 the sixth step says which release has local inference and asks nothing (`STUDIO_INFERENCE=yes` is set aside, and said), and the summary names the agents that release installs, without Codex. A start of local inference that fails no longer ends on the note about a download in progress. `tests/installer/install.test.sh` runs those parts of the script on stand-ins.
- **Not yet run for real:** a conversation of the Local model on a model of the right size with a GPU (what ran on a real server is the editor's 1.5B model on a processor, which is what the changes above answer), a model server elsewhere that is a real one (tested with the real Codex CLI against a stand-in that refuses a request without its token), and the sign-in with a real ChatGPT plan.


## 2.5.0

- **Single sign-on.** *Administration → Single sign-on* adds OpenID Connect providers — Checkin, Microsoft Entra ID, Google, Okta, Keycloak, Authentik, Pocket ID, Zitadel or any other — with PKCE, verified ID tokens and the callback address to register. A provider signs in the people who have an account, or creates one (only for the allowed email domains, if any). **Roles from the provider:** name the claim with the groups or roles (`roles` with Checkin, `groups` elsewhere, nested with dots like `realm_access.roles`) and map its values onto administrator, PM, developer or client; without a match a new account gets the default role; *Keep roles in sync* applies the mapping at every sign-in, never demoting the last administrator. The roles on each project stay in *Access*. *Single sign-on only* leaves the password and the passkeys to the administrators, behind “Administrator? Sign in with a password”. A provider can sign people out there too, and can be described in `.env` (`SSO_OIDC_*`).
- **Second factors, the same everywhere.** After the password: the authenticator app (QR code, recovery codes), a **passkey or security key** of the same account, or a **code by email** (Settings → Security). Any of them meets the two-factor requirement of *Administration → System*; a session from a provider that answers for the second factor is not asked again. Resetting someone's access removes them all. Wrong codes and passkeys go to the security log, so fail2ban counts them like wrong passwords.
- **Audit log.** *Administration → Audit log*: sign-ins, failures, lockouts, second factors, single sign-on, and the changes made to accounts, projects, members, resources, domains, backups, connectors and the system settings, with who and from where; filters, details and CSV export. GDPR: kept `AUDIT_RETENTION_DAYS` days (365) then deleted every night, addresses shortened with `AUDIT_MASK_IP`, secrets never written, and a deleted account leaves only a pseudonym.
- **The sign-in page of the family.** The sign-in, the second factor, the code by email, the password reset, the confirmation and the registration share one full-screen layout with the other products: the form under a bold title on one side and, from 1024px, a dark panel in Studio's lime with the motto *Your whole studio on one server.* It fits the window at any size — a 13" laptop included — and keeps still when the system asks for reduced motion.
- **Two-factor challenge.** A passkey that stands alone no longer shows the separator meant for the email form under it.
- **Docs.** New pages for single sign-on (roles from the provider onto administrator, PM, developer and client, with Checkin as the example) and the audit log; *People* and *Security* cover passkeys and codes by email; real screenshots of the new screens; the family of products in the footer.


## 2.4.17

- **PHP 8.6 by default; 8.5, 8.4 and 8.3 on request.** A new server installs PHP 8.6 alone: it runs Studio, and new projects start on it. *Administration → System → Server → PHP* lists 8.6 as the default and offers *Install* next to 8.5, 8.4 and 8.3: the queue asks the root helper (`studio-admin php-install`) as before. `installer/requirements.env` says it: `STUDIO_PHP=8.6`, `PHP_VERSIONS="8.6"`, `PHP_OPTIONAL="8.3 8.4 8.5"`, `PHP_FIXED` includes `8.6.0`. Existing servers keep the PHP their projects already use; Studio itself moves to 8.6 with the update. The tests run on 8.6. Cipi’s PHP list offers 8.6 too.
  - **Composer on 8.6.** `nette/schema` 1.4.0 and `nette/utils` 4.1.6 declare PHP 8.6, so a server `composer install --no-dev` no longer stops on the old 8.1–8.5 / 8.2–8.5 caps. Pest 4’s ParaTest still names ≤8.5 and needs PHPUnit 13 for an 8.6-aware release, so `composer setup` (CI and local) passes `--ignore-platform-req=php` until Pest 5.
- **Cipi API after cipi.yml.** *Infrastructure → Cipi* and the app hub catch up with cipi/api 1.36–1.39 (Cipi 5.8–5.9): an app’s environment label (`env`) on create, edit and the list, and on the cipi.yml plan (`cipi-{env}.yml`); a live *Deploy status* (running / queued / interrupted, whoever started it — Git push included — with a log tail), on the hub and as an action; deploy history with duration from the deploy log (falling back to the audit ledger on older servers); path and whole-app redirects, prefix proxies; databases linked to an app, restore from a file on the server; server backup profiles (status, run, verify, enable/disable); Node runtimes (list, install, upgrade, default, remove) and Node status / restart on an app; the installed `cipi/api` release next to Cipi on *Server*. Tokens created with a list of abilities need the new ones (`backups-view`, `backups-manage`, `node-runtimes-manage`, …) or `--full-access` from Cipi 5.9. An older server, or a token without the ability, gets a note saying what is needed, not an empty list; a command that failed on the server shows its error. Restoring a database, upgrading, removing or changing the default Node and disabling a backup profile are destructive, so the safe-actions hand-over leaves them out; a whole-app redirect and a new proxy ask first, like *Suspend*. A new app leaves PHP to the server unless one is chosen. The hub follows a deploy started elsewhere every few seconds while it runs or waits (not a stuck one), and reads the releases and the history again when it ends.
- **Johnny 2.0.** *Infrastructure → Johnny* follows the panel's new API. Buckets gain *Settings*: usage, quotas, the CORS rule and expiry rules, each changed from what the bucket has (expiry rules delete objects, so they count as destructive). A bucket's keys show their scope (*Read only*, *Read and write*, *Write only*, *Full control*): give a key a scope, change it, take the key off, or make a key for that bucket alone. *Keys* makes a key for no bucket, chosen buckets or every bucket including new ones, with *One scope on every bucket* and *Stop following new buckets*; a grant that failed on a bucket is named. *Bucket with its key* takes the key's scope. A new group, *Moving data*: connections to other S3 providers and SFTP servers, imports and exports followed until they end (log, cancel, run again, dry run), scheduled syncs (pause, resume, run now, their runs); a mirror asks first, and a panel scheduler that does not run is said on the syncs. Panels still on 1.x keep buckets and keys and say what needs 2.0. The backups' Johnny bucket now gets a *Read and write* key instead of full control.
- **The next message while the agent works.** Enter (or *Queue*) while a turn is running keeps the text as a follow-up on the conversation and sends it automatically when the turn ends; a further message joins the one waiting, after it. A chip above the input shows what is waiting, with *Send now* (or ⌘/Ctrl+Enter) to interrupt and send it as soon as the bridge is free, the draft after it, and × to drop it. The follow-up starts from the stopped turn's result, once, so the new turn is not marked idle by the old one's ending. The draft no longer comes back after a poll wiped it.
- **Chat scroll and live status.** The transcript only sticks to the bottom when you were already near it, and stays there when the page around it changes size; otherwise a *Jump to latest* button appears. When Reverb's socket drops, a short banner says the chat refreshes every few seconds while the agent works (not while it connects, nor on installs without a socket).
- **Stuck “working…” heals itself.** If Studio still says the conversation is running but the bridge has been idle for a while (or has forgotten it), the chat notices within a minute (with or without Reverb), frees it and sends any queued follow-up, without needing *Interrupt*.
- **Claude and Cursor models, effort, tools.** *Model & mode* loads models from the chat agent: Cursor via `agent models` for the signed-in account, Claude via the Anthropic Models API (API key), a Claude Code gateway cache, or the `fable` / `opus` / `sonnet` / `haiku` aliases. `config/studio.php` stays as fallback and label hints, and its Claude ids stay choosable next to a subscription's aliases; a conversation's model stays valid even once no list names it. Effort gains *Extra high* (`xhigh`). Cursor’s CLI runs with `--model`, `--approve-mcps` and `--sandbox disabled`. Studio adds a `test-runner` subagent next to `code-reviewer` and `browser-qa`; the role’s everyday commands without asking cover Pest, Dusk, Vitest, Playwright, Cypress and the usual git reads too. Status lines and placeholders name Claude or Cursor as the agent in use.
- **Paste from a phone, in a terminal.** The bar under the SSH terminal (and the workspace and site shells, which share it) gains *Paste*. A tap reads the clipboard when the phone allows it and types the text into the terminal; when it does not, a field opens for a long-press paste and *Insert* sends it. A program that asked for bracketed paste receives it as one paste, so a multi-line paste is not a series of commands.

## 2.4.16

- **A Cipi app's cipi.yml, from its project.** An app can carry a `cipi.yml` in its repository with the server it expects: aliases, PHP and its settings, limits, workers, scheduled commands, databases, backups, deploy steps. The app's new *cipi.yml* tab shows the file of the live release and what applying it would change: no file; not valid, with the parser's lines; blocked, with what to solve first (*Apply* changes nothing until then); or the changes, one per line, with Cipi's warnings and notes; *in sync* when nothing would change. *Apply cipi.yml* runs `cipi yml apply` as a job, followed like a deploy, and ends with what it did: applied, nothing to change, partly applied with the changes that failed, blocked, not valid, no file. *Turn auto-apply on* applies the file after every successful deploy (CLI, panel and Git webhook) and asks first: from then on, anyone who can commit to the repository changes the app's server configuration. *Turn auto-apply off* stops it.
  - Three actions to hand over to the roles that act on the app: *cipi.yml plan*, *Apply cipi.yml* and *cipi.yml after every deploy*. Apps already attached show the tab to administrators; for the others, tick the actions in *Who sees and does what → What they may do*. The same three are in the app's menu of *Infrastructure → Cipi*. *cipi.yml after every deploy* counts as destructive, so the safe-actions hand-over leaves it out: turning it on gives the app's server configuration to whoever can commit.
  - It needs Cipi 5.6.4 and cipi/api 1.35 on the server (5.6.4 is also the release where webhook deploys apply the file at all), and an API token with the new `yml-view` and `yml-manage` abilities, which existing tokens do not get. Until then the tab says which one is missing, or that the server is older, instead of an error.

## 2.4.15

- **SSH sessions stay open across pages.** A terminal of the SSH page (or of a project's Terminal tab, *Remote*) used to end as soon as you went to another page of Studio. The shell now outlives the page: the SSH gateway keeps it running for half an hour (`SSH_GATEWAY_LINGER`, in seconds; 0 ends a shell with its page) and the page takes it back when you come back, after another page, a reload or even a closed tab, with the last 200,000 characters it wrote meanwhile (`SSH_GATEWAY_REPLAY_CHARS`). Taking a session back needs a fresh ticket from Studio for the same person and the same connection, so it stays yours, and only while you may still use it. *×* ends a session for good; a session taken back in another tab says so in the first one. Sessions waiting for you count toward the 12 a person may have. The page no longer asks before you leave it. An update of Studio restarts the gateway, and the sessions waiting with it.
- **A database opens where you left it.** Back to a connection from the list, the client opens on the database, table, tab, filters, order and page you were on (the SQL editor already kept its text); an address that names a table still wins. The Databases page offers *Continue in* the connection you last opened.

## 2.4.14

- **Groups on the SSH page.** Connections go in groups of your own (Clients, Production, Agency…), each with a colour and its place in the list, as in *Databases*: *New group* next to *New*, *Move to group* in a connection's menu, a *Group* field in its form, *New connection here*, *Edit*, *Move up*/*Move down* and *Delete* in a group's menu. They are each person's own: the connections shared with you through a project go in your groups too, and nobody else sees how you sorted them; a deleted group leaves its connections in no group. Above the list, a chip per group shows that group alone (or *No group*, the connections in none), and the search, now there as soon as you have a group, finds a name, an address, an owner, a project or a group. Filtering happens in the page: the open terminals stay as they are.
- **Uploads up to 512 MB.** The drive, the file managers (a workspace's Files tab, the SSH page) and the imports of *Databases* (SQL, CSV, JSON, Redis) take files up to 512 MB, from 100. An SQL import above the drive's limit stopped earlier still, at Livewire's temporary upload, which followed the drive's limit alone: it now follows the larger of the two. Studio's PHP-FPM pool takes it (`upload_max_filesize` 512M, `post_max_size` 520M) and gives a slow upload up to 30 minutes to arrive (`max_input_time`), as long as Livewire keeps an upload. Files go to disk as they arrive and on to the workspace or the server as a stream; `.sql` and `.sql.gz` dumps are read as they run. `STUDIO_DRIVE_MAX_UPLOAD_MB` and `STUDIO_DB_MAX_IMPORT_MB` still lower them. Pictures in a conversation stay at 5 MB, Claude's limit.

## 2.4.13

- **Claude and Cursor subscriptions work again on 2.4.11's PHP.** sury.org's PHP-FPM unit runs with `ProtectSystem=full`: `/etc` and `/usr` are read-only for PHP-FPM and for everything a pool starts. Studio's pool calls its root helper from the page (`sudo studio-admin`), and the helper inherited that view: adding a subscription on *Settings → Accounts* answered `chmod: changing permissions of '/etc/claude-code': Read-only file system`, and removing the first one ended on an error page. Every `phpX.Y-fpm` now gets a drop-in (`/etc/systemd/system/phpX.Y-fpm.service.d/studio.conf`, `ProtectSystem=false`) and restarts once with it; each pool still runs as its own user, which the file permissions keep out of `/etc`. The update puts it in place on every PHP of the server.
- **The Claude Code policy is written only when it changes.** Every check of a subscription rewrote the modes of `/etc/claude-code`; it now leaves a policy already in shape alone.
- **Removing a subscription the server cannot sign out says why.** It was an error page (500) with the account still there; now the account stays, with the reason, to remove again once the server answers. Claude and Cursor alike.

## 2.4.12

- **Vite+ 1.3.0, with Vitest 5.0.5.** The asset build moves from Vite+ 0.3.3 to 1.3.0, and the `vite` alias and its override with it to `@voidzero-dev/vite-plus-core@1.3.0`: `vp build` refuses a core that is not its own version. Vite+ 1.x brings Vitest 5, whose dev servers before 5.0.5 served files that `server.fs.deny` should refuse (`.env`, keys and certificates, `.npmrc`, `.git`, Vitest's own API token) from the UI and Browser Mode. 1.3.0 has the fix. Studio's servers were never exposed: 2.4.11 and earlier build with Vitest 4, and Studio runs no Vitest server. Vite+ 1.x wants Node 22.18 or newer on Node 22, as 0.3 did.

## 2.4.11

- **PHP 8.5 by default; 8.4 and 8.3 on request.** A new server installs PHP 8.5 alone: it runs Studio, and new projects start on it. *Administration → System → Server → PHP* lists 8.5 as the default and offers *Install* next to 8.4 and 8.3: the queue asks the root helper (`studio-admin php-install`), which installs that version from packages.sury.org with its extensions and PHP-FPM, brings it to the security fixes, and refreshes Studio's configuration so the project forms offer it. One install at a time, never during an update; a failed one says why on the page. Once installed, a version stays and every update looks after it like 8.5. `installer/requirements.env` says it: `STUDIO_PHP=8.5`, `PHP_VERSIONS="8.5"`, `PHP_OPTIONAL="8.3 8.4"`.
  - Existing servers keep the 8.3 and 8.4 they have, and their projects stay on their PHP. Studio itself moves from 8.4 to 8.5 with this update: its PHP-FPM pool and its services go to 8.5. The tests now run on 8.5.
- **PHP from packages.sury.org, on Ubuntu 24.04 and 26.04 alike.** PHP came from `ppa:ondrej/php`, and on Ubuntu 26.04, which the PPA does not serve yet, from Ubuntu's own archive: PHP 8.5 alone, and with Ubuntu's own build, not 8.5.12. It now comes from `packages.sury.org`, Ondřej Surý's repository, the same maintainer and packages as the PPA but published first: on 21 October it had the fixed builds while the PPA was still building them. Ubuntu 26.04 gets PHP 8.3, 8.4 and 8.5 like 24.04. The update moves every server there: the PPA goes only once sury.org's keyring and source are in place, so a failed download leaves the server as it was, and the PHP packages already installed go to sury.org's builds, then what still runs the old PHP restarts. The PPA, and after it Ubuntu's archive, remain only for a Ubuntu release sury.org does not serve.
- **2.4.10 took a sury.org PHP for Ubuntu's.** sury.org's version numbers do not say `sury`, so a PHP still waiting for its fixes would have been reported as Ubuntu's, with no warning. Ubuntu's own builds are now told by their number (`8.3.6-0ubuntu0.24.04.5`, `8.5.4-1ubuntu1`).

## 2.4.10

- **PHP with the security fixes of 21 October 2026.** PHP 8.2.35, 8.3.36, 8.4.27 and 8.5.12 fix two critical vulnerabilities, CVE-2026-109618 and CVE-2026-109619, that can allow remote code execution without authentication; php.net says updating is the only safe choice. Until now a Studio update installed a PHP that was missing and left an installed one where it was: only the nightly server update upgraded it. `installer/requirements.env` now names the first patch of each branch with the fixes (`PHP_FIXED`), and every update, this one first, brings each PHP on the server that is older to its newest package and restarts its PHP-FPM and every service still on the old PHP (queues, Reverb, site daemons; never a workspace bridge). Where ppa:ondrej/php does not serve the fix yet, the update says so and the nightly server update installs it once it does. PHP from Ubuntu's archive (Ubuntu 26.04) goes to its newest build: Ubuntu backports the fixes and keeps the version number.

## 2.4.9

- **A public address per project, public or not public.** A project's own addresses, the team's, are always under Studio's domain and behind the Studio login: the site at `<key>.<domain>`, the previews and the sandboxes. Besides them, *Settings → Server → Addresses* can give the site a public address on a domain of *Administration → Domains* (`project-a.client.com`), **public** or **not public** for that project alone: on one domain `project-a.client.com` can be public, `project-b.client.com` not public and `progetto-bello-c.client.com` public.
  - Public: anybody opens it with no sign-in, from the addresses of *Who opens the hosts* (empty: from anywhere). It runs with `APP_ENV=staging` and `APP_DEBUG=false`, where Larapilot's `/larapilot` asks for a Larapilot user of its own.
  - Not public: the browser's own sign-in box (basic authentication) asks for the email and password of a Studio account on the project, or of an administrator; no Studio page shows on the client's domain. Five wrong tries a minute lock an account from an address and every refusal goes to the security log for fail2ban, as for the login form; Caddy drops the credentials before the app, which never sees a Studio password; a checked pair is remembered for ten minutes, so a page's pictures do not each check the password again. Two-factor authentication is not asked there.
- **Domains no longer go public as a whole, and host no previews.** The status of 2.4.8 moves to each project: *Administration → Domains* lists the projects at each domain, each *public* or *not public*. *Public site* and *Public workspace previews too* are gone from *Who opens the hosts*: previews and sandboxes are the team's and never public. The address lists say where they apply.
- **What changes on the server with this update.** The Caddyfile drops the Studio credentials of the browser's sign-in before the app. A project whose site was public, or on a domain that was online, is public at its public address when it has one; without one, nothing of it is public any more. Previews that lived on a client's domain move back under Studio's domain, and previews that were public go back behind the login, with their debug pages (`APP_ENV=local`): the update applies every project's settings again. Sandboxes already open keep their address until they are removed.

## 2.4.8

- **A client's domain can be online.** *Administration → Domains* shows each domain as *online* or *not online*, with *Put online* and *Take offline*. Online, the sites and previews at that domain open to anybody, without the Studio login, as a public site does: no debug page (`APP_ENV=staging`), address lists still apply, the `/larapilot` dashboard still wants the login, and the team's `<key>.<domain>` address stays behind it. Domains start as not online, so nothing changes until an administrator says so. A project's *Settings → Server → Addresses* tells which one its domain is.
- **The Terminal tab opens again after an update.** A workspace's bridge runs for days, and it kept looking for its terminal helper in the release it had started in. Once an update removed that release (only the newest three stay), the tab answered `python3: can't open file '/opt/studio/releases/v2.4.3/bridge/src/terminal.py'`. The bridge now finds the helper in the live release, and this update restarts every bridge once so that each runs the new code. A conversation running at that moment stops and goes on from where it was with the next message.

## 2.4.7

- **The Db tab scrolls.** In a short pane, with the tables stacked over the rows, the database client was cut at the bottom and could not be scrolled: the last rows, the Structure tab and the editor's results were out of reach. The client now scrolls as a whole and what is open keeps room enough. *Tools → Databases* is unchanged.
- **Remote shows only where there is something to open.** The terminal of the right pane offered *Remote (SSH)* on every project, with "No SSH connection tied to this project" behind it. It now shows only on a project with SSH connections tied to it, as the Db tab does with the project's database connections.
- **Fresh screenshots.** The pictures of the site and of the README show the tabs as they are now (*Doc, Preview, Git, Terminal, Files, Db*), with the README, the database client and the SSH file manager among them.

## 2.4.6

- **Files on the SSH page.** Each session switches between *Terminal* and *Files* (or *Browse files* in a connection's menu): the file manager of a project's Files tab, on the server. Tree, editor, uploads of files and folders, drag and drop, *Move to…*, zip and unzip, download. It starts in your home and the path bar goes anywhere else. It speaks SFTP with your own key or password, only to a host whose key was accepted in the terminal, and keeps where it was when you go back to the shell. Zip and unzip run on the server and need `zip` and `unzip` there.
- **Doc: the README in the right pane.** A new first tab shows the repository's README as a page: tables, code, task lists, and its pictures from the workspace. The other Markdown files at the top (CHANGELOG, CLAUDE.md…) are a click away. Raw HTML and `javascript:` links are left out, as in the chat.
- **Db: the database client in the right pane.** The client of *Databases*, inside the project. *Local* opens your workspace's database (or the sandbox's) as its `.env` says. *Develop* opens the database of the project's own site, for who may open its shell. *Remote* lists the *Databases* connections tied to the project that your role may use. Develop and Remote ask for your password first; read, write and the production lock work as in *Databases*. Local and Develop are connections Studio keeps for you: refreshed on every open, not listed in *Databases*.
- **Changes is now Git.** The tabs of the right pane read *Doc, Preview, Git, Terminal, Files, Db*.

## 2.4.5

- **A confirmation asked from a window stays in front of it.** Removing an account (and every other confirmation opened from inside a window) drew "Remove … from Studio?" behind that window, so it could not be answered and the account stayed. The question is now its own window and opens on top.
- **Hetzner lists snapshots and backups.** *Infrastructure → Hetzner → Snapshots & backups* answered "422: invalid type value": the image list was asked for `type=snapshot,backup`, and Hetzner accepts one type at a time. Snapshots and backups are read separately and shown together, newest first.
- **Disk by app shows the size.** *Infrastructure → Cipi → Server* listed each app and left the value blank: Cipi sends `total_gb`, the files, the database and `percent`, and Studio was reading fields the API does not send. The line now shows the total (in MB under 0.01 GB), what it is made of, and its share of the disk.

## 2.4.4

- **Cipi lists the PHP versions.** *Infrastructure → Cipi → PHP* showed empty rows: the server answers with the versions inside `versions`, and Studio was reading the wrapper. The table now shows each installed version, its status, how many apps use it, and which one is the default.
- **The SSH tunnel keeps the connection you chose.** Saving a database through an SSH tunnel could answer "Choose the SSH connection the tunnel goes through" after you had picked one: the placeholder stayed selected, and on macOS the menu painted the first connection while the value stayed empty. The choice is kept. When you have only one SSH connection, turning the tunnel on takes it.
- **A new Cipi app includes its database link.** When the app is created, the result ends with `database_url`, the same `mariadb+ssh://…` (or `postgres+ssh://…`) link Cipi prints, so you can paste it into a database client. An app without a database has none.

## 2.4.3

- **Each person chooses Claude or Cursor.** *Settings → Accounts* sets the default for new conversations (Claude, until you change it). *Model & mode* switches the conversation you are in. The messages stay on the page. The other CLI starts fresh, because it cannot resume a session it did not write. Cursor runs as `agent -p` on that person's subscription: Plan only and Ask before actions are Cursor's plan and ask modes, and the other modes let it act. Studio's permission cards, model list and commit-message wand stay on Claude.
- **Sign in to Cursor on this computer.** In development the sign-in terminal runs `agent login` here, in that subscription's folder, the same way the server runs it in your home. *Check* asks that folder.

## 2.4.2

- **Sign in to Cursor shows the terminal.** `cursor-login` was not one of the commands that skip reading stdin, so the helper waited for the end of the input that the terminal keeps open, and `agent login` never started. The page stayed on "the link appears when Cursor prints it" with an empty terminal. It now starts the official login straight away, like the sign-in to Claude Code.

## 2.4.1

- **The Cursor CLI is installed where every account can run it.** 2.4.0's system step set `HOME` only on `curl`, so the official installer ran as root and wrote `agent` under `/root/.local`. Nothing linked it into `/usr/local/bin`, and *Check* failed with "Cursor CLI is not installed on this server". The installer now runs with the shared directory as its home (`/usr/local/lib/cursor-agent`) and links `agent` onto the PATH. The next update does this again.

## 2.4.0

- **Sign in to Cursor with your own subscription.** *Settings → Accounts → Cursor* adds a subscription and runs Cursor’s official `agent login` in a terminal in your home on the server, in a folder of its own for each one (`~/.cursor`, `~/.cursor-<slug>`). You open the page Cursor prints and approve there; Studio shows the terminal and takes no part in the sign-in, and it never reads, copies or stores the login. Afterwards it only asks `agent status`. A subscription is yours alone: it is not shared, and Studio does not keep a Cursor API key (that is billed apart from the plan). Conversations still run on Claude Code.
- The server update installs the Cursor CLI (`installer/lib/system.sh`). The agents cannot read the new login folders. The SSH gateway, which runs the sign-in, restarts with the update (`installer/upgrades/2.4.0.sh`).
- **New projects get Boost's tools for Cursor too.** A non-interactive `boost:install` configures only the agents it finds on the machine, and the server has Claude Code, not the Cursor app, so a project created by Studio had skills and the MCP server for Claude and nothing for Cursor. The bootstrap now names `claude_code` and `cursor` in `boost.json` before the install, keeps both when it lists `andreapollastri/larapilot`, and stops if `.cursor/skills/larapilot-inception` or `.cursor/mcp.json` is missing. The login folders in your home stay separate from the project's `.cursor`.
- **A project created before 2.4.0** needs it once. In its workspace's Terminal:

  ```
  jq '.agents = ((.agents // []) + ["claude_code", "cursor"] | unique) | .packages = ((.packages // []) + ["andreapollastri/larapilot"] | unique)' boost.json > boost.json.new && mv boost.json.new boost.json
  php artisan boost:install --guidelines --skills --mcp --no-interaction
  git add -A && git commit -m "Publish Boost's tools for Cursor" && git push
  ```

## 2.3.6

- **A wand writes the commit message.** In *Changes*, the sparkles button in the message field has Claude write it
  from what would be committed (the staged changes, or every change with the new files), in the style of the latest
  commits: a quick model (`STUDIO_COMMIT_MESSAGE_MODEL`, Haiku) on your Claude account, apart from the conversation.
  The message lands in the field to edit; when Claude cannot write it, the field stays as it was and the reason shows.
- **Develop in the Terminal tab**, next to Local and Remote: a shell on the project's own site (the deploy branch's,
  not your workspace), as the site's user `prj-<key>`, in its app, with the site's PHP first in the path. For the
  project's administrators and developers, after the password, as for the SSH hosts; each shell opened goes to the
  security log. The SSH gateway runs it through the helper (`studio-admin site-shell`), on the same terminal as the
  workspace's shell, so the size follows the window.
- The update restarts the workspace bridges (`installer/upgrades/2.3.6.sh`).

## 2.3.5

- **No more browser boxes.** Every confirmation and question is a modal of Studio's own, in its style, light or dark:
  the 46 `wire:confirm` of the app (deleting a domain, a key, a row, updating Studio…), closing a live SSH session,
  closing an editor tab with unsaved changes, the destructive statements of the SQL and Redis clients, and the names
  asked for (a new database, renaming a table, a column or a key, a Redis value). The question is the title and the
  rest of the message the text; the button says what it does (*Remove*, *Deploy*, *Update to v2.3.5*) and is red when
  the action destroys something. Esc or a click outside cancels, Enter confirms.
- For developers: `await studioDialog.confirm({...})` and `await studioDialog.prompt({...})` (`resources/js/dialog.js`),
  and any new `wire:confirm` opens the same modal.
- **Answering after a long think works.** When a turn Claude started on its own (background subagents finishing)
  asked a question, the bridge released Claude Code after `BRIDGE_IDLE_TTL` while the question waited: the answer then
  failed with "409: no running process", and every message after with "409: a turn is still running". The bridge now
  keeps Claude Code while a question waits; a session whose process is gone is free again (Interrupt and the next
  message work); an answer to a question whose process is gone says to write it as a message.
- The update restarts the workspace bridges (`installer/upgrades/2.3.5.sh`).

## 2.3.4

Long Larapilot runs with subagents in the background, such as an inception reading a legacy codebase.

- **A conversation no longer stays on "Claude is working…" after Claude woke up on its own.** When subagents left
  running in the background finish, Claude Code resumes the session by itself, writes (which marks the conversation
  working) and ends that turn with a result the bridge used to drop, so nothing set the conversation free: Send stayed
  off and messages were refused. That result now ends the turn like any other.
- **Interrupt frees a conversation the bridge has nothing running for**, so one stuck that way can be used again.
- **Background work is not cut off.** The bridge released an idle Claude Code after `BRIDGE_IDLE_TTL` even with
  subagents still at work, and could release it right after they finished, while Claude was writing what came of
  them. It now waits while a background task runs, and counts the idle time from the CLI's last line.
- **No crash on a late line.** Output a released process still flushed (the answer to the usage question, for one)
  could throw in the bridge, or reach the parser of the next process; it is now ignored.
- **A short prompt in the Terminal.** The shell starts at `~/<workspace>`, a link to the workspace the bridge makes
  in the person's home the first time (`ws-ada@lab:~/loy-ezrvu7$` instead of the full `/srv/studio/workspaces/…`
  path); the link works over SSH too. Something else of that name in the home is left alone. A sandbox's shell keeps
  its full path.
- **Six shortcuts** above the Terminal: Backlog, Quality, Tests, Migrate, Fresh + seed and Optimize Clear
  (`optimize:clear`); the git, Composer, npm and inspection ones go, the shell has them all.
- The update restarts the workspace bridges (`installer/upgrades/2.3.4.sh`).

## 2.3.3

- **New projects get Larapilot's skills.** Boost publishes a package's skills and guidelines only when `boost.json`
  lists it under `"packages"`, and the non-interactive `boost:install` Studio runs lists none: a project created by
  Studio had Boost's five skills and none of Larapilot's, so `/larapilot-inception` reached Claude as plain words —
  no skill, no questions, nothing in the "/" menu. The bootstrap now lists `andreapollastri/larapilot` there and runs
  `boost:update` before the first commit, and stops if `.claude/skills/larapilot-inception` is not there.
- **A project created before 2.3.3** needs it once. In its workspace's Terminal:

  ```
  jq '.packages = ((.packages // []) + ["andreapollastri/larapilot"] | unique)' boost.json > boost.json.new && mv boost.json.new boost.json
  php artisan boost:update --no-interaction
  git add -A && git commit -m "Publish Larapilot's skills" && git push
  ```

## 2.3.2

- **The "/" menu finds the skills Claude Code syncs from your account.** They sit a folder down, in
  `~/.claude/skills/synced/<name>/SKILL.md`, and the menu only looked one level deep: Larapilot's skills could run
  in the chat and still be missing from the list. Skills are now looked for up to two folders down, in the workspace
  and in your Claude folder; a folder that is a skill is not looked into further.
- **The menu says why it is empty.** A failure to read the skills (the bridge, the conversation's Claude account)
  shows its reason and goes to the log, instead of an empty list; an empty list says where Studio looked. The page
  no longer keeps an empty or failed answer until it is reloaded: the next "/" asks again.
- The update restarts the workspace bridges, which read the skills (`installer/upgrades/2.3.2.sh`).

## 2.3.1

- The bridge checks the rules a turn may run without asking (`allowed_tools`) before it checks that no other turn
  is running: a rule that is not one is refused as a bad request whatever the conversation is doing, like an unknown
  mode or effort. Its test waits for the turn before it, which made it fail on slower machines.

## 2.3.0

Fewer "Claude wants to run Bash", a chat input that knows its skills, and a faster chat.

- **Always allow** on a permission card: the command runs, and is not asked again on that project, for that person.
  The rule is the one Claude Code suggests (`composer require …`, any package) or, for a plain command, its runner
  and name with any arguments; a line with `&&`, pipes or redirections gets no such button and asks each time. The
  running conversation stops asking at once (the rule goes back with the answer), and every later turn carries it as
  `--allowedTools`. *Model & mode* lists them under *Runs without asking*, where × takes one back.
- **The everyday commands run without asking** for admins, developers and PMs, in every mode but *Plan only*: the
  tests, Pint, PHPStan, Rector, `composer install`, `npm ci`, `npm run build`, `git add` and `git commit`, and a few
  read-only artisan commands (`allowed_tools` in `config/studio.php`). Nothing that leaves the workspace: a push or a
  `migrate:fresh` still asks.
- A card with no rule to offer (a file edit in *Ask before actions*) says where to let edits run instead.

### The chat input
- **"/" lists the skills and commands** the conversation can start, filtered as you type: the repository's
  (`.larapilot/skills`, `.claude/skills`, `.claude/commands`, a folder giving `folder:name`) and the person's own in
  their Claude folder on the server, with their description and argument hint; in a sandbox, the sandbox's. Enter or
  a click starts the highlighted one, Tab writes it so a request can follow, Esc closes the list.
- **Enter sends**, Shift+Enter starts a new line (it was ⌘⏎ / Ctrl+⏎).

### Questions that cannot reach you are said
- When Claude Code refuses one of Claude's questions on its own (in *Autopilot* nothing waits for a person), the chat
  now says so in a notice, with what to do, instead of Claude going on in silence; in *Autopilot* it also names the
  tools the classifier stopped. The bridge forwards Claude Code's `permission_denied` messages and the result's
  `permission_denials`; a refusal of a call that had a card (the person's Deny or Skip) is not repeated.
- A control request the bridge does not handle gets an error answer, so the turn goes on instead of waiting, and it
  is logged.

### A faster chat
- **No queue between a message and Claude.** The hand-off to the bridge (and the answer to a permission card) ran on
  Studio's one queue worker, after up to two seconds of its sleep and behind whatever was there: a workspace being
  built, a site deploying. It now goes right after the page's response.
- **Text streams in the browser.** Each slice of text Claude typed made a Livewire round trip that rendered the whole
  conversation again, five times a second, one after the other: on a long chat the text came late and in jumps. The
  page now reads the conversation's channel itself, grows the text in place, and asks for one refresh per burst of
  stored events. The bridge sends text every 100 ms (`BRIDGE_FLUSH_MS`, was 200), and the chat polls only when the
  websocket is down instead of every four seconds on top of it.
- **Claude Code is ready before you press Enter.** Focusing the input starts the CLI of the next turn on the bridge
  (`POST /conversations/{key}/warm`), with the model, mode, account and MCP servers it will run on, so the first
  message after a pause or a change of settings does not wait for it to boot and resume.
- The update restarts the workspace bridges, which carry the rules (`installer/upgrades/2.3.0.sh`).

## 2.2.0

A real terminal, and a file manager that does what one expects.

### Terminal
- **The Terminal tab is a shell**: your login shell on a real terminal, in the workspace (or the sandbox of the open
  conversation), as the workspace's Linux user, the one Claude Code runs as. A command that asks for a password gets
  it (`php artisan … add` with its prompts no longer fails with "run the command in an interactive shell"), and
  colours, Ctrl-C, `tinker`, `vim`, `htop` and pipes work. It was a list of allowed commands run without a terminal.
- The bridge runs it on a pseudo-terminal of Python's standard library (`bridge/src/terminal.py`, nothing native to
  build; the system step installs `python3`), and the SSH gateway carries it to the browser over its WebSocket, with
  a one-time ticket Studio checks again when it is redeemed. The session survives switching tabs; *New shell* starts
  another when it ends; phones get the key bar of the SSH page. The shell's environment leaves out the bridge's
  token and the API key it hands to conversations; git still answers with the person's token.
- The shortcuts stay, and type their command into the shell. At most `BRIDGE_MAX_SHELLS` (8) shells per workspace.

### Files
- **Upload** files or a whole folder (its tree kept) from the arrow at the top of the tree, from a folder's menu, or
  by dropping them from the computer onto the tree or onto a folder: up to `STUDIO_DRIVE_MAX_UPLOAD_MB` (100) a file
  and a thousand files at a time, in batches. A file already there waits for *Replace* or *Keep the old*.
- **Move** a file or folder by dragging it onto another folder, or with *Move to…* and a folder picker; open editor
  tabs follow it.
- **Compress to zip** next to a file or folder, **Extract here** next to a zip (into the one folder at its top, or a
  folder named after it; never over anything, nothing outside the workspace, refused past `BRIDGE_UNZIP_MAX`, 2 GB
  unpacked), and **Download** a file.

### Updating
- The update restarts every workspace's bridge on the new code (`installer/upgrades/2.2.0.sh`): open conversations
  resume on their next message.

## 2.1.2

Fresh installs work again, on Ubuntu 26.04 too.

- **A fresh install stopped at `composer install`** (`package:discover … returned with error code 1`): 2.1 set how
  long "remember me" lasts by building the sign-in guard as Studio booted, and with it the encrypted session store,
  which needs `APP_KEY`; the installer generates the key only after Composer, so every `artisan` command before it
  failed. The thirty days are now the `remember` option of the web guard (`config/auth.php`, still
  `STUDIO_REMEMBER_MINUTES`), read when the guard is first used. A test boots Studio with no key.
- **A false error about SSH's ports**: on a server whose `/etc/ssh/sshd_config.d/` has no `.conf` file (Ubuntu 26.04),
  the installer printed `ERROR … system.sh:327` twice while reading which ports sshd listens on. It carried on and the
  firewall was right; it no longer says so.
- **Why Composer or npm failed is on screen**: the installer sends their output to `/var/log/studio-install.log`
  like apt's, and shows its last lines when one fails; the updater shows them in its log. Their own `--quiet` used to
  hide the reason, leaving only the exit code.
- **postcss-selector-parser 7.1.6** in place of the 6.0.10 that `@tailwindcss/typography` pins (quadratic parsing of
  long flat selectors, advisory for every version before 7.1.6). It runs only when the assets are built, on Studio's own CSS,
  so no installation was exposed; the built CSS is byte for byte the same.

## 2.1.1

Claude Code's sign-in, kept to the letter of Anthropic's terms for a platform that hosts it.

- **The code goes into the terminal, not into Studio.** The sign-in dialog no longer has a field of its own for
  Anthropic's code: the person pastes it into the terminal where `claude auth login` waits for it (⌘V or Ctrl+V), so
  Studio is the terminal and nothing more, and no part of the exchange passes through a Studio control. The link to
  Anthropic's page is still offered as a button (the one Claude Code prints; clicking it in the terminal works too).
- **Plain words, no social-login look**: the button is *Sign in to Claude Code*, with a terminal icon, and the dialog
  says what runs where. The form says a subscription is the person's own, used by them alone and billed to them.
- **Docs and README** gain *Anthropic's terms*: the operator of an installation accepts the Commercial Terms, one
  account per person billed to that person, a subscription is never shared (a Team or Enterprise plan or API keys for a
  team), nothing in Claude Code is modified or restricted, and Studio is an independent project with no affiliation to
  Anthropic. The installer's summary says the same in a line.
- Error messages of the bridge send people to *Settings → Accounts*, where the page now is.

## 2.1.0

Hardening, for a Studio on the open internet with every token, key and password of the team in it.

### Signing in
- **Two-factor can be required**: *Administration → System → Security* asks it of the administrators or of
  everyone. Whoever must and has not set it up is sent to *Settings → Security* and nowhere else (the two-factor
  components alone answer Livewire), and cannot turn it off; *Administration → People* flags who still has to.
- **Passwords** of twelve characters at least, refused when they appear in the leaked lists (Have I Been Pwned's
  range API: five characters of the hash leave the server, never the password). Changing yours closes your other
  sessions and kills every other remember-me cookie; a session also ends by itself when the password changes
  elsewhere (an administrator's reset).
- **Sign-in attempts**: five a minute per account and address as before, and twenty a minute per address whatever
  the accounts tried. "Remember me" lasts thirty days, not Laravel's four hundred. *Forgot your password?* answers
  the same whether the address is an account or not.
- **The security log**, `storage/logs/security.log`: every sign-in, failed attempt, second factor, passkey, password
  change, door and policy, with the address and browser it came from. The latest of it in *Administration →
  System → Security*.

### The server
- **fail2ban** reads the security log and bans an address from the web ports after ten refusals in a quarter of an
  hour; sshd's jail through the journal. **logrotate** keeps the log half a year.
- **Caddy's admin API** moves from `127.0.0.1:2019`, where any process of the server could reconfigure what serves
  every host, to a socket in `/run/caddy` that only root and caddy enter. The update restarts Caddy once for it.
- **The endpoints for Caddy, the bridges and the SSH gateway** (`/api/tls/ask`, `/api/site-auth`,
  `/api/bridge/*`, `/api/ssh/redeem`) answer the loopback only: 404 from Caddy on `https://studio.<domain>`, and
  404 from the app from any other address (`STUDIO_INTERNAL_LOOPBACK_ONLY=false` for a bridge in a container).
- **Every page** carries `Strict-Transport-Security`, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options`,
  `Referrer-Policy` and a `Content-Security-Policy` (`frame-ancestors 'self'`, `object-src 'none'`, `base-uri` and
  `form-action` to Studio; scripts and styles from Studio; previews from any https host). No `Server` or
  `X-Powered-By` header. The preview pane keeps working: the project hosts' own `frame-ancestors` still let Studio in.
- **Sessions** encrypted in the database, the session cookie named `__Host-studio_session` (a project site on a
  sibling host cannot plant one), the password asked again after an hour on the sensitive pages
  (`AUTH_PASSWORD_TIMEOUT`). The upgrade adds the three to `.env` where missing: everyone signs in again once.

## 2.0

### Databases
- **Tools → Databases**, a database client in the spirit of TablePlus: MySQL, MariaDB, PostgreSQL, SQLite, Redis and
  Valkey, reached from Studio's server directly or through an SSH tunnel. Administrators and developers add
  connections; anybody reaches those shared with their role on a project. It asks for the password again, as the SSH
  terminal does.
- **Connections from a link**: paste `mysql://…`, `postgres://…`, `redis://…`, `rediss://…`, `sqlite+ssh://…` or a
  TablePlus `mariadb+ssh://ssh_user:ssh_pw@ssh_host/user:pw@127.0.0.1/db` (with `?name=…&env=…&tls=…`), or the `DB_` and
  `REDIS_` lines of a Laravel `.env`: the form fills in, and the SSH host of the link becomes one of your SSH
  connections (or reuses the one with the same host, port and user). Each connection copies its own link back.
- **Groups with colours and favourites**, each person's own: the connections shared with you go in your groups too.
  An environment tag on each (local, development, testing, staging, production), as a bar across the client.
- **SSH tunnels** through the SSH page's connections: one OpenSSH master per connection and credential, kept open while
  used, each database forwarded to a Unix socket only Studio's user can open (never a port of 127.0.0.1 a workspace could
  reach); the host key pinned, a new one shown to accept on *Test*. The owner's SSH credential opens the tunnel for the
  members (who reach that database only), or each member's own.
- **Sharing by role**: no access, read, or read and write for clients, PMs and developers of a project; members use the
  owner's database credentials without seeing them. Read only: only statements that read, in a read-only transaction.
  Production: changes locked until unlocked for the session, and every statement that writes asks first. Changes on
  shared and production connections go to Studio's log with who made them.
- **The client**: databases and schemas, tables and views with their size; rows sorted, filtered (=, contains, in,
  null, raw SQL…) and paged; cells edited in place, rows added, edited, copied and deleted (by primary key, `ctid` or
  `rowid`); structure (columns, indexes, foreign keys, checks) and DDL; new tables, columns and indexes, renames, drops
  and truncates as SQL to review before it runs; new and dropped databases.
- **SQL editor**: the selection or everything, one result per statement (1,000 rows shown, all of them exported), the
  failing statement named; history and saved queries per person.
- **Import & export** on a queue of their own (`studio-databases` worker): SQL dumps with `mariadb-dump`/`mysqldump`,
  `pg_dump` or `sqlite3 .dump`, else written by Studio; tables or a query result as CSV or JSON (a zip for several);
  `.sql`/`.sql.gz` run with `mariadb`, `psql` or the host's `sqlite3`, else statement by statement; CSV and JSON rows
  into a table by column name; Redis keys to and from JSON. Exports kept a week to download or save to the drive;
  files from the drive importable.
- **Redis and Valkey**: keys by pattern and type (SCAN), each value by its type to change, TTL, rename, delete; a
  console like `redis-cli`; the server's INFO.
- The installer adds `sqlite3`, `mariadb-client`, `postgresql-client` and the `studio-databases` worker; the demo seeds a
  shop database and connections in groups; docs and screenshots.

### Backups
- **Tools → Backups**, for administrators: every backup in one place, from a folder over SSH or a bucket to a bucket or
  a folder on another host, in any direction (SSH → S3, S3 → S3, S3 → SSH). Each project has the same panel, filtered
  to its own, in a new *Backups* tab.
- **Storage**: S3 buckets (Amazon S3, Johnny, MinIO, Garage, any S3-compatible; the keys of an AWS account of the
  connectors fill the form), folders over SSH reached with the system keys shared with projects (the host key accepted
  on the first check, then required), and a new Johnny bucket with a key of its own in one click. Keys stored encrypted.
- **Three ways**: an *archive* (`.tar.gz` made on the SSH host and streamed to the destination), a *snapshot* (a dated
  copy of every file) or a *mirror* (kept identical). A command before the copy (a database dump), patterns left out.
- **Unlimited schedules** per backup: hourly, daily, some weekdays, monthly or any cron, in the backup's timezone, with
  ready-made plans. The *Schedule* tab: every schedule with its cron and next run, the coming week hour by hour, what
  starts next.
- **Retention**: the latest *n*, plus the newest of each of the last days, weeks, months and years; after each run what
  no rule keeps is deleted at the destination, and each snapshot says which rules keep it.
- **Runs**: live log, size and files, download of an archive (a link valid one hour), restore into any storage, delete.
- Run from Studio's server: `studio:backups` every minute starts what is due; a `studio-backups` worker serves a queue
  of its own (hours per run, one at a time per backup). The installer adds `rclone` and the worker.

### A project's infrastructure, together
- **Overview**: the *Infrastructure* tab opens on a card for each thing attached (a Cipi app's release, load, disk and
  agent; a zone's records; a Boogle project's open exceptions; a Hackly target's findings; a bucket's size; any other
  row's columns), with what needs attention, the MCP servers the chats get, the SSH hosts and the backups.
- **Attach from the project**: *Attach → Pick from an account…* finds the row of any account (Cloudflare, Cipi,
  Boogle, Hackly, Johnny, the clouds) without leaving the project; *Everything but destructive* ticks the usual actions.
- **A Cipi app as a hub**: releases on disk with the live one (from the Cipi agent), deploy history, deploy and roll
  back with the job's output, logs (filtered, paged, refreshed), the `.env` (secrets hidden until shown; set and
  remove keys), the server's load and the app's disk, a database backup, and every other action of the connector.
- **Anonymized database**: a developer asks the Cipi agent's anonymizer for a copy of the production database with the
  personal data replaced, mailed as a download link. The anonymization file (`~/.db/anonymization.json`) is edited in
  a table, started from the server, from the live schema or from a Laravel start, written back over SFTP as the app's
  user (or downloaded, or generated by Cipi from the schema), and audited.
- **MCP, native**: the Cipi agent's MCP server reaches the project's chats as `cipi-<app>` for those who act on the
  app, its token read from the app's `.env` (or typed in); the Cipi server's own MCP server, when an administrator turns
  it on. Both listed in *Settings → MCP servers*. New Cipi actions, grantable per role: releases, disk usage, database
  backup, anonymized copy, generate and audit `anonymization.json`.
- **Remote terminal**: the workspace's *Terminal* switches between *Local* (commands in the workspace) and *Remote*: a
  real shell on the project's SSH hosts through the SSH gateway, with your own credential, after your password, kept
  open while the pane shows something else. An administrator adds a Cipi app's user as an SSH connection of the
  project from the app's *Agent & access*.

## 2.0.0

### The team works in projects, the administrators decide who sees what
- **A role per project**: a person is an administrator, who sees and runs everything, or a member whose role (PM,
  developer, client) is the project's, set in its *Settings → Members & roles*: a developer here may be the PM there
  and a client elsewhere. The chat and the workspace, a new conversation's preset and modes, the project's MCP
  servers, the passwords, folders and SSH connections shared by role, and the infrastructure attached to the project
  all read the role on that project. *Administration → People* says *Administrator* or *Member · <role> by default*,
  the role a new membership starts with; every membership keeps the role its person had until now.
- **Infrastructure attached to projects**: on any connector's page, *Attach to a project…* in a row's menu puts that
  Droplet, server, zone, Cipi app or Boogle project in the project's *Infrastructure* tab, with the roles that see it,
  the roles that act on it and the actions they may run, its child lists' too (a zone's DNS records). Members see that
  row alone, read with the administrators' account, which they never see, and run only what was handed to their role;
  every action is logged with the project resource. A badge on the row says where it is attached.
- **The project is a hub**: tabs in its header for the *Workspace* (as before), the *Repository* (pull requests,
  issues, branches, pipelines and releases of its repository, with the person's own account on its host), the
  *Infrastructure* and the *Access* (passwords, SSH connections and folders tied to it) of the person's role, and the
  *Settings*, for administrators, which leave the dialog of *Administration → Projects* for a page of their own.
- **A key for every project**: new projects get one from their name and six random characters (`api-9usaf9`); the
  name is free and two clients may both have an "API". The key names the site, the previews, the Linux user, the
  databases and the folders, and never changes; existing projects keep theirs.
- **Home**: an inbox across every project: conversations that ask something or failed, finished since last opened,
  working; failed workspaces and sites; and, read after the page, what waits on each git account. New people get the
  three steps that make Studio work for them.

### Accounts and git, simpler
- **Settings → Accounts** (was *Connections*): Claude, Git and SSH keys in one place. Git accounts are added, checked
  and removed there; *Tools → Git* is one dashboard across all of them, whatever their host.
- **Every git host is there**: no installation provider and no git switches any more; `studio:git-provider` is gone.
  `STUDIO_GIT_PROVIDER` only tells the installer the host of the first administrator's token.
- **Service accounts**: in *Administration → Connectors → Git hosting*, the team's own tokens create repositories,
  register webhooks and deploy sites, and keep doing it when an administrator leaves. A project says which account
  deploys it (*Settings → General → Deployed with*); the list of projects shows a personal token in amber.
- **Navigation**: the menu keeps its groups, with *Home* and *Projects* under Studio and one *Git* under
  Tools. A project's tabs sit on a row of their own under its header and scroll sideways on a phone; the
  button that slides the workspace pane over the chat on a tablet, and the phone's tab bar, say *Preview*.
  The conversation list is as tight as in 1.0 again (the delete button's tooltip took a line under each).


### The agent sees, delegates and works apart
- **A browser for the agent**: every chat gets Playwright MCP, a headless Chromium on the server,
  as the MCP server `browser`, signed in to the preview it works on with the person's own pass for
  that host (the same gatekeeper and access rules as a person). Claude opens pages, takes
  screenshots, reads the console and failed requests; looking never asks, clicking and typing ask
  unless edits are allowed. On by default, per project in *Project settings → Agent*.
- **Screenshots in the chat**: images in tool results (a browser screenshot, a picture Claude read)
  are kept on Studio's disk, shown as thumbnails under their tool call and full size on a click,
  served only to who may read the conversation, and removed with it.
- **Subagents as cards**: each subagent is a card with its status, steps, time, screenshots and
  report; those started together sit side by side. Studio adds two of its own (`code-reviewer`,
  and `browser-qa` with the browser) and a paragraph of context about the preview and the sandbox;
  the repository's `.claude/agents` still apply.
- **Conversations in a sandbox** (*New → Conversation in a sandbox*): a git worktree of the
  person's workspace on its own branch (`sandbox/<handle>-<id>`), with a copy of the workspace's
  database, its own build and preview host (`<handle>-<project>--c<id>.<domain>`). Several run at
  once without touching the workspace or each other; the Preview, Changes, Terminal and Files tabs
  follow the open conversation. *Merge into my workspace* commits and merges the branch (all or
  nothing), *Push the branch* pushes it for a pull request, *Remove* keeps the conversation to read.
  Queues run inline there, no scheduler or Reverb. Up to 3 per person by default.
- **A more readable Changes tab**: each file has an icon in the colour of its kind (PHP, Blade,
  JS/TS, CSS, config, docs, images, data, scripts…), its name in the colour of what happened to it
  (modified, new, deleted and struck through, renamed, in conflict) and the lines it adds and
  removes, with a five-block bar as on GitHub (needs the bridge of this release).

### Infrastructure
- **Connectors** for the clouds and services the servers run on, driven through their APIs, each
  with any number of accounts: **AWS** (EC2 instances, key pairs, security groups, Elastic IPs,
  EBS volumes, AMIs; every kind of Lightsail resource: instances, snapshots, static IPs, disks, key
  pairs, databases, load balancers, container services, buckets, DNS, distributions, certificates,
  alarms, operations; RDS, S3, Route 53, CloudFront, the cost of the month), **DigitalOcean**
  (Droplets, domains, firewalls, volumes, reserved IPs, load balancers, databases, App Platform,
  Kubernetes), **Hetzner** Cloud (servers, firewalls, volumes, IPs, networks, load balancers,
  snapshots, certificates, DNS), **Cloudflare** (zones, DNS, purge, SSL and security settings,
  Workers, Pages, R2, tunnels), **Cipi** servers (status, apps with deploy, rollback, SSL, aliases,
  `.env`, Artisan and logs, databases, services, SSH keys, PHP), **Boogle** (exceptions, projects,
  groups) and **Hackly** (posture, findings and triage, targets, repositories, scans, penetration
  tests).
- *Administration → Connectors* turns each one on. Connectors are for the administrators only:
  enabled ones show under *Infrastructure* in their menu, and no other role sees them. Administrators add the
  accounts, checked against the provider and stored encrypted; the pages ask for the password
  again, and every action is logged with who did it. AWS requests are signed with Signature
  Version 4 by Studio itself, no SDK. The docs (*Infrastructure*) say for each provider which token
  to create, where and with which permissions, and walk through the usual tasks. Nothing to do by
  hand on update: the migration runs with it and every connector starts off.

### Git hosting
- **Tools → Git**: one dashboard, across every account and host, of what waits for you on the
  git hosts (pull requests asking for your review, your own, issues and work items assigned to
  you, notifications and to-dos) and every repository with its pull requests, issues, branches,
  pipelines (Actions, GitLab CI, Bitbucket Pipelines, Azure Pipelines) and releases. Read a pull
  request with its conversation and its diff, comment, approve or request changes, ask for
  reviewers, merge (merge commit, squash, rebase; GitLab auto-merge, Azure auto-complete), close
  and reopen; create repositories, branches, pull requests, issues and releases; start, retry and
  cancel pipelines. Titles open the provider in a new tab.
- **Personal accounts**: everyone adds their own, as many as they work with and on any host,
  each with the name and email its commits carry (from the provider when left empty). Nobody
  else sees them; they live in *Settings → Accounts → Git*. The token a person had saved in 1.1
  becomes their first account, on the host the installer was given.
- Lists that follow a provider's "next page" link no longer read the first page again (Boogle,
  DigitalOcean, Hackly).

### Accounts and groups
- **Projects on any git host**: the project form picks a service account or one of the
  administrator's git accounts (the address typed in chooses the one on its host); that account
  creates or reads the repository, registers the push webhook and deploys the site. Webhooks are
  verified by the host of each project's repository.
- **The git identity follows the account**: a workspace clones, commits and pushes with the
  person's account on the host of its repository (a client's GitLab, the company's GitHub, a
  personal one) and its name and email in the clone's `git config`; the agent's CLI gets that
  token, and the CLI of a host other than the installer's is installed the first time it is
  needed.
- **Several Claude accounts per person**: subscriptions (each signed in with Claude Code's own
  sign-in in a folder of its own in the person's home, sharing sessions, agents and skills) and
  API keys, side by side in *Settings → Accounts*, one of them the default; the plan's usage is
  kept per account. The account goes with every message, so a change needs no restart, and an API
  key is no longer left in the workspace.
- **Groups of projects**, each person's own (Personal, Open source, Work, Clients…), in the order
  they give them: a group picks the Claude account and the git account of its projects (a git
  account only where the repository lives on its host), a project may pick others. Every card says
  what the project runs on and why; changing a git account restarts only the workspaces it moves.
- The account a person had in *Settings → Connections* (1.1) becomes their first Claude account and
  their default; their git token, their first git account (see Git hosting). Their handle no
  longer depends on a git login: it is given once, from the first git account or the e-mail.

### Server
- The system step installs Playwright MCP (pinned in `requirements.env`) and its Chromium in
  `/usr/local/lib/studio/browsers`, with an AppArmor profile so Chromium keeps its sandbox on
  Ubuntu 24.04+. New helper commands `sandbox-create` and `sandbox-delete`; `workspace-delete`
  removes the workspace's sandboxes. `installer/upgrades/2.0.0.sh` gives every bridge its new
  variables and restarts it.
- The helper's `claude-status`, `claude-login` and `claude-logout` take the folder of a Claude
  account; new `claude-forget` (removes one, never following its links) and `git-cli <provider>`;
  `workspace-env` also re-applies the commit identity. Claude Code's managed settings deny reading
  `~/.claude-*` too (patched in place on existing servers).

### Password manager
- **Shared folders**: *Sharing* in a folder's menu shares it as an item is shared, with a project for the
  roles ticked and with single people, to view or to edit; its items, the folders inside it and what is added
  later go with it. Who receives it finds it under *Shared folders*; who may edit changes the items and adds
  new ones, which stay the owner's. A project's folder shows under the project and in its *Access* tab, and an
  item's sharing table says which folder brings it to whom.

### Johnny
- **A connector for [Johnny](https://johnny.web.ap.it)**, S3-compatible storage on one's own server, through its
  panel's API, any number of panels: buckets, the keys that reach each with their permissions (give or take read,
  write, owner), keys (the secret shows once), and a bucket with its own key and the `.env` lines of a Laravel `s3`
  disk in one step. Turned on in *Administration → Connectors*; a bucket attaches to a project like anything else.

### Domain and visibility
- **`studio-domain`**, root's tool for the domain on the server: `status` (the domain, whether the wildcard
  points here, every certificate Caddy keeps with its days left, issuer and whether a host is still served),
  `check [domain]`, `change <domain>`, `renew [host|all]`, `prune`. `change` moves the dashboard and every
  site, preview and sandbox to the new domain (their Caddy hosts, the `APP_URL`/`REVERB_HOST` of their `.env`,
  the rows of the database) and registers every push webhook again; a backup of every file goes to
  `/var/backups/studio-domain`, and a step that fails puts everything back. Passkeys belong to the old host:
  people add them again.
- **A hidden dashboard**: *Administration → System → Domain & visibility* switches `studio.<domain>` from public
  to hidden. Hidden, whoever is not signed in gets the page of an unknown address, on every path, and the
  welcome page of unknown names no longer links to Studio. People come in through a secret link (shown there,
  with a new account's password, and to root by `studio-recover door`), once per browser; a signed-in session
  and a good password reset link are enough too. `studio-recover public|hidden` switches it from the server.

- **Clients' domains**: *Administration → Domains* takes any other domain (with its subdomains or not), shows the
  records to create, and accepts it once its DNS points at this server; checked again every day, one that stops
  pointing here gets no new certificate. In a project's *Settings → Server → Addresses*, the site goes at such a
  domain or a subdomain of it (`staging.client.com`), with `<key>.<domain>` kept for the team, and the previews and
  sandboxes under it (`<person>-<key>.client.com`); the server moves the site, every workspace and their `APP_URL`.
  Studio now finds a host by the addresses it keeps, on whatever domain, and the helper checks every host it is given.
- **Public sites**: a project's *Settings → Who opens the hosts* makes the site public, or the site and every
  workspace preview and sandbox: no Studio login, anyone with the address gets in. Off by default; the address lists
  still apply, and `/larapilot` always asks for the login. A public host shows no debug page: the site gets
  `APP_DEBUG=false`, public previews and sandboxes run as `APP_ENV=staging`, `APP_DEBUG=false`, and go back to
  `local` with debug behind the login.

### Fixed
- Creating a workspace stopped on the server with `studio-admin stopped (exit 1) at: [ -n "$claude_api_key" ]`
  for everyone without an API key: Studio sends the key empty since it goes with each turn, and the empty test
  ended the helper's function under `set -e`. The helper of this release writes the workspace's environment
  whether a key is sent, sent empty or not sent (`tests/installer/studio-admin.test.sh`).

### Upgrading from 1.1
Nothing to do by hand: the update migrates (every membership keeps the role its person had, the
installation's git provider becomes nothing more than the host of the first administrator's token) and
gives every bridge its new variables (`installer/upgrades/2.0.0.sh`). Existing projects keep their keys
and their hosts. Worth doing once it is live: add a service account in *Administration → Connectors →
Git hosting* and choose it in each project's *Settings → General*, then attach the servers and zones
of each project from the connectors' pages.

## 1.1.0

### Tools
- **SSH terminal** (*Tools → SSH terminal*, administrators and developers): saved connections with
  favourites, any number of terminals at once (tabs or side by side), Ed25519 and RSA keys generated
  or imported (OpenSSH, PEM, PuTTY, with passphrase), passwords, host keys accepted on first use and
  refused when they change. A connection tied to a project shows up for its administrators and
  developers, who connect with a key or password of their own: credentials are never shared.
  Runs through a new service, `studio-ssh` (`ssh-gateway/`), behind Caddy at `/ssh/ws`.
- **Password manager** (*Tools → Password manager*): nested folders, items encrypted (username,
  password, notes, TOTP with the live code), a password generator. An item is tied to a project for
  the roles ticked (client, PM, developer) and shared with single people, to view or to edit; a
  table shows who sees it and why.
- **Drive** (*Tools → Drive*): folders and files, upload by button or drag and drop with progress.
  A folder tied to a project opens by role, to view or to view and edit, down the tree;
  administrators see everything, clients create nothing. *Copy / Move into the workspace* sends
  files, a selection or whole folders into the person's workspace of that project.

### Claude
- **Sign in with Claude**: a Pro or Max subscription is the person's own `claude auth login` of the
  unmodified Claude Code, in their own home on the server (`/home/ws-<handle>`, shared by all their
  workspaces). Studio never sees, stores or forwards it, as Anthropic's terms require of a platform
  that hosts Claude Code. Stored `setup-token`s are dropped: people sign in again once.
- **One account or the other**, chosen in *Settings → Connections*: the subscription or an API key.
  Signing in replaces a key, saving a key signs the subscription out on the server. An API key is kept
  apart from Claude Code's own variable and handed over by the bridge; with the subscription no key
  is left in the workspace.

### Everywhere
- **Public uuids**: links, buttons, pickers and broadcast channels carry uuids, never sequential ids.
  Old links with a number (`/p/<project>/c/5`) no longer open.
- **Live pages**: the workspace badge follows the status (Reverb, and polling while it moves); the
  chat gets its messages live (the Echo event name was wrong: it only polled); the projects list,
  *Administration → Projects* and *Administration → System* refresh on their own; System follows an
  update through the maintenance of its switch and reloads onto the new release.
- **Chat status bar**: compact chips for the state, the Claude account (an API key stands out, with
  the estimated cost of the last turn; a subscription shows the plan's usage as `/usage` does, the
  five-hour window and the week in percent with their resets, never a cost), the model as people say it (*Default · Haiku 4.5*),
  the effort and the mode; a click opens *Model & mode*. The model a conversation chose is no longer
  overwritten by the one Claude Code reports.
  The percentages are asked of Claude Code after a turn (`get_usage`, at most once a minute per
  conversation), which reads them with its own credentials; its rate-limit events alone carry a
  percentage only near a threshold.
- **Conversation dots** follow the conversations: the list on the left was drawn once and never
  moved. Amber and pulsing while Claude works, blue with a ring when it asks a question or a
  permission, red when it failed, green when it finished since you last opened it, grey otherwise.
- **Delete a conversation**: the bin next to it in the list, after a confirmation that names it. Its
  messages go with it; a Claude Code still running for it is stopped (the bridge's new
  `DELETE /conversations/{id}`). Only its owner can: not even an administrator.
- **Phones and tablets**: the project opens one panel at a time on a phone (*Conversations*, *Chat*,
  *Workspace* in a tab bar), and on a tablet the workspace pane (preview, changes, terminal, files)
  slides over the chat instead of being missing below 1280px. Tables become cards on a phone, the
  controls that appeared on hover stay visible on touch screens, the SSH terminal gets a key bar (Esc,
  Tab, Ctrl, arrows…). The desktop layout is unchanged.
- **Terminal tab**: colours (ANSI) instead of escape codes; git, Composer, artisan and the test tools
  are asked for colour; characters split across chunks arrive whole.

### Server
- **Nightly server update** (`studio-update system`, an hour before Studio's own update, or
  *Administration → System → Update the server now*): every package and tool to its newest version,
  `apt full-upgrade` (Ubuntu, every PHP and its extensions, Caddy, MariaDB, PostgreSQL, redis, Node
  within its major, the provider's CLI), Composer, Claude Code, glab; then needrestart, Studio's
  services and its health check. The System page lists what changed and whether a new kernel needs a
  reboot; `SYSTEM_REBOOT=1` in `/etc/studio/studio.env` reboots by itself. A switch turns it off.
- **Project timezone** (*Administration → Projects → Settings → Server*): `APP_TIMEZONE` of the site
  and of every preview, `TZ` of the workspaces (Claude and the terminal), UTC by default. Repositories
  Studio creates read it in `config/app.php`; an existing one needs `env('APP_TIMEZONE', 'UTC')` there.
- **TLS certificates** are checked in the same run (`studio-update certificates` alone): one Caddy left
  late is renewed on the spot, one it could not renew shows up on the System page.

### Upgrading from 1.0
Nothing to do by hand: the update installs the SSH gateway and its Caddy route, migrates, moves the
workspaces' Claude variables and restarts their bridges (`installer/upgrades/1.1.0.sh`). Whoever used
a subscription signs in again in *Settings → Connections*.

## 1.0.0

First release.
