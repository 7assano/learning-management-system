import { expect, test } from 'vitest';

import { ApiError } from '@/api/ApiError';
import { errorMessage } from '@/locales/errorMessage';
import i18n from '@/locales/i18n';

const GENERAL = 'حدث خطأ غير متوقع. حاول لاحقًا.';

const messageFor = (error: unknown) => errorMessage(error, i18n.t);

// Every code in the backend's ApiErrorResponse and ApiException, "conflict"
// from its 409 responses, and the codes that the client makes.
test.each([
  'unauthenticated',
  'invalid_credentials',
  'session_required',
  'forbidden',
  'enrollment_required',
  'not_found',
  'method_not_allowed',
  'conflict',
  'category_in_use',
  'course_slug_locked',
  'course_has_enrollments',
  'course_needs_lesson',
  'course_status_conflict',
  'own_course',
  'csrf_token_mismatch',
  'validation_failed',
  'too_many_requests',
  'server_error',
  'service_unavailable',
  'network_error',
  'timeout',
  'unexpected_response',
])('has its own Arabic text for %s', (code) => {
  const message = messageFor(new ApiError({ code }));

  expect(message).toMatch(/^[\u0600-\u06FF]/);
  expect(message).not.toBe(GENERAL);
});

test.each([
  new ApiError({ code: 'something_new', status: 409 }),
  new ApiError({ code: 'toString', status: 409 }),
  new Error('A secret detail'),
  undefined,
])('has a general text for %s', (error) => {
  expect(messageFor(error)).toBe(GENERAL);
});

test.each([
  [1, 'بعد ثانية واحدة.'],
  [2, 'بعد ثانيتين.'],
  [5, 'بعد 5 ثوانٍ.'],
  [45, 'بعد 45 ثانية.'],
  [60, 'بعد دقيقة واحدة.'],
  [61, 'بعد دقيقتين.'],
  [3412, 'بعد 57 دقيقة.'],
])('says how long to wait for %i seconds', (retryAfter, ending) => {
  const error = new ApiError({
    code: 'too_many_requests',
    status: 429,
    retryAfter,
  });

  expect(messageFor(error)).toBe(`محاولات كثيرة. حاول مرة أخرى ${ending}`);
});

test('does not say that a change failed when nobody knows', () => {
  const error = new ApiError({ code: 'timeout', outcomeUnknown: true });

  expect(messageFor(error)).toContain('تعذّر تأكيد العملية');
});
