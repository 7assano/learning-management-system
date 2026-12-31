import type { ShownUser } from '@/api/shownUser';

interface ApiErrorDetails {
  code: string;
  status?: number;
  fieldErrors?: Record<string, string[]>;
  retryAfter?: number;
  outcomeUnknown?: boolean;
  sentAs?: ShownUser;
  cause?: unknown;
}

/**
 * Every failed request. The server's own English message is left out on
 * purpose: `errorMessage()` gives the text to show.
 */
export class ApiError extends Error {
  /** From the API, or made here when no usable response came back. */
  readonly code: string;

  /** Missing when no response came back. */
  readonly status: number | undefined;

  /** Already in the language of the interface, so show them as they are. */
  readonly fieldErrors: Record<string, string[]>;

  /** Seconds to wait before trying again. */
  readonly retryAfter: number | undefined;

  /** True for a change that the server may have made without us knowing. */
  readonly outcomeUnknown: boolean;

  /** Whom the interface showed when the request was made. */
  readonly sentAs: ShownUser;

  constructor(details: ApiErrorDetails) {
    super(`API request failed: ${details.code}`, { cause: details.cause });
    this.name = 'ApiError';
    this.code = details.code;
    this.status = details.status;
    this.fieldErrors = details.fieldErrors ?? {};
    this.retryAfter = details.retryAfter;
    this.outcomeUnknown = details.outcomeUnknown ?? false;
    this.sentAs = details.sentAs;
  }
}

/** Reading again soon can work without the user changing anything. */
export function isTransient(error: unknown): boolean {
  return (
    error instanceof ApiError &&
    (error.code === 'network_error' || (error.status ?? 0) >= 500)
  );
}

/**
 * Whether a "try again" button makes sense for this error. Not for a change
 * that may have been made: the user has to check first.
 */
export function canTryAgain(error: unknown): boolean {
  return (
    error instanceof ApiError &&
    !error.outcomeUnknown &&
    (isTransient(error) ||
      ['timeout', 'unexpected_response'].includes(error.code))
  );
}
