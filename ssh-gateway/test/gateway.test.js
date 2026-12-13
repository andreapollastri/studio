import test from 'node:test';
import assert from 'node:assert/strict';
import ssh2 from 'ssh2';
import WebSocket from 'ws';
import { spawn as spawnReal } from 'node:child_process';
import { createGateway, CLOSE } from '../src/server.js';
import { fingerprint } from '../src/session.js';
import { gatewayToken, loadConfig } from '../src/config.js';

const { Server, utils } = ssh2;

const hostKey = utils.generateKeyPairSync('ed25519');
const clientKey = utils.generateKeyPairSync('ed25519');
const hostFingerprint = fingerprint(utils.parseKey(hostKey.public).getPublicSSH());

/** A real SSH server on a free port: the key above or password "secret"; the shell echoes. */
async function sshServer() {
  const allowed = utils.parseKey(clientKey.public);
  const server = new Server({ hostKeys: [hostKey.private] }, (client) => {
    client.on('error', () => {}); // a refused host key drops the connection from the client side
    client.on('authentication', (ctx) => {
      if (ctx.method === 'password' && ctx.username === 'deploy' && ctx.password === 'secret') return ctx.accept();
      if (ctx.method === 'publickey' && ctx.key.algo === allowed.type && ctx.key.data.equals(allowed.getPublicSSH())) {
        if (!ctx.signature) return ctx.accept();
        return allowed.verify(ctx.blob, ctx.signature, ctx.hashAlgo) ? ctx.accept() : ctx.reject();
      }
      ctx.reject(['publickey', 'password']);
    });
    client.on('ready', () => {
      client.on('session', (accept) => {
        const session = accept();
        session.on('pty', (ok, reject, info) => { server.lastPty = info; ok?.(); });
        session.on('window-change', (ok, reject, info) => { server.lastWindow = info; ok?.(); });
        session.on('shell', (ok) => {
          const stream = ok();
          stream.write('welcome è\r\n');
          stream.on('data', (data) => stream.write(`echo:${data}`));
        });
      });
    });
  });
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  return server;
}

async function gateway(target, overrides = {}) {
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0' }), origin: '', ...overrides };
  const redeem = async (ticket) => (ticket === 'good' ? target() : null);
  const server = createGateway(config, { redeem });
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  return server;
}

function open(server, ticket, headers = {}, query = '') {
  const ws = new WebSocket(`ws://127.0.0.1:${server.address().port}/ssh/ws?ticket=${ticket}&cols=100&rows=30${query}`, { headers });
  const messages = [];
  const waiters = [];
  ws.on('message', (raw) => {
    const message = JSON.parse(raw.toString());
    messages.push(message);
    for (const w of [...waiters]) if (w.test(message, messages)) { waiters.splice(waiters.indexOf(w), 1); w.resolve(message); }
  });
  const closed = new Promise((resolve) => ws.on('close', (code) => resolve(code)));
  const until = (test) => {
    const found = messages.find((m) => test(m, messages));
    return found ? Promise.resolve(found) : new Promise((resolve) => waiters.push({ test, resolve }));
  };
  const output = () => messages.filter((m) => m.type === 'data').map((m) => m.data).join('');
  return { ws, messages, until, closed, output, send: (m) => ws.send(JSON.stringify(m)) };
}

test('the token is derived from APP_KEY the same way as on the PHP side', () => {
  // php -r "echo hash_hmac('sha256', 'studio-ssh-gateway', 'base64:abc');"
  assert.equal(gatewayToken('base64:abc'), '3cbfdfe372730db4a31a4aa64b773622c18352b46de851cf894f0f5238604d32');
  assert.equal(loadConfig({ APP_KEY: 'base64:abc', APP_URL: 'https://studio.example.com/' }).origin, 'https://studio.example.com');
  assert.throws(() => loadConfig({}));
});

