import { focusManager } from '@tanstack/react-query';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';

import type { User } from '@/features/auth/authApi';
import type { Enrollment } from '@/features/courses/coursesApi';
import {
  archived,
  cancelled,
  data,
  details,
  enrolled,
  failure,
  php,
  PHP,
  PHP_ENROLLED,
  PHP_ENROLLMENT,
} from '@/test/courses';
import { later } from '@/test/later';
import { ME, renderApp, sara, sessionResponse } from '@/test/renderApp';
import { server } from '@/test/server';

const omar: User = { ...sara, id: 2, name: 'Omar', email: 'omar@example.com' };

const ACTIVE = 'أنت مسجّل في هذه الدورة.';
const NONE = 'لست مسجّلًا في هذه الدورة.';
const CANCELLED = 'ألغيت تسجيلك في هذه الدورة. تقدّمك محفوظ.';
const UNKNOWN = 'تعذّر تأكيد العملية، وربما نُفّذت.';

const button = (name: string) => screen.findByRole('button', { name });
const panel = () => screen.getByRole('region', { name: 'التسجيل في الدورة' });

/** What the server knows. The reads answer with it. */
let current: Enrollment | null;
let reads: number;

function open(enrollment: Enrollment | null, user: User | null = sara) {
  current = enrollment;

  return renderApp('/courses/php', { user });
}

const noContent = () => new HttpResponse(null, { status: 204 });

async function confirmCancel() {
  await userEvent.click(await button('إلغاء التسجيل'));
  await userEvent.click(await button('نعم، ألغِ التسجيل'));
}

function returnToTab() {
  act(() => {
    focusManager.setFocused(false);
    focusManager.setFocused(true);
  });
}

/** Enough for an answer that must be ignored to arrive and be handled. */
const settle = () => act(() => new Promise((done) => setTimeout(done, 50)));

beforeEach(() => {
  document.cookie = 'XSRF-TOKEN=abc; path=/';
  reads = 0;
  server.use(
    http.get(PHP, () => data(php)),
    http.get(PHP_ENROLLED, () => data(details())),
    http.get(PHP_ENROLLMENT, () => {
      reads++;

      return data(current);
    }),
  );
});

afterEach(() => {
  focusManager.setFocused(undefined);
});

test.each([
  ['the first time', null, 'سجّل في الدورة', 201],
  ['again', cancelled, 'عد إلى الدورة', 200],
])('enrolls %s', async (_, before, name, status) => {
  open(before);
  server.use(http.post(PHP_ENROLLMENT, () => data(enrolled, status)));

  await userEvent.click(await button(name));

  expect(await screen.findByText(ACTIVE)).toHaveRole('status');
  expect(screen.getByText(/1 من 2/)).toBeVisible();
  expect(panel()).toHaveFocus();
  expect(screen.queryByRole('alert')).toBeNull();

  // The next cancellation asks first, as always.
  expect(await button('إلغاء التسجيل')).toBeVisible();
});

test('cancels only after a confirmation that explains what stays', async () => {
  open(enrolled);
  const send = vi.fn(() => {
    current = cancelled;

    return noContent();
  });
  server.use(http.delete(PHP_ENROLLMENT, send));

  await userEvent.click(await button('إلغاء التسجيل'));
  // Its name is the question, so screen readers read it when it gets the focus.
  const question = screen.getByRole('group', {
    name: /يبقى تقدّمك محفوظًا، ويمكنك العودة/,
  });
  expect(question).toHaveFocus();
  await userEvent.click(await button('تراجع'));
  expect(panel()).toHaveFocus();
  expect(send).not.toHaveBeenCalled();

  await confirmCancel();

  expect(await screen.findByText(CANCELLED)).toBeVisible();
  expect(await button('عد إلى الدورة')).toBeVisible();
  expect(panel()).toHaveFocus();
  expect(send).toHaveBeenCalledTimes(1);
});

test('coming back after a cancellation does not start with the confirmation', async () => {
  open(enrolled);
  server.use(
    http.delete(PHP_ENROLLMENT, () => {
      current = cancelled;

      return noContent();
    }),
    http.post(PHP_ENROLLMENT, () => data(enrolled)),
  );

  await confirmCancel();
  await userEvent.click(await button('عد إلى الدورة'));

  expect(await button('إلغاء التسجيل')).toBeVisible();
  expect(screen.queryByText('نعم، ألغِ التسجيل')).toBeNull();
});

