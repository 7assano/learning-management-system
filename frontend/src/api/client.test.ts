import { http, HttpResponse } from 'msw';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';

import { ApiError } from '@/api/ApiError';
import { api } from '@/api/client';
import { setShownUser } from '@/api/shownUser';
import { server } from '@/test/server';

const COURSES = '/api/v1/courses';
const CSRF = '/sanctum/csrf-cookie';

function setToken(value: string) {
  document.cookie = `XSRF-TOKEN=${value}; path=/`;
}

/** Counts the requests for a CSRF cookie. Each one sets the next token. */
function serveCsrfCookie() {
  const handler = vi.fn(() => {
    // In Node, MSW does not pass Set-Cookie on to document.cookie.
    setToken(`fresh-${String(handler.mock.calls.length)}`);

    return new HttpResponse(null, { status: 204 });
  });
  server.use(http.get(CSRF, handler));

  return handler;
}

async function failureOf(request: Promise<unknown>): Promise<ApiError> {
  const error: unknown = await request.then(
    () => undefined,
    (reason: unknown) => reason,
  );
  expect(error).toBeInstanceOf(ApiError);

  return error as ApiError;
}

describe('reading', () => {
  test('returns the whole body and asks for JSON in Arabic', async () => {
    let request: Request | undefined;
    const body = { data: [{ id: 1 }], links: {}, meta: { total: 1 } };
    server.use(
      http.get(COURSES, (info) => {
        request = info.request;

        return HttpResponse.json(body);
      }),
    );

    const result = await api.get('/courses', {
      query: { search: 'لغة & php', page: 2, category: undefined },
    });

    expect(result).toEqual(body);
    expect(request?.headers.get('Accept')).toBe('application/json');
    expect(request?.headers.get('Accept-Language')).toBe('ar');

    const { searchParams } = new URL(request?.url ?? '');
    expect(Object.fromEntries(searchParams)).toEqual({
      search: 'لغة & php',
      page: '2',
    });
  });

  test('needs no CSRF token', async () => {
    const csrf = serveCsrfCookie();
    server.use(http.get(COURSES, () => HttpResponse.json({ data: [] })));

    await api.get('/courses');

    expect(csrf).not.toHaveBeenCalled();
  });

  test('cannot leave the API', () => {
    expect(() => api.get('/../../sanctum/csrf-cookie')).toThrow('leaves');
  });
});