test('a new host waits for its key to be accepted, then the shell runs both ways', async (t) => {
  const ssh = await sshServer();
  const gw = await gateway(() => ({ user_id: 1, host: '127.0.0.1', port: ssh.address().port, username: 'deploy', auth: 'key', private_key: clientKey.private }));
  t.after(() => { gw.close(); ssh.close(); });

  const s = open(gw, 'good');
  const prompt = await s.until((m) => m.type === 'hostkey');
  assert.equal(prompt.fingerprint, hostFingerprint);
  s.send({ type: 'hostkey', accept: true });

  await s.until((m) => m.type === 'status' && m.state === 'ready');
  await s.until(() => s.output().includes('welcome è'));
  assert.deepEqual([ssh.lastPty.cols, ssh.lastPty.rows, ssh.lastPty.term], [100, 30, 'xterm-256color']);

  s.send({ type: 'data', data: 'ls\r' });
  await s.until(() => s.output().includes('echo:ls'));

  s.send({ type: 'resize', cols: 120, rows: 40 });
  await new Promise((r) => setTimeout(r, 100));
  assert.deepEqual([ssh.lastWindow.cols, ssh.lastWindow.rows], [120, 40]);

  s.ws.close();
  await s.closed;
});

test('a known host key connects straight away, a changed one is refused', async (t) => {
  const ssh = await sshServer();
  let hostKeyOnFile = hostFingerprint;
  const gw = await gateway(() => ({ user_id: 1, host: '127.0.0.1', port: ssh.address().port, username: 'deploy', auth: 'password', password: 'secret', host_key: hostKeyOnFile }));
  t.after(() => { gw.close(); ssh.close(); });

  const ok = open(gw, 'good');
  await ok.until((m) => m.type === 'status' && m.state === 'ready');
  assert.ok(!ok.messages.some((m) => m.type === 'hostkey'));
  ok.ws.close();

  hostKeyOnFile = 'SHA256:somethingelse';
  const changed = open(gw, 'good');
  const error = await changed.until((m) => m.type === 'error');
  assert.match(error.message, /host key .* changed/);
  await changed.closed;
  assert.equal(changed.messages.filter((m) => m.type === 'error').length, 1);
});

test('a wrong password and a bad ticket end with a reason', async (t) => {
  const ssh = await sshServer();
  const gw = await gateway(() => ({ user_id: 1, host: '127.0.0.1', port: ssh.address().port, username: 'deploy', auth: 'password', password: 'nope', host_key: hostFingerprint }));
  t.after(() => { gw.close(); ssh.close(); });

  const wrong = open(gw, 'good');
  assert.match((await wrong.until((m) => m.type === 'error')).message, /Authentication failed/);
  await wrong.closed;

  const bad = open(gw, 'spent');
  assert.match((await bad.until((m) => m.type === 'error')).message, /ticket/);
  assert.equal(await bad.closed, CLOSE.badTicket);
});

test('another origin and too many sessions are refused', async (t) => {
  const ssh = await sshServer();
  const gw = await gateway(() => ({ user_id: 7, host: '127.0.0.1', port: ssh.address().port, username: 'deploy', auth: 'password', password: 'secret', host_key: hostFingerprint }), { origin: 'https://studio.example.com', maxPerUser: 1 });
  t.after(() => { gw.close(); ssh.close(); });

  const evil = open(gw, 'good', { origin: 'https://evil.example.com' });
  assert.equal(await evil.closed, CLOSE.forbiddenOrigin);

  const first = open(gw, 'good', { origin: 'https://studio.example.com' });
  await first.until((m) => m.type === 'status' && m.state === 'ready');
  const second = open(gw, 'good', { origin: 'https://studio.example.com' });
  assert.equal(await second.closed, CLOSE.tooMany);
  first.ws.close();
  await first.closed;
});

/** A page that leaves without closing its session: the WebSocket goes, the shell stays. */
async function leave(page) {
  page.ws.close();
  await page.closed;
  await new Promise((r) => setTimeout(r, 50));
}

