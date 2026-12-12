import test from 'node:test';
import assert from 'node:assert/strict';
import { canNavigate } from '../../resources/js/lib/session.ts';

test('web auth can resume a local signed verification link, never an external redirect', () => {
  const hash = 'a'.repeat(40);
  const signature = 'b'.repeat(64);
  const path = `/verify-email/12/${hash}?expires=1900000000&signature=${signature}`;
  assert.equal(canNavigate(path), true);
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