describe('writing', () => {
  test('sends JSON with the decoded token', async () => {
    setToken('abc%3D');
    let request: Request | undefined;
    let sent: unknown;
    server.use(
      http.post(COURSES, async (info) => {
        request = info.request;
        sent = await info.request.json();

        return HttpResponse.json({ data: { id: 1 } }, { status: 201 });
      }),
    );

    const result = await api.post('/courses', { body: { title: 'دورة' } });

    expect(result).toEqual({ data: { id: 1 } });
    expect(sent).toEqual({ title: 'دورة' });
    expect(request?.headers.get('X-XSRF-TOKEN')).toBe('abc=');
    expect(request?.headers.get('Content-Type')).toBe('application/json');
  });

  test('sends no content type without a body, and returns undefined for 204', async () => {
    setToken('abc');
    let type: string | null = 'not called';
    server.use(
      http.delete(COURSES, ({ request }) => {
        type = request.headers.get('Content-Type');

        return new HttpResponse(null, { status: 204 });
      }),
    );

    await expect(api.delete('/courses')).resolves.toBeUndefined();
    expect(type).toBeNull();
  });

  test('leaves the content type of a form to the browser', async () => {
    setToken('abc');
    const fetchSpy = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValue(new Response(null, { status: 204 }));
    const form = new FormData();

    await api.post('/courses', { body: form });

    const options = fetchSpy.mock.calls[0]?.[1];
    expect(options?.body).toBe(form);
    expect(new Headers(options?.headers).has('Content-Type')).toBe(false);
  });

  test('gets a missing token first, once for changes at the same time', async () => {
    const csrf = serveCsrfCookie();
    const tokens: (string | null)[] = [];
    server.use(
      http.post(COURSES, ({ request }) => {
        tokens.push(request.headers.get('X-XSRF-TOKEN'));

        return new HttpResponse(null, { status: 204 });
      }),
    );

    await Promise.all([api.post('/courses'), api.post('/courses')]);

    expect(csrf).toHaveBeenCalledTimes(1);
    expect(tokens).toEqual(['fresh-1', 'fresh-1']);
  });

  test('sends the change again once with a new token after 419', async () => {
    setToken('old');
    const csrf = serveCsrfCookie();
    const tokens: (string | null)[] = [];
    server.use(
      http.post(COURSES, async ({ request }) => {
        tokens.push(request.headers.get('X-XSRF-TOKEN'));
        expect(await request.json()).toEqual({ title: 'x' });

        return tokens.length === 1
          ? HttpResponse.json({ code: 'csrf_token_mismatch' }, { status: 419 })
          : HttpResponse.json({ data: {} });
      }),
    );

    await api.post('/courses', { body: { title: 'x' } });

    expect(tokens).toEqual(['old', 'fresh-1']);
    expect(csrf).toHaveBeenCalledTimes(1);
  });

  test('gives up after a second 419', async () => {
    setToken('old');
    serveCsrfCookie();
    const handler = vi.fn(() =>
      HttpResponse.json({ code: 'csrf_token_mismatch' }, { status: 419 }),
    );
    server.use(http.post(COURSES, handler));

    const error = await failureOf(api.post('/courses'));

    expect(error.code).toBe('csrf_token_mismatch');
    expect(handler).toHaveBeenCalledTimes(2);
  });

  test('is not sent when the token cannot be fetched, and can work later', async () => {
    const change = vi.fn(() => new HttpResponse(null, { status: 204 }));
    server.use(
      http.get(CSRF, () =>
        HttpResponse.json({ message: 'x' }, { status: 500 }),
      ),
      http.post(COURSES, change),
    );

    const error = await failureOf(api.post('/courses'));

    expect(error).toMatchObject({
      code: 'server_error',
      status: 500,
      outcomeUnknown: false,
    });
    expect(change).not.toHaveBeenCalled();

    serveCsrfCookie();
    await api.post('/courses');
    expect(change).toHaveBeenCalledTimes(1);
  });

  test('one cancelled change does not stop another that waits for the same token', async () => {
    serveCsrfCookie();
    const change = vi.fn(() => new HttpResponse(null, { status: 204 }));
    server.use(http.post(COURSES, change));
    const controller = new AbortController();

    const cancelled = api.post('/courses', { signal: controller.signal });
    const other = api.post('/courses');
    controller.abort();

    await expect(cancelled).rejects.toMatchObject({ name: 'AbortError' });
    await expect(other).resolves.toBeUndefined();
    expect(change).toHaveBeenCalledTimes(1);
  });
});

describe('the user that the interface shows', () => {
  const ENROLLMENT = '/courses/php/enrollment';
  let sent: (string | null)[];

  beforeEach(() => {
    setToken('abc');
    sent = [];
    server.use(
      http.all('/api/v1/*', ({ request }) => {
        sent.push(request.headers.get('X-User-Id'));

        return HttpResponse.json({ data: null });
      }),
    );
  });

  afterEach(() => {
    setShownUser(undefined);
  });

  test.each([
    ['a user', 7, '7'],
    ['a guest', 'guest', 'guest'],
    ['nobody knows whom', undefined, null],
  ] as const)('is named in every request: %s', async (_, user, header) => {
    setShownUser(user);

    await api.get('/courses');
    await api.post(ENROLLMENT);
    await api.put(ENROLLMENT);
    await api.patch(ENROLLMENT);
    await api.delete(ENROLLMENT);

    expect(sent).toEqual(Array(5).fill(header));
  });

  test('is not the one named when the request is for a certain user', async () => {
    setShownUser(8);

    await api.get(ENROLLMENT, { userId: 7 });
    await api.post(ENROLLMENT, { userId: 7 });

    expect(sent).toEqual(['7', '7']);
  });

  test('stays the one who asked, also after waiting for a token', async () => {
    document.cookie = 'XSRF-TOKEN=; path=/; max-age=0';
    server.use(
      http.get(CSRF, () => {
        setToken('fresh');
        setShownUser(8);

        return new HttpResponse(null, { status: 204 });
      }),
    );
    setShownUser(7);

    await api.post(ENROLLMENT);

    expect(sent).toEqual(['7']);
  });

  test('stays the one who asked when the token was old', async () => {
    serveCsrfCookie();
    server.use(
      http.post(
        '/api/v1/courses/php/enrollment',
        ({ request }) => {
          sent.push(request.headers.get('X-User-Id'));
          setShownUser(8);

          return HttpResponse.json(
            { code: 'csrf_token_mismatch' },
            { status: 419 },
          );
        },
        { once: true },
      ),
    );
    setShownUser(7);

    await api.post(ENROLLMENT);

    expect(sent).toEqual(['7', '7']);
  });

  test('is kept in a refusal, and nothing is sent again', async () => {
    const refuse = vi.fn(() =>
      HttpResponse.json({ code: 'user_changed' }, { status: 409 }),
    );
    server.use(http.post('/api/v1/courses/php/enrollment', refuse));
    setShownUser(7);

    const error = await failureOf(api.post(ENROLLMENT));

    expect(error).toMatchObject({
      code: 'user_changed',
      status: 409,
      outcomeUnknown: false,
      sentAs: 7,
    });
    expect(refuse).toHaveBeenCalledTimes(1);
  });
});