test('a shell outlives its page: the page comes back with its token and gets what it missed', async (t) => {
  const ssh = await sshServer();
  const gw = await gateway(() => ({ user_id: 1, connection_id: 5, host: '127.0.0.1', port: ssh.address().port, username: 'deploy', auth: 'password', password: 'secret', host_key: hostFingerprint }));
  t.after(() => { gw.close(); ssh.close(); });

  const first = open(gw, 'good');
  const { resume } = await first.until((m) => m.type === 'session');
  assert.match(resume, /^[A-Za-z0-9_-]{32}$/);
  first.send({ type: 'data', data: 'make build\r' });
  await first.until(() => first.output().includes('echo:make build'));
  await leave(first);

  const back = open(gw, 'good', {}, `&resume=${resume}`);
  const replay = await back.until((m) => m.type === 'replay');
  assert.match(replay.data, /welcome è[\s\S]*echo:make build/);
  assert.ok(back.messages.some((m) => m.type === 'status' && m.state === 'ready'));
  assert.equal(back.messages.find((m) => m.type === 'session').resume, resume);
  back.send({ type: 'data', data: 'ls\r' });
  await back.until(() => back.output().includes('echo:ls'));

  // the person closes it: it ends, and the token is worth nothing
  back.send({ type: 'close' });
  await back.closed;
  const late = open(gw, 'good', {}, `&resume=${resume}`);
  assert.equal(await late.closed, CLOSE.gone);
});

test('only the same person, on the same connection, takes a session back; a newer page takes it over', async (t) => {
  const ssh = await sshServer();
  let who = { user_id: 1, connection_id: 5 };
  const gw = await gateway(() => ({ ...who, host: '127.0.0.1', port: ssh.address().port, username: 'deploy', auth: 'password', password: 'secret', host_key: hostFingerprint }));
  t.after(() => { gw.close(); ssh.close(); });

  const first = open(gw, 'good');
  const { resume } = await first.until((m) => m.type === 'session');
  await leave(first);

  who = { user_id: 2, connection_id: 5 };
  assert.equal(await open(gw, 'good', {}, `&resume=${resume}`).closed, CLOSE.gone);
  who = { user_id: 1, connection_id: 6 };
  assert.equal(await open(gw, 'good', {}, `&resume=${resume}`).closed, CLOSE.gone);
  assert.equal(await open(gw, 'spent', {}, `&resume=${resume}`).closed, CLOSE.badTicket);

  who = { user_id: 1, connection_id: 5 };
  const tab = open(gw, 'good', {}, `&resume=${resume}`);
  await tab.until((m) => m.type === 'replay');
  const other = open(gw, 'good', {}, `&resume=${resume}`);
  await other.until((m) => m.type === 'replay');
  assert.equal(await tab.closed, CLOSE.takenOver);
  other.send({ type: 'data', data: 'pwd\r' });
  await other.until(() => other.output().includes('echo:pwd'));
  other.send({ type: 'close' });
  await other.closed;
});

test('a session nobody comes back to ends after the wait, and waiting ones count toward the limit', async (t) => {
  const ssh = await sshServer();
  const gw = await gateway(() => ({ user_id: 1, connection_id: 5, host: '127.0.0.1', port: ssh.address().port, username: 'deploy', auth: 'password', password: 'secret', host_key: hostFingerprint }), { linger: 300, maxPerUser: 1 });
  t.after(() => { gw.close(); ssh.close(); });

  const first = open(gw, 'good');
  const { resume } = await first.until((m) => m.type === 'session');
  await leave(first);
  assert.equal(await open(gw, 'good').closed, CLOSE.tooMany);

  await new Promise((r) => setTimeout(r, 400));
  assert.equal(await open(gw, 'good', {}, `&resume=${resume}`).closed, CLOSE.gone);
  const fresh = open(gw, 'good');
  await fresh.until((m) => m.type === 'status' && m.state === 'ready');
  fresh.send({ type: 'close' });
  await fresh.closed;
});

