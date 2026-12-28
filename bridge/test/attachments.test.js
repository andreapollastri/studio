import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { Readable } from 'node:stream';
import { attachmentBlocks, attachmentsDir, attachmentsText, normalizeAttachments, saveAttachment } from '../src/attachments.js';

test('a file is kept outside the repository, under a safe name of its own, and named in the message', async (t) => {
  const home = mkdtempSync(join(tmpdir(), 'studio-attach-'));
  t.after(() => rmSync(home, { recursive: true, force: true }));
  const dir = attachmentsDir(home, '12');
  const shot = await saveAttachment(dir, '../../Schermata 1,2.PNG', Readable.from([Buffer.from('png')]), { maxBytes: 100 });
  const log = await saveAttachment(dir, 'laravel.log', Readable.from([Buffer.from('boom')]), { maxBytes: 100 });
  assert.match(shot.name, /^[0-9a-f]{8}-Schermata-1-2\.PNG$/);
  assert.equal(readFileSync(log.path, 'utf8'), 'boom');
  assert.deepEqual([shot.image, log.image], [true, false]);

  const files = normalizeAttachments([shot.name, log.name], dir);
  const blocks = attachmentBlocks('/review this', files);
  assert.deepEqual(blocks[0], { type: 'image', source: { type: 'base64', media_type: 'image/png', data: Buffer.from('png').toString('base64') } });
  assert.ok(blocks[1].text.startsWith('/review this\n'), 'a slash command stays first');
  assert.ok(blocks[1].text.includes(log.path) && blocks[1].text.includes(shot.path));
  assert.equal(attachmentsText('plain', []), 'plain');
});

test('a file too large leaves nothing behind; a name that is not one of its files is refused', async (t) => {
  const home = mkdtempSync(join(tmpdir(), 'studio-attach-'));
  t.after(() => rmSync(home, { recursive: true, force: true }));
  const dir = attachmentsDir(home, '12');
  await assert.rejects(saveAttachment(dir, 'big.bin', Readable.from([Buffer.alloc(200)]), { maxBytes: 100 }), /too large/);
  assert.ok(!existsSync(join(dir, 'big.bin.part')));
  assert.throws(() => normalizeAttachments(['../../../etc/passwd'], dir), /at most/);
  assert.throws(() => normalizeAttachments(['0123abcd-gone.png'], dir), /attach it again/);
  assert.deepEqual(normalizeAttachments(null, dir), []);
});