test('pressing twice sends one request', async () => {
  open(null);
  const answer = later();
  const send = vi.fn(async () => {
    await answer.promise;

    return data(enrolled, 201);
  });
  server.use(http.post(PHP_ENROLLMENT, send));

  await userEvent.dblClick(await button('سجّل في الدورة'));
  expect(within(panel()).getByRole('status')).toHaveTextContent('جارٍ الإرسال…');
  expect(await button('سجّل في الدورة')).toHaveAttribute(
    'aria-disabled',
    'true',
  );
  answer.resolve();

  expect(await screen.findByText(ACTIVE)).toBeVisible();
  expect(send).toHaveBeenCalledTimes(1);
});

test('an old answer that arrives after enrolling does not undo it', async () => {
  open(null);
  await button('سجّل في الدورة');
  const old = later();
  const asked = vi.fn();
  server.use(
    http.get(PHP_ENROLLMENT, async () => {
      asked();
      await old.promise;

      return data(null);
    }),
    http.post(PHP_ENROLLMENT, async () => {
      // The user comes back to the tab while the request is on its way.
      returnToTab();
      await waitFor(() => {
        expect(asked).toHaveBeenCalled();
      });

      return data(enrolled, 201);
    }),
  );

  await userEvent.click(await button('سجّل في الدورة'));
  await screen.findByText(ACTIVE);
  old.resolve();
  await settle();

  expect(screen.getByText(ACTIVE)).toBeVisible();
});

test('an old answer that arrives after cancelling does not undo it', async () => {
  open(enrolled);
  await button('إلغاء التسجيل');
  const old = later();
  let asked = 0;
  server.use(
    http.get(PHP_ENROLLMENT, async () => {
      if (++asked === 1) {
        await old.promise;

        return data(enrolled);
      }

      return data(cancelled);
    }),
    http.delete(PHP_ENROLLMENT, async () => {
      returnToTab();
      await waitFor(() => {
        expect(asked).toBe(1);
      });

      return noContent();
    }),
  );

  await confirmCancel();
  await screen.findByText(CANCELLED);
  old.resolve();
  await settle();

  expect(screen.getByText(CANCELLED)).toBeVisible();
});

test('a cancellation counts even when the status cannot be read after it', async () => {
  open(enrolled);
  await button('إلغاء التسجيل');
  server.use(
    http.delete(PHP_ENROLLMENT, noContent),
    http.get(PHP_ENROLLMENT, () => new HttpResponse('?')),
  );

  await confirmCancel();

  expect(await screen.findByText(CANCELLED)).toBeVisible();
  await settle();
  expect(screen.getByText(CANCELLED)).toBeVisible();
});