test('without a wait a shell ends with its page, and the replay keeps whole lines of the tail', async (t) => {
  const ssh = await sshServer();
  const target = () => ({ user_id: 1, connection_id: 5, host: '127.0.0.1', port: ssh.address().port, username: 'deploy', auth: 'password', password: 'secret', host_key: hostFingerprint });
  const off = await gateway(target, { linger: 0 });
  const small = await gateway(target, { replayChars: 40 });
  t.after(() => { off.close(); small.close(); ssh.close(); });

  const once = open(off, 'good');
  await once.until((m) => m.type === 'status' && m.state === 'ready');
  assert.ok(!once.messages.some((m) => m.type === 'session'));
  once.ws.close();

  const page = open(small, 'good');
  const { resume } = await page.until((m) => m.type === 'session');
  for (const line of ['one-line-of-output\r', 'two-line-of-output\r', 'three-line-of-output\r']) page.send({ type: 'data', data: line });
  await page.until(() => page.output().includes('echo:three'));
  await leave(page);
  const back = open(small, 'good', {}, `&resume=${resume}`);
  const { data } = await back.until((m) => m.type === 'replay');
  assert.ok(data.length <= 40, data);
  assert.ok(data.endsWith('echo:three-line-of-output\r'), JSON.stringify(data));
  back.send({ type: 'close' });
  await back.closed;
});

test('a claude-login ticket runs the helper\'s sign-in for that person and relays the terminal both ways', async (t) => {
  let launched;
  const spawn = (bin, args) => {
    launched = [bin, ...args];
    // a stand-in for `claude auth login`: shows a prompt, echoes the pasted code, exits 0
    return spawnReal(process.execPath, ['-e', `
      process.stdout.write('Paste code here if prompted > ');
      process.stdin.once('data', (d) => { process.stdout.write('\\nLogin successful: ' + d.toString().trim() + '\\n'); process.exit(0); });
    `]);
  };
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0', SSH_GATEWAY_HELPER: '/usr/local/sbin/studio-admin' }), origin: '' };
  const gw = createGateway(config, { redeem: async (ticket) => (ticket === 'good' ? { kind: 'claude-login', user_id: 3, handle: 'ada' } : null), spawn });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  await s.until(() => s.output().includes('Paste code here'));
  assert.deepEqual(launched, ['sudo', '-n', '/usr/local/sbin/studio-admin', 'claude-login', 'ada', '100', '30']);

  s.send({ type: 'data', data: 'abc123\r' });
  const exit = await s.until((m) => m.type === 'exit');
  assert.equal(exit.code, 0);
  assert.match(s.output(), /Login successful: abc123/);
  await s.closed;
});

test('a claude-login ticket for another Claude account of the person signs in to its own folder', async (t) => {
  let launched;
  const spawn = (bin, args) => {
    launched = [bin, ...args];
    return spawnReal(process.execPath, ['-e', 'process.exit(0)']);
  };
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0', SSH_GATEWAY_HELPER: '/usr/local/sbin/studio-admin' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'claude-login', user_id: 3, handle: 'ada', dir: '.claude-work' }), spawn });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  await s.until((m) => m.type === 'exit');
  assert.deepEqual(launched, ['sudo', '-n', '/usr/local/sbin/studio-admin', 'claude-login', 'ada', '100', '30', '.claude-work']);
  await s.closed;
});

test('a claude-login ticket with a folder outside the person\'s Claude ones is refused before anything runs', async (t) => {
  let ran = false;
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'claude-login', user_id: 3, handle: 'ada', dir: '../.ssh' }), spawn: () => { ran = true; } });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  assert.match((await s.until((m) => m.type === 'error')).message, /no place/);
  await s.closed;
  assert.equal(ran, false);
});

