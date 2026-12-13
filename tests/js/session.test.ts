import test from 'node:test';
import assert from 'node:assert/strict';
import { canNavigate } from '../../resources/js/lib/session.ts';

test('web auth can resume a local signed verification link, never an external redirect', () => {
  const hash = 'a'.repeat(40);
  const signature = 'b'.repeat(64);
  const path = `/verify-email/12/${hash}?expires=1900000000&signature=${signature}`;
  assert.equal(canNavigate(path), true);
  assert.equal(canNavigate('/workspace/subscription'), true);
  assert.equal(canNavigate('/workspace/subscription?next=//outside.example'), false);
  for (const bad of [`https://outside.example${path}`, `//outside.example${path}`, `/verify-email/12/${hash}`, `/workspace?next=//outside.example`, `/events/${'a'.repeat(32)}?via=bad`, `/events/${'a'.repeat(32)}?via=${'b'.repeat(32)}&next=//outside.example`]) {
    assert.equal(canNavigate(bad), false);
  }
  for (const local of ['/', '/workspace', '/login', '/two-factor', '/verify-email', `/events/${'a'.repeat(32)}`, `/events/${'a'.repeat(32)}?via=${'b'.repeat(32)}`]) {
    assert.equal(canNavigate(local), true);
  }
});
test('password change rotates the CSRF header used by the next logout', async t => {
  const { request } = await import('../../resources/js/lib/session.ts');
  const meta = { content: 'old' };
  Object.defineProperty(globalThis, 'document', { configurable: true, value: { querySelector: () => meta } });
  t.after(() => Reflect.deleteProperty(globalThis, 'document'));
  const sent: string[] = [];
  t.mock.method(globalThis, 'fetch', async (url: string, init: RequestInit) => {
    sent.push(new Headers(init.headers).get('X-CSRF-TOKEN') ?? '');
    return Response.json(url.endsWith('/password') ? {csrf_token: 'new'} : {redirect:'/'});
  });
  await request('/api/auth/password', 'POST', {});
  await request('/api/auth/logout', 'POST');
  assert.deepEqual(sent, ['old', 'new']);
});

test('album audio is sent as the original bytes with CSRF and retry metadata', async t => {
  const { request } = await import('../../resources/js/lib/session.ts');
  Object.defineProperty(globalThis, 'document', { configurable: true, value: { querySelector: () => ({content: 'test'}) } });
  t.after(() => Reflect.deleteProperty(globalThis, 'document'));
  const file = new File(['audio'], 'Piesă.mp3', { type: 'audio/mpeg' });
  const id = crypto.randomUUID();
  t.mock.method(globalThis, 'fetch', async (_url: string, init: RequestInit) => {
    const headers = new Headers(init.headers);
    assert.equal(init.body, file);
    assert.equal(headers.get('Content-Type'), 'application/octet-stream');
    assert.equal(headers.get('X-CSRF-TOKEN'), 'test');
    assert.equal(headers.get('X-Upload-Id'), id);
    assert.equal(headers.get('X-Track-Title'), 'Pies%C4%83');
    return Response.json({}, { status: 201 });
  });
  await request('/api/workspace/albums/1/tracks', 'PUT', file, undefined, {
    'X-Upload-Id': id, 'X-Track-Title': encodeURIComponent('Piesă'),
  });
});
