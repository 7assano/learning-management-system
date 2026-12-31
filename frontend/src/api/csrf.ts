import { send } from '@/api/http';

let refreshing: Promise<unknown> | undefined;

/** Laravel URL-encodes the cookie, but expects the header without encoding. */
export function csrfToken(): string | undefined {
  const value = /(?:^|; )XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1];

  return value && decodeURIComponent(value);
}

/**
 * Gets a new CSRF cookie. Callers at the same time share one request, so one
 * caller's signal only ends its own wait.
 */
export async function refreshCsrfCookie(signal?: AbortSignal): Promise<void> {
  signal?.throwIfAborted();

  refreshing ??= send(new URL('/sanctum/csrf-cookie', window.location.origin), {
    method: 'GET',
  }).finally(() => {
    refreshing = undefined;
  });

  await (signal ? untilAborted(refreshing, signal) : refreshing);
}

function untilAborted<T>(promise: Promise<T>, signal: AbortSignal): Promise<T> {
  return new Promise((resolve, reject) => {
    const abort = () => {
      reject(signal.reason as Error);
    };

    signal.addEventListener('abort', abort, { once: true });
    void promise.then(resolve, reject).finally(() => {
      signal.removeEventListener('abort', abort);
    });
  });
}
