import { execFile } from 'node:child_process';
import { readdir } from 'node:fs/promises';
import { join, relative } from 'node:path';
import { promisify } from 'node:util';

const run = promisify(execFile);

/**
 * "@" in the chat's input: the files and folders of the workspace whose name fits
 * what the person typed. The list is git's (tracked, and new ones not ignored), so
 * vendor/ and node_modules/ stay out; a folder with no repository is walked.
 */
const KEPT_MS = 5000;
const MAX_FILES = 50_000;
const SKIP = new Set(['.git', 'node_modules', 'vendor', '.next', 'dist', 'build']);
const lists = new Map(); // root -> { at, paths: Promise<string[]> }

export async function searchFiles(root, query, { limit = 20 } = {}) {
  const words = String(query ?? '').trim().toLowerCase();
  const paths = await listed(root);
  const most = Math.min(50, Math.max(1, Number(limit) || 20));
  if (words === '') return paths.filter((path) => !path.replace(/\/$/, '').includes('/')).slice(0, most).map(entry);

  const ranked = [];
  for (const path of paths) {
    const score = rank(path.toLowerCase(), words);
    if (score !== null) ranked.push([score, path]);
  }
  ranked.sort((a, b) => a[0] - b[0] || a[1].length - b[1].length || a[1].localeCompare(b[1]));

  return ranked.slice(0, most).map(([, path]) => entry(path));
}

const entry = (path) => ({ path: path.replace(/\/$/, ''), type: path.endsWith('/') ? 'dir' : 'file' });

/** Lower is better; null when it does not fit. The name counts more than the folders, a run of letters more than letters apart. */
export function rank(path, words) {
  const whole = path.endsWith('/') ? path.slice(0, -1) : path;
  const name = whole.slice(whole.lastIndexOf('/') + 1);
  if (name === words || name.replace(/\.[^.]+$/, '') === words) return 0;
  if (name.startsWith(words)) return 1;
  const inName = name.indexOf(words);
  if (inName !== -1) return 2 + inName / 100;
  if (whole.includes(words)) return 4;

  // the letters in order, anywhere: "usrctrl" finds UserController.php
  let at = 0;
  let gaps = 0;
  for (const letter of words.replace(/\s+/g, '')) {
    const next = whole.indexOf(letter, at);
    if (next === -1) return null;
    if (next !== at) gaps++;
    at = next + 1;
  }

  return gaps > words.length ? null : 6 + gaps;
}

function listed(root) {
  const kept = lists.get(root);
  if (kept && Date.now() - kept.at < KEPT_MS) return kept.paths;
  const paths = list(root).catch(() => []);
  lists.set(root, { at: Date.now(), paths });
  // the worktrees of sandboxes come and go
  if (lists.size > 20) lists.delete(lists.keys().next().value);

  return paths;
}

async function list(root) {
  let files;
  try {
    const { stdout } = await run('git', ['ls-files', '-z', '--cached', '--others', '--exclude-standard'], { cwd: root, maxBuffer: 64 * 1024 * 1024 });
    files = [...new Set(stdout.split('\0').filter(Boolean))];
  } catch {
    files = await walk(root);
  }
  files = files.slice(0, MAX_FILES);

  const folders = new Set();
  for (const file of files) {
    for (let slash = file.indexOf('/'); slash !== -1; slash = file.indexOf('/', slash + 1)) folders.add(file.slice(0, slash + 1));
  }

  return [...folders, ...files].sort((a, b) => a.localeCompare(b));
}

async function walk(root) {
  const found = [];
  const waiting = [root];
  while (waiting.length > 0 && found.length < MAX_FILES) {
    const dir = waiting.shift();
    for (const dirent of await readdir(dir, { withFileTypes: true }).catch(() => [])) {
      if (SKIP.has(dirent.name)) continue;
      if (dirent.isDirectory()) waiting.push(join(dir, dirent.name));
      else if (dirent.isFile()) found.push(relative(root, join(dir, dirent.name)));
    }
  }

  return found;
}