test('a cursor-login ticket runs the helper\'s sign-in for that subscription\'s folder and relays the terminal', async (t) => {
  let launched;
  const spawn = (bin, args) => {
    launched = [bin, ...args];
    return spawnReal(process.execPath, ['-e', `
      process.stdout.write('Open https://cursor.com/loginDeepControl?challenge=abc123def456 to sign in\\n');
      setTimeout(() => process.exit(0), 20);
    `]);
  };
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0', SSH_GATEWAY_HELPER: '/usr/local/sbin/studio-admin' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'cursor-login', user_id: 3, handle: 'ada', dir: '.cursor-work' }), spawn });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  await s.until((m) => m.type === 'exit');
  assert.deepEqual(launched, ['sudo', '-n', '/usr/local/sbin/studio-admin', 'cursor-login', 'ada', '100', '30', '.cursor-work']);
  assert.match(s.output(), /cursor\.com\/loginDeepControl/);
  await s.closed;
});

test('a cursor-login ticket for the first subscription omits the default folder', async (t) => {
  let launched;
  const spawn = (bin, args) => {
    launched = [bin, ...args];
    return spawnReal(process.execPath, ['-e', 'process.exit(0)']);
  };
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0', SSH_GATEWAY_HELPER: '/usr/local/sbin/studio-admin' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'cursor-login', user_id: 3, handle: 'ada' }), spawn });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  await s.until((m) => m.type === 'exit');
  assert.deepEqual(launched, ['sudo', '-n', '/usr/local/sbin/studio-admin', 'cursor-login', 'ada', '100', '30']);
  await s.closed;
});

test('a cursor-login ticket in development runs agent login on this computer, not the helper', async (t) => {
  let launched;
  const spawn = (bin, args, options) => {
    launched = { bin, args, env: options?.env ?? {} };
    return spawnReal(process.execPath, ['-e', 'process.stdout.write("Starting login process\\n"); process.exit(0)']);
  };
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0', SSH_GATEWAY_HELPER: '/usr/local/sbin/studio-admin' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'cursor-login', user_id: 3, dir: '.cursor-work', local: true }), spawn });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  await s.until((m) => m.type === 'exit');
  assert.equal(launched.bin, 'python3');
  assert.ok(launched.args.includes('agent'));
  assert.ok(launched.args.includes('login'));
  assert.equal(launched.args.includes('studio-admin'), false);
  assert.equal(launched.env.NO_OPEN_BROWSER, '1');
  assert.match(launched.env.CURSOR_CONFIG_DIR, /\.cursor-work$/);
  assert.match(s.output(), /Starting login process/);
  await s.closed;
});

test('a local cursor-login whose agent is missing says so instead of leaving the terminal empty', async (t) => {
  const spawn = () => spawnReal(process.execPath, ['-e', 'process.exit(127)']);
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'cursor-login', user_id: 3, dir: '.cursor', local: true }), spawn });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  await s.until((m) => m.type === 'exit');
  assert.match(s.output(), /not installed/);
  await s.closed;
});

test('a cursor-login ticket with a folder outside the person\'s Cursor ones is refused before anything runs', async (t) => {
  let ran = false;
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'cursor-login', user_id: 3, handle: 'ada', dir: '../.ssh' }), spawn: () => { ran = true; } });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  assert.match((await s.until((m) => m.type === 'error')).message, /no place/);
  await s.closed;
  assert.equal(ran, false);
});

test('a claude-login ticket without a valid home name is refused before anything runs', async (t) => {
  let ran = false;
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'claude-login', user_id: 3, handle: '../root' }), spawn: () => { ran = true; } });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  assert.match((await s.until((m) => m.type === 'error')).message, /no home/);
  await s.closed;
  assert.equal(ran, false);
});