describe('when the answer is lost', () => {
  test('and the change was made, the new status is all there is to say', async () => {
    open(null);
    const send = vi.fn(() => {
      current = enrolled;

      return HttpResponse.error();
    });
    server.use(http.post(PHP_ENROLLMENT, send));

    await userEvent.click(await button('سجّل في الدورة'));

    expect(await screen.findByText(ACTIVE)).toBeVisible();
    expect(screen.queryByRole('alert')).toBeNull();
    expect(send).toHaveBeenCalledTimes(1);

    // Settled for good, also when another tab cancels later.
    current = cancelled;
    returnToTab();
    expect(await screen.findByText(CANCELLED)).toBeVisible();
    expect(screen.queryByRole('alert')).toBeNull();
  });

  test('and nothing changed yet, it says so and lets the user try again', async () => {
    open(enrolled);
    server.use(http.delete(PHP_ENROLLMENT, () => HttpResponse.error()));

    await confirmCancel();

    expect(await screen.findByRole('alert')).toHaveTextContent(UNKNOWN);
    expect(screen.getByText(ACTIVE)).toBeVisible();

    server.use(
      http.delete(PHP_ENROLLMENT, () => {
        current = cancelled;

        return noContent();
      }),
    );
    await confirmCancel();

    expect(await screen.findByText(CANCELLED)).toBeVisible();
    expect(screen.queryByRole('alert')).toBeNull();
  });

  test('and the status is unknown too, it only offers to check', async () => {
    open(null);
    let isDown = false;
    server.use(
      http.post(PHP_ENROLLMENT, () => {
        isDown = true;
        current = enrolled;

        return HttpResponse.error();
      }),
      http.get(PHP_ENROLLMENT, () =>
        isDown ? new HttpResponse('?') : data(current),
      ),
    );

    await userEvent.click(await button('سجّل في الدورة'));

    const check = await button('تحقق من الحالة');
    expect(screen.getByRole('alert')).toHaveTextContent(UNKNOWN);
    expect(within(panel()).getAllByRole('button')).toEqual([check]);
    expect(screen.queryByText(NONE)).toBeNull();

    isDown = false;
    await userEvent.click(check);

    expect(await screen.findByText(ACTIVE)).toBeVisible();
    expect(screen.queryByRole('alert')).toBeNull();
    expect(panel()).toHaveFocus();
  });

  test('on an archived course, the panel and the focus stay', async () => {
    current = archived(enrolled);
    let isDown = false;
    renderApp('/courses/php', { user: sara });
    server.use(
      http.get(PHP, () => failure(404, 'not_found')),
      http.delete(PHP_ENROLLMENT, () => {
        isDown = true;

        return HttpResponse.error();
      }),
      http.get(PHP_ENROLLMENT, () =>
        isDown ? new HttpResponse('?') : data(current),
      ),
    );

    await confirmCancel();

    expect(await button('تحقق من الحالة')).toBeVisible();
    expect(panel()).toHaveFocus();
  });
});

test('says that instructors cannot enroll in their own course', async () => {
  open(null, { ...sara, roles: ['student', 'instructor'] });
  server.use(http.post(PHP_ENROLLMENT, () => failure(409, 'own_course')));

  await userEvent.click(await button('سجّل في الدورة'));

  expect(await screen.findByRole('alert')).toHaveTextContent(
    'لا يمكنك التسجيل في دورتك.',
  );
  expect(screen.getByText(NONE)).toBeVisible();
});

test('a server error can be tried again and leaves the status as it was', async () => {
  open(null);
  server.use(http.post(PHP_ENROLLMENT, () => failure(500, 'server_error')));
  await userEvent.click(await button('سجّل في الدورة'));
  expect(await screen.findByRole('alert')).toHaveTextContent('خطأ في الخادم');

  server.use(http.post(PHP_ENROLLMENT, () => data(enrolled, 201)));
  await userEvent.click(await button('سجّل في الدورة'));

  expect(await screen.findByText(ACTIVE)).toBeVisible();
  expect(screen.queryByRole('alert')).toBeNull();
});

test('enrolling in a course that was just archived ends on the unavailable page', async () => {
  open(null);
  const missing = () => failure(404, 'not_found');
  await button('سجّل في الدورة');
  server.use(
    http.post(PHP_ENROLLMENT, missing),
    http.get(PHP, missing),
    http.get(PHP_ENROLLMENT, missing),
  );

  await userEvent.click(await button('سجّل في الدورة'));

  expect(
    await screen.findByRole('heading', { name: 'الدورة غير متاحة' }),
  ).toBeVisible();
  expect(screen.getByRole('main')).toHaveFocus();
});

test('coming back to a course that was just archived shows the reason only', async () => {
  open(cancelled);
  await button('عد إلى الدورة');
  current = archived(cancelled);
  server.use(
    http.post(PHP_ENROLLMENT, () => failure(404, 'not_found')),
    http.get(PHP, () => failure(404, 'not_found')),
  );

  await userEvent.click(await button('عد إلى الدورة'));

  expect(await screen.findByText(/ما دامت مؤرشفة/)).toBeVisible();
  await waitFor(() => {
    expect(within(panel()).queryByRole('button')).toBeNull();
  });
  expect(screen.queryByRole('alert')).toBeNull();
});

test('a cancellation shows it when the course was archived meanwhile', async () => {
  open(enrolled);
  server.use(
    http.delete(PHP_ENROLLMENT, () => {
      current = archived(cancelled);
      server.use(http.get(PHP, () => failure(404, 'not_found')));

      return noContent();
    }),
  );

  await confirmCancel();

  expect(await screen.findByText(/ما دامت مؤرشفة/)).toBeVisible();
});

