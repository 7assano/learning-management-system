import { ApiError } from '@/api/ApiError';
import { csrfToken, refreshCsrfCookie } from '@/api/csrf';
import { send } from '@/api/http';
import { shownUser } from '@/api/shownUser';
import i18n from '@/locales/i18n';

const PREFIX = '/api/v1';

type Path = `/${string}`;

interface Options {
  signal?: AbortSignal;
  /**
   * For whom this is, when that is one certain user. Without it, the request
   * is for the user that the interface shows at this moment.
   */
  userId?: number;
}

interface ReadOptions extends Options {
  /** Undefined values are left out. */
  query?: Record<string, string | number | undefined>;
}

interface WriteOptions extends Options {
  body?: object;
}

/**
 * The only way to reach the API. Paths start after "/api/v1", for example
 * "/courses". `T` describes the whole body, such as Resource<Course>, or
 * undefined for 204.
 */
export const api = {
  get: <T>(path: Path, { query, signal, userId }: ReadOptions = {}) => {
    const url = urlFor(path);

    for (const [name, value] of Object.entries(query ?? {})) {
      if (value !== undefined) {
        url.searchParams.set(name, String(value));
      }
    }

    return send(url, {
      method: 'GET',
      headers: { 'Accept-Language': i18n.language },
      signal,
      sentAs: userId ?? shownUser(),
    }) as Promise<T>;
  },
  post: <T>(path: Path, options?: WriteOptions) =>
    write<T>('POST', path, options),
  put: <T>(path: Path, options?: WriteOptions) =>
    write<T>('PUT', path, options),
  patch: <T>(path: Path, options?: WriteOptions) =>
    write<T>('PATCH', path, options),
  delete: <T>(path: Path, options?: WriteOptions) =>
    write<T>('DELETE', path, options),
};

function urlFor(path: Path): URL {
  const url = new URL(PREFIX + path, window.location.origin);

  // ".." in a path would otherwise reach other addresses on this site.
  if (!url.pathname.startsWith(`${PREFIX}/`)) {
    throw new Error(`The path "${path}" leaves ${PREFIX}.`);
  }

  return url;
}

async function write<T>(
  method: string,
  path: Path,
  { body, signal, userId }: WriteOptions = {},
): Promise<T> {
  const url = urlFor(path);
  const isForm = body instanceof FormData;

  // Somebody else can be shown after the waiting below. This change is still
  // from the user who asked for it.
  const sentAs = userId ?? shownUser();

  const attempt = () =>
    send(url, {
      method,
      headers: {
        'Accept-Language': i18n.language,
        'X-XSRF-TOKEN': csrfToken() ?? '',

        // The browser sets the type of a form itself, with its boundary.
        ...(body && !isForm && { 'Content-Type': 'application/json' }),
      },
      body: isForm ? body : body && JSON.stringify(body),
      signal,
      sentAs,
    }) as Promise<T>;

  if (!csrfToken()) {
    await refreshCsrfCookie(signal);
  }

  try {
    return await attempt();
  } catch (error) {
    // Laravel refuses an old token before it does anything, so sending the
    // same change again is safe. It happens when the session has expired.
    if (!(error instanceof ApiError && error.status === 419)) {
      throw error;
    }

    await refreshCsrfCookie(signal);

    return attempt();
  }
}
