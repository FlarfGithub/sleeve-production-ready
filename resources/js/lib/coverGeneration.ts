import type { AiResult } from './workspaceAi';

function delay(ms: number, signal: AbortSignal) {
  return new Promise<void>((resolve, reject) => {
    signal.throwIfAborted();
    const timer = setTimeout(() => {
      signal.removeEventListener('abort', stop);
      resolve();
    }, ms);
    function stop() {
      clearTimeout(timer);
      reject(signal.reason);
    }
    signal.addEventListener('abort', stop, { once: true });
  });
}

// Only the status endpoint is retried. Keep below the 15 checks/minute limit.
export async function pollCover(
  signal: AbortSignal,
  check: () => Promise<AiResult['status']>,
  progress: (phase: string) => void,
  wait = delay,
) {
  let errors = 0;
  for (let attempt = 0; attempt < 36; attempt++) {
    await wait(attempt === 0 ? 1800 : 5000, signal);
    signal.throwIfAborted();
    let status;
    try {
      status = await check();
      errors = 0;
    } catch (e) {
      signal.throwIfAborted();
      if (++errors >= 3) throw e;
      progress('Reconnecting…');
      continue;
    }
    signal.throwIfAborted();
    if (status === 'COMPLETED' || status === 'FAILED') return status;
    progress(status === 'IN_PROGRESS' ? 'Creating artwork…' : 'In queue…');
  }
  throw new Error('Cover still pending.');
}