test('an archived course does not flash or lose the question when it is checked again', async () => {
  server.use(http.get(PHP, () => failure(404, 'not_found')));
  open(archived(enrolled));
  await userEvent.click(await button('إلغاء التسجيل'));
  const question = screen.getByText(/لن تتمكن من العودة/);
  const before = reads;

  returnToTab();
  await waitFor(() => {
    expect(reads).toBeGreaterThan(before);
  });
  await settle();

  expect(question).toBeVisible();
});

test('shows what another tab did', async () => {
  open(null);
  await button('سجّل في الدورة');
  current = enrolled;

  returnToTab();

  expect(await screen.findByText(ACTIVE)).toBeVisible();
});

describe('when the user is not the same any more', () => {
  test('the end of the session shows the login link', async () => {
    open(null);
    await button('سجّل في الدورة');
    server.use(
      http.post(PHP_ENROLLMENT, () => failure(401, 'unauthenticated')),
      http.get(ME, () => sessionResponse(null)),
    );

    await userEvent.click(await button('سجّل في الدورة'));

    expect(
      await screen.findByRole('link', { name: 'سجّل الدخول للتسجيل في الدورة' }),
    ).toBeVisible();
    // The page may load again for a guest, and then the focus moves to it.
    await settle();
    expect(document.body).not.toHaveFocus();
    expect(screen.queryByRole('alert')).toBeNull();
  });

  test.each(['read', 'write'])(
    'a lost student role shows up after a refused %s',
    async (kind) => {
      open(null);
      await button('سجّل في الدورة');
      const refuse = () => failure(403, 'forbidden');
      server.use(
        http.get(ME, () => sessionResponse({ ...sara, roles: [] })),
        kind === 'read'
          ? http.get(PHP_ENROLLMENT, refuse)
          : http.post(PHP_ENROLLMENT, refuse),
      );

      if (kind === 'read') {
        returnToTab();
      } else {
        await userEvent.click(await button('سجّل في الدورة'));
      }

      expect(
        await screen.findByText('التسجيل متاح لحسابات الطلاب.'),
      ).toBeVisible();
    },
  );

  test('a refused request asks about the user once, not forever', async () => {
    server.use(http.get(PHP_ENROLLMENT, () => failure(403, 'forbidden')));
    const { client } = renderApp('/courses/php', { user: sara });
    const me = vi.fn(() => sessionResponse(sara));
    server.use(http.get(ME, me));

    expect(await screen.findByRole('alert')).toHaveTextContent('صلاحية');
    await waitFor(() => {
      expect(client.isFetching()).toBe(0);
    });
    await settle();

    // The second one can be the question that starts every page.
    expect(me.mock.calls.length).toBeLessThanOrEqual(2);
  });

  test('a late answer for the old user is not shown or kept', async () => {
    const { client } = open(null);
    await button('سجّل في الدورة');
    const answer = later();
    server.use(
      http.post(PHP_ENROLLMENT, async () => {
        await answer.promise;

        return data(enrolled, 201);
      }),
      http.get(ME, () => sessionResponse(omar)),
    );
    await userEvent.click(await button('سجّل في الدورة'));

    // Another tab logged in as Omar, who is not enrolled.
    returnToTab();
    await screen.findByRole('link', { name: 'Omar' });

    // Omar does not wait for Sara's request.
    expect(await screen.findByText(NONE)).toBeVisible();
    answer.resolve();
    await settle();

    expect(await screen.findByText(NONE)).toBeVisible();
    expect(client.getQueryData(['enrollments', sara.id, 'php'])).not.toEqual(
      enrolled,
    );
  });

  test('an error of the old user is not shown to the new one', async () => {
    open(null);
    server.use(http.post(PHP_ENROLLMENT, () => failure(409, 'own_course')));
    await userEvent.click(await button('سجّل في الدورة'));
    await screen.findByRole('alert');
    server.use(http.get(ME, () => sessionResponse(omar)));

    returnToTab();
    await screen.findByRole('link', { name: 'Omar' });

    expect(await screen.findByText(NONE)).toBeVisible();
    expect(screen.queryByRole('alert')).toBeNull();
  });
});
