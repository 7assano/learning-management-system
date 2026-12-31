import { ApiError } from '@/api/ApiError';
import type { ShownUser } from '@/api/shownUser';

const TIMEOUT_MS = 30_000;

/** Codes for responses that do not come from the API itself, such as nginx pages. */
const CODES: Partial<Record<number, string>> = {
  401: 'unauthenticated',
  403: 'forbidden',
  404: 'not_found',
  405: 'method_not_allowed',
  409: 'conflict',
  419: 'csrf_token_mismatch',
  422: 'validation_failed',
  429: 'too_many_requests',
  502: 'service_unavailable',
  503: 'service_unavailable',
  504: 'service_unavailable',
};

interface SendOptions {
  method: string;
  headers?: Record<string, string>;
  body?: BodyInit;
  signal?: AbortSignal;
  /** Whom the interface shows. Left out while nobody knows. */
  sentAs?: ShownUser;
}

/**
 * Sends one request to this site and returns its JSON body, or undefined for
 * 204. Throws an ApiError, or the caller's own abort reason.
 */
export async function send(
  url: URL,
  { method, headers, body, signal, sentAs }: SendOptions,
): Promise<unknown> {
  const isWrite = method !== 'GET';
  const timeout = AbortSignal.timeout(TIMEOUT_MS);
  let response: Response;
  let text: string;

  try {
    response = await fetch(url, {
      method,
      headers: {
        Accept: 'application/json',
        ...(sentAs !== undefined && { 'X-User-Id': String(sentAs) }),
        ...headers,
      },
      body,
      signal: signal ? AbortSignal.any([signal, timeout]) : timeout,
    });
    text = await response.text();
  } catch (cause) {
    signal?.throwIfAborted();

    throw new ApiError({
      code: timeout.aborted ? 'timeout' : 'network_error',
      outcomeUnknown: isWrite,
      cause,
    });
  }

  if (response.status === 204) {
    return undefined;
  }

  const json = parseObject(text);

  if (!response.ok) {
    throw errorFrom(response, json, isWrite, sentAs);
  }

  if (!json) {
    throw new ApiError({
      code: 'unexpected_response',
      status: response.status,
      outcomeUnknown: isWrite,
    });
  }

  return json;
}

function parseObject(text: string): Record<string, unknown> | undefined {
  try {
    const value: unknown = JSON.parse(text);

    return isObject(value) ? value : undefined;
  } catch {
    return undefined;
  }
}

function isObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function errorFrom(
  response: Response,
  json: Record<string, unknown> | undefined,
  isWrite: boolean,
  sentAs: ShownUser,
): ApiError {
  const { status } = response;
  const retryAfter = response.headers.get('Retry-After') ?? '';

  return new ApiError({
    code: typeof json?.code === 'string' ? json.code : codeFor(status),
    status,
    fieldErrors: fieldErrorsFrom(json?.errors),
    retryAfter: /^\d+$/.test(retryAfter) ? Number(retryAfter) : undefined,

    // The proxy lost the server, maybe after it made the change.
    outcomeUnknown: isWrite && (status === 502 || status === 504),
    sentAs,
  });
}

function codeFor(status: number): string {
  return (
    CODES[status] ?? (status >= 500 ? 'server_error' : 'unexpected_response')
  );
}

function fieldErrorsFrom(errors: unknown): Record<string, string[]> {
  if (!isObject(errors)) {
    return {};
  }

  return Object.fromEntries(
    Object.entries(errors).filter(
      (entry): entry is [string, string[]] =>
        Array.isArray(entry[1]) &&
        entry[1].every((message) => typeof message === 'string'),
    ),
  );
}
