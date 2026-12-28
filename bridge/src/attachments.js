import { createWriteStream, mkdirSync, readFileSync, rmSync, statSync } from 'node:fs';
import { mkdir, rename, rm } from 'node:fs/promises';
import { basename, extname, join } from 'node:path';
import { randomBytes } from 'node:crypto';
import { pipeline } from 'node:stream/promises';
import { Transform } from 'node:stream';
import { BridgeError } from './errors.js';

/**
 * What the person attaches to a message: screenshots, logs, a PDF, a CSV. Studio
 * puts each file here first, then names it in the turn. The files stay out of the
 * repository (`~/.studio/attachments/<conversation>/`), so they are never in its git
 * changes, and they last as long as the conversation: a later message can speak of one.
 *
 * Claude sees the pictures in the message itself and reads the rest with its own
 * tools; the other agents are told where every file is.
 */
const IMAGES = { '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.gif': 'image/gif' };
/** A picture past this (bytes) is not put in the message: the API refuses it. The agent can still open the file. */
export const IMAGE_MAX_BYTES = Math.floor(3.75 * 1024 * 1024);
const MAX_FILES = 20;
const NAME = /^[a-z0-9]{8}-[\w.@()+-]{1,120}$/i;

export function attachmentsDir(home, key, { create = false } = {}) {
  const dir = join(home, '.studio', 'attachments', String(key).replace(/[^A-Za-z0-9_-]/g, '_'));
  if (create) mkdirSync(dir, { recursive: true, mode: 0o700 });

  return dir;
}

/**
 * Keep one file: written aside, then moved in place whole. The name it gets is the person's,
 * made safe, after a few random characters: two "screenshot.png" are two files.
 *
 * @returns {Promise<{name: string, path: string, bytes: number, image: boolean}>}
 */
export async function saveAttachment(dir, name, stream, { maxBytes }) {
  const plain = basename(String(name ?? '').replace(/\\/g, '/')).normalize('NFKD').replace(/[^\w.@()+-]+/g, '-').replace(/^[.-]+/, '').slice(-100) || 'file';
  const kept = `${randomBytes(4).toString('hex')}-${plain}`;
  const path = join(dir, kept);
  await mkdir(dir, { recursive: true, mode: 0o700 });

  let bytes = 0;
  const limit = new Transform({
    transform(chunk, encoding, done) {
      bytes += chunk.length;
      done(bytes > maxBytes ? new BridgeError(413, 'the file is too large') : null, chunk);
    },
  });
  try {
    await pipeline(stream, limit, createWriteStream(`${path}.part`, { mode: 0o600 }));
    await rename(`${path}.part`, path);
  } catch (error) {
    await rm(`${path}.part`, { force: true });
    throw error;
  }

  return { name: kept, path, bytes, image: Boolean(IMAGES[extname(kept).toLowerCase()]) };
}

/** The files a turn names, as they are on disk. */
export function normalizeAttachments(names, dir) {
  if (names === undefined || names === null) return [];
  if (!Array.isArray(names) || names.length > MAX_FILES || names.some((name) => typeof name !== 'string' || !NAME.test(name))) {
    throw new BridgeError(422, `attachments must be a list of at most ${MAX_FILES} files kept for this conversation`);
  }

  return names.map((name) => {
    const path = join(dir, name);
    let bytes;
    try {
      bytes = statSync(path).size;
    } catch {
      throw new BridgeError(409, `the attachment ${name.slice(9)} is no longer in the workspace: attach it again`);
    }

    return { name, path, bytes, image: IMAGES[extname(name).toLowerCase()] ?? null };
  });
}

/** Claude's message: the pictures as it sees them, then the text, with where the files are. */
export function attachmentBlocks(text, attachments) {
  const pictures = attachments.filter((file) => file.image && file.bytes <= IMAGE_MAX_BYTES);

  return [
    ...pictures.map((file) => ({ type: 'image', source: { type: 'base64', media_type: file.image, data: readFileSync(file.path).toString('base64') } })),
    { type: 'text', text: attachmentsText(text, attachments) },
  ];
}

/** The text for an agent that reads the files by itself. */
export function attachmentsText(text, attachments) {
  if (attachments.length === 0) return text;
  const list = attachments.map((file) => `- ${file.path}`).join('\n');

  // the person's words first: a slash command must stay at the start of the message
  return `${text.trim() === '' ? 'See the attached files.' : text}\n\n<attached_files>\nThe person attached these files to the message:\n${list}\n</attached_files>`;
}

export function removeAttachments(home, key) {
  rmSync(attachmentsDir(home, key), { recursive: true, force: true });
}