test('a workspace-shell ticket opens the shell of that workspace\'s bridge and relays it both ways, with the size', async (t) => {
  // the real bridge, on a temporary workspace, with /bin/sh as the shell
  const { createServer: createBridge } = await import('../../bridge/src/server.js');
  const { mkdtemp } = await import('node:fs/promises');
  const { tmpdir } = await import('node:os');
  const { join } = await import('node:path');
  const bridge = createBridge({ host: '127.0.0.1', port: 0, token: 'bridge-secret', workspaceDir: await mkdtemp(join(tmpdir(), 'gw-shell-')), claudeBin: 'claude', idleTtl: 60, flushInterval: 10, maxBodyBytes: 1024 * 1024, fileMaxBytes: 1024, maxShells: 2, shell: '/bin/sh', log: false });
  await new Promise((resolve) => bridge.listen(0, '127.0.0.1', resolve));
  t.after(() => bridge.shutdown());
  const bridgeUrl = `http://127.0.0.1:${bridge.address().port}`;

  const gw = await gateway(() => ({ kind: 'workspace-shell', user_id: 3, bridge_url: bridgeUrl, bridge_token: 'bridge-secret', sandbox: null }));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  await s.until((m) => m.type === 'status');
  s.send({ type: 'data', data: 'printf "Password: "; read -r answer; echo "got:$answer"; stty size\r' });
  await s.until(() => s.output().includes('Password: '));
  s.send({ type: 'data', data: 'hunter2\r' });
  await s.until(() => s.output().includes('got:hunter2') && s.output().includes('30 100'));
  s.send({ type: 'resize', cols: 132, rows: 43 });
  s.send({ type: 'data', data: 'stty size; exit 5\r' });
  const exit = await s.until((m) => m.type === 'exit');
  assert.equal(exit.code, 5);
  assert.match(s.output(), /43 132/);
  await s.closed;
});

test('a workspace-shell ticket is followed to a loopback bridge only, and a refusal is told', async (t) => {
  const elsewhere = await gateway(() => ({ kind: 'workspace-shell', user_id: 3, bridge_url: 'http://10.0.0.5:4455', bridge_token: 'x' }));
  t.after(() => elsewhere.close());
  const s = open(elsewhere, 'good');
  assert.match((await s.until((m) => m.type === 'error')).message, /no bridge/);
  await s.closed;

  const { createServer: createBridge } = await import('../../bridge/src/server.js');
  const bridge = createBridge({ host: '127.0.0.1', port: 0, token: 'bridge-secret', workspaceDir: process.cwd(), claudeBin: 'claude', idleTtl: 60, flushInterval: 10, maxBodyBytes: 1024, fileMaxBytes: 1024, maxShells: 2, log: false });
  await new Promise((resolve) => bridge.listen(0, '127.0.0.1', resolve));
  t.after(() => bridge.shutdown());
  const wrong = await gateway(() => ({ kind: 'workspace-shell', user_id: 3, bridge_url: `http://127.0.0.1:${bridge.address().port}`, bridge_token: 'stale' }));
  t.after(() => wrong.close());
  const r = open(wrong, 'good');
  assert.match((await r.until((m) => m.type === 'error')).message, /refused the terminal \(401\)/);
  await r.closed;
});

test('a site-shell ticket runs the helper\'s site shell for that project on a real terminal, with its size', async (t) => {
  const { mkdtemp, writeFile, chmod } = await import('node:fs/promises');
  const { tmpdir } = await import('node:os');
  const { join } = await import('node:path');
  const dir = await mkdtemp(join(tmpdir(), 'gw-site-'));
  const helper = join(dir, 'studio-admin');
  // a stand-in for the helper: says what it was asked, the terminal it got, and what is typed
  await writeFile(helper, '#!/bin/sh\necho "args:$*"\nstty size\nread line\necho "got:$line"\nstty size\nexit 4\n');
  await chmod(helper, 0o755);

  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0', SSH_GATEWAY_HELPER: helper, SSH_GATEWAY_HELPER_SUDO: '0' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'site-shell', user_id: 3, key: 'shop-acme', php: '8.4' }) });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  await s.until(() => s.output().includes('30 100'));
  assert.match(s.output(), /args:site-shell shop-acme 8\.4/);
  s.send({ type: 'resize', cols: 120, rows: 40 });
  s.send({ type: 'data', data: 'hello\r' });
  const exit = await s.until((m) => m.type === 'exit');
  assert.equal(exit.code, 4);
  assert.match(s.output(), /got:hello/);
  assert.match(s.output(), /40 120/);
  await s.closed;
});

