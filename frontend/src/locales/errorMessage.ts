import type { TFunction } from 'i18next';

import { ApiError } from '@/api/ApiError';
import ar from '@/locales/ar.json';

type KnownCode = keyof typeof ar.errors;

function isKnown(code: string): code is KnownCode {
  return Object.hasOwn(ar.errors, code);
}

/** The text to show for anything thrown by a request. */
export function errorMessage(error: unknown, t: TFunction): string {
  if (!(error instanceof ApiError)) {
    return t('errorStates.general');
  }

  if (error.outcomeUnknown) {
    return t('errorStates.outcomeUnknown');
  }

  if (error.status === 429 && error.retryAfter !== undefined) {
    return error.retryAfter < 60
      ? t('errorStates.waitSeconds', { count: error.retryAfter })
      : t('errorStates.waitMinutes', {
          count: Math.ceil(error.retryAfter / 60),
        });
  }

  return isKnown(error.code)
    ? t(`errors.${error.code}`)
    : t('errorStates.general');
}