describe('errors', () => {
  beforeEach(() => {
    setToken('abc');
  });

  function respond(response: () => Response) {
    server.use(http.get(COURSES, response), http.post(COURSES, response));
  }

  test('keeps the code and the field messages of the API', async () => {
    const errors = { email: ['البريد مستخدم.'], 'items.0': ['مطلوب.'] };
    respond(() =>
      HttpResponse.json(
        { message: 'Invalid.', code: 'validation_failed', errors },
        { status: 422 },
      ),
    );

    const error = await failureOf(api.post('/courses'));

    expect(error).toMatchObject({
      code: 'validation_failed',
      status: 422,
      fieldErrors: errors,
      outcomeUnknown: false,
    });
  });

  test('tells wrong credentials from a missing session', async () => {
    respond(() =>
      HttpResponse.json({ code: 'invalid_credentials' }, { status: 401 }),
    );

    expect((await failureOf(api.post('/courses'))).code).toBe(
      'invalid_credentials',
    );
  });

  test('reads the waiting time', async () => {
    respond(() =>
      HttpResponse.json(
        { code: 'too_many_requests' },
        { status: 429, headers: { 'Retry-After': '45' } },
      ),
    );

    expect((await failureOf(api.get('/courses'))).retryAfter).toBe(45);
  });

  test.each([
    [404, 'not_found'],
    [500, 'server_error'],
    [502, 'service_unavailable'],
    [504, 'service_unavailable'],
    [418, 'unexpected_response'],
  ])('names a %i without JSON by its status', async (status, code) => {
    respond(() => new HttpResponse('<html></html>', { status }));

    expect(await failureOf(api.get('/courses'))).toMatchObject({
      code,
      status,
    });
  });

  test('recognises a stopped server behind the development proxy', async () => {
    respond(
      () =>
        new HttpResponse('', {
          status: 502,
          headers: { 'Content-Type': 'text/plain' },
        }),
    );

    expect(await failureOf(api.get('/courses'))).toMatchObject({
      code: 'service_unavailable',
      outcomeUnknown: false,
    });
    expect(await failureOf(api.post('/courses'))).toMatchObject({
      outcomeUnknown: true,
    });
  });

  test.each(['<html></html>', '', '[]', 'null'])(
    'does not accept %j as a successful response',
    async (body) => {
      respond(() => new HttpResponse(body, { status: 200 }));

      expect(await failureOf(api.get('/courses'))).toMatchObject({
        code: 'unexpected_response',
        status: 200,
      });
    },
  );

  test('reports a lost connection, and that a change may have been made', async () => {
    respond(() => HttpResponse.error());

    expect(await failureOf(api.get('/courses'))).toMatchObject({
      code: 'network_error',
      status: undefined,
      outcomeUnknown: false,
    });
    expect(await failureOf(api.post('/courses'))).toMatchObject({
      code: 'network_error',
      outcomeUnknown: true,
    });
  });

  test('reports a timeout, also while the body is still arriving', async () => {
    const timeout = new AbortController();
    const timeoutSpy = vi
      .spyOn(AbortSignal, 'timeout')
      .mockReturnValue(timeout.signal);
    const response = new Response('{');
    vi.spyOn(response, 'text').mockImplementation(() => {
      timeout.abort(new DOMException('', 'TimeoutError'));

      return Promise.reject(timeout.signal.reason as Error);
    });
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(response);

    const error = await failureOf(api.get('/courses'));

    expect(timeoutSpy).toHaveBeenCalledWith(30_000);
    expect(error.code).toBe('timeout');
  });

  test('passes on a cancelled request as it is', async () => {
    respond(() => HttpResponse.json({ data: [] }));
    const controller = new AbortController();

    const request = api.get('/courses', { signal: controller.signal });
    controller.abort();

    await expect(request).rejects.toMatchObject({ name: 'AbortError' });
  });
});