test('a site-shell ticket without a valid project key or PHP is refused before anything runs', async (t) => {
  const gw = await gateway(() => ({ kind: 'site-shell', user_id: 3, key: '../root', php: '8.4' }));
  t.after(() => gw.close());
  const s = open(gw, 'good');
  assert.match((await s.until((m) => m.type === 'error')).message, /no site/);
  await s.closed;
});

test('a codex-login ticket runs the helper\'s sign-in for that account\'s folder and relays the terminal', async (t) => {
  let launched;
  const spawn = (bin, args) => {
    launched = [bin, ...args];
    return spawnReal(process.execPath, ['-e', `
      process.stdout.write('Open https://auth.openai.com/codex/device and enter the code ABCD-EFGH\\n');
      setTimeout(() => process.exit(0), 20);
    `]);
  };
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0', SSH_GATEWAY_HELPER: '/usr/local/sbin/studio-admin' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'codex-login', user_id: 3, handle: 'ada', dir: '.codex-work' }), spawn });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  await s.until((m) => m.type === 'exit');
  assert.deepEqual(launched, ['sudo', '-n', '/usr/local/sbin/studio-admin', 'codex-login', 'ada', '100', '30', '.codex-work']);
  assert.match(s.output(), /auth\.openai\.com\/codex\/device/);
  await s.closed;
});

test('a codex-login ticket for the first account omits the default folder', async (t) => {
  let launched;
  const spawn = (bin, args) => {
    launched = [bin, ...args];
    return spawnReal(process.execPath, ['-e', 'process.exit(0)']);
  };
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0', SSH_GATEWAY_HELPER: '/usr/local/sbin/studio-admin' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'codex-login', user_id: 3, handle: 'ada' }), spawn });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  await s.until((m) => m.type === 'exit');
  assert.deepEqual(launched, ['sudo', '-n', '/usr/local/sbin/studio-admin', 'codex-login', 'ada', '100', '30']);
  await s.closed;
});

test('a codex-login ticket in development runs codex login with a device code on this computer', async (t) => {
  let launched;
  const spawn = (bin, args, options) => {
    launched = { bin, args, env: options?.env ?? {} };
    return spawnReal(process.execPath, ['-e', 'process.stdout.write("Enter this one-time code\\n"); process.exit(0)']);
  };
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0', SSH_GATEWAY_HELPER: '/usr/local/sbin/studio-admin' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'codex-login', user_id: 3, dir: '.codex-work', local: true }), spawn });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  await s.until((m) => m.type === 'exit');
  assert.equal(launched.bin, 'python3');
  assert.deepEqual(launched.args.slice(-3), ['codex', 'login', '--device-auth']);
  assert.equal(launched.args.includes('studio-admin'), false);
  assert.match(launched.env.CODEX_HOME, /\.codex-work$/);
  assert.equal(launched.env.CURSOR_CONFIG_DIR, undefined);
  assert.match(s.output(), /one-time code/);
  await s.closed;
});

test('a codex-login ticket with a folder outside the person\'s Codex ones is refused before anything runs', async (t) => {
  let ran = false;
  const config = { ...loadConfig({ SSH_GATEWAY_TOKEN: 't', SSH_GATEWAY_LOG: '0' }), origin: '' };
  const gw = createGateway(config, { redeem: async () => ({ kind: 'codex-login', user_id: 3, handle: 'ada', dir: '.cursor' }), spawn: () => { ran = true; } });
  await new Promise((resolve) => gw.listen(0, '127.0.0.1', resolve));
  t.after(() => gw.close());

  const s = open(gw, 'good');
  assert.match((await s.until((m) => m.type === 'error')).message, /no place/);
  await s.closed;
  assert.equal(ran, false);
});
