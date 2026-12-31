import '@testing-library/jest-dom/vitest';

import { cleanup } from '@testing-library/react';
import { afterAll, afterEach, beforeAll, vi } from 'vitest';

import '@/locales/i18n';
import { server } from '@/test/server';

// The client turns a request without a handler into a network error, which a
// test could take for the error it expects. So these fail the test by name.
const unhandled: string[] = [];

server.events.on('request:unhandled', ({ request }) => {
  unhandled.push(`${request.method} ${request.url}`);
});

beforeAll(() => {
  server.listen({ onUnhandledFrame: 'error' });

  // jsdom has no scrolling.
  window.scrollTo = vi.fn();
});

afterEach(() => {
  cleanup();
  server.resetHandlers();
  document.cookie = 'XSRF-TOKEN=; path=/; max-age=0';

  const requests = unhandled.splice(0);

  if (requests.length > 0) {
    throw new Error(`Requests without a handler: ${requests.join(', ')}`);
  }
});

afterAll(() => {
  server.close();
});
