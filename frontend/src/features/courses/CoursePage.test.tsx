import { focusManager } from '@tanstack/react-query';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';

import type { User } from '@/features/auth/authApi';
import {
  archived,
  cancelled,
  data,
  enrolled,
  failure,
  php,
  PHP,
  PHP_ENROLLED,
  PHP_ENROLLMENT,
} from '@/test/courses';
import { later } from '@/test/later';
import { renderApp, sara, sessionResponse } from '@/test/renderApp';
import { server } from '@/test/server';

const teacher: User = { ...sara, roles: ['instructor'] };

const panel = () => screen.findByRole('region', { name: 'التسجيل في الدورة' });
const title = () =>
  screen.findByRole('heading', { level: 1, name: 'أساسيات PHP' });
const unavailable = () =>
  screen.findByRole('heading', { level: 1, name: 'الدورة غير متاحة' });

const missing = () => failure(404, 'not_found');

function answers(course: () => Response, enrollment?: () => Response) {
  server.use(http.get(PHP, course));

  if (enrollment) {
    server.use(http.get(PHP_ENROLLMENT, enrollment));
  }
}

beforeEach(() => {
  server.use(http.get(PHP_ENROLLED, () => data({ course: php })));
});

afterEach(() => {
  focusManager.setFocused(undefined);
});

beforeEach(() => {
  document.cookie = 'XSRF-TOKEN=abc; path=/';
});

test('shows a guest the course and its outline, but asks nothing about them', async () => {
  answers(() => data(php));
  renderApp('/courses/php');

  expect(await title()).toBeVisible();
  await waitFor(() => {
    expect(document.title).toBe('أساسيات PHP | منصة إدارة التعلم');
  });
  expect(screen.getByText('Omar')).toBeVisible();

  // Written by users, so it stays text.
  const description = within(
    screen.getByRole('region', { name: 'عن الدورة' }),
  ).getByText(/السطر الأول/);
  expect(description.textContent).toBe(php.description);
  expect(description).toHaveClass('whitespace-pre-line');

  const [first, second] = screen.getAllByRole('listitem');
  expect(first).toHaveTextContent('المقدمةفيديوالمدة: 4:05معاينة مجانية');
  expect(second?.textContent).toBe('المتغيراتنص');
  expect(screen.getByText('لا توجد دروس في هذا القسم بعد.')).toBeVisible();

  const link = within(await panel()).getByRole('link', {
    name: 'سجّل الدخول للتسجيل في الدورة',
  });
  await userEvent.click(link);
  expect(
    await screen.findByRole('heading', { level: 1, name: 'تسجيل الدخول' }),
  ).toBeVisible();
});

test('a guest comes back to the course after logging in, and is not enrolled by it', async () => {
  answers(
    () => data(php),
    () => data(null),
  );
  const { router } = renderApp('/courses/php');
  server.use(http.post('/api/v1/auth/login', () => data(sara)));

  await userEvent.click(
    await screen.findByRole('link', { name: 'سجّل الدخول للتسجيل في الدورة' }),
  );
  await userEvent.type(
    screen.getByLabelText('البريد الإلكتروني'),
    'sara@example.com',
  );
  await userEvent.type(screen.getByLabelText('كلمة المرور'), 'password{Enter}');

  // An enrollment on its own would be a request without a handler, which fails.
  expect(
    await screen.findByRole('button', { name: 'سجّل في الدورة' }),
  ).toBeVisible();
  expect(router.state.location.pathname).toBe('/courses/php');
});

test('leaves out a description that is not there', async () => {
  answers(() => data({ ...php, description: null, sections: [] }));
  renderApp('/courses/php');

  await title();
  expect(screen.queryByRole('heading', { name: 'عن الدورة' })).toBeNull();
  expect(screen.getByText('لم يُضف محتوى بعد.')).toBeVisible();
});

test('tells users who are not students why they cannot enroll', async () => {
  answers(() => data(php));
  renderApp('/courses/php', { user: teacher });

  expect(await screen.findByText('التسجيل متاح لحسابات الطلاب.')).toBeVisible();
});

test.each([
  ['never enrolled', null, 'لست مسجّلًا في هذه الدورة.', 'سجّل في الدورة'],
  ['active', enrolled, 'أنت مسجّل في هذه الدورة.', 'إلغاء التسجيل'],
  [
    'cancelled',
    cancelled,
    'ألغيت تسجيلك في هذه الدورة. تقدّمك محفوظ.',
    'عد إلى الدورة',
  ],
])(
  'shows a student who is %s what they can do',
  async (_, answer, text, button) => {
    answers(
      () => data(php),
      () => data(answer),
    );
    renderApp('/courses/php', { user: sara });

    expect(await screen.findByText(text)).toHaveRole('status');
    const buttons = within(await panel()).getAllByRole('button');
    expect(buttons.map((element) => element.textContent)).toEqual([button]);
  },
);

test.each([
  [2, 2, 100, 'الدروس المكتملة: 2 من 2 (100%)'],
  [2, 4, 50, 'الدروس المكتملة: 2 من 4 (50%)'],
])(
  'shows the progress of today, not the first completion (%i of %i)',
  async (completed_lessons, total_lessons, percentage, text) => {
    answers(
      () => data(php),
      () =>
        data({
          ...enrolled,
          completed_at: '2026-05-01T08:00:00Z',
          progress: { completed_lessons, total_lessons, percentage },
        }),
    );
    renderApp('/courses/php', { user: sara });

    expect(await screen.findByText(text)).toBeVisible();
  },
);

test('an archived course stays open for its student', async () => {
  answers(missing, () => data(archived(enrolled)));
  renderApp('/courses/php', { user: sara });

  expect(await title()).toBeVisible();
  expect(screen.getByText(/وهي مؤرشفة الآن/)).toHaveRole('status');
  expect(screen.getByText(/1 من 2/)).toBeVisible();

  await userEvent.click(screen.getByRole('button', { name: 'إلغاء التسجيل' }));
  expect(
    screen.getByText(/لن تتمكن من العودة إليها ما دامت كذلك/),
  ).toBeVisible();
});

test('an archived course shows its outline to its student', async () => {
  let isDown = true;
  answers(missing, () => data(archived(enrolled)));
  server.use(
    http.get(PHP_ENROLLED, () =>
      isDown ? new HttpResponse('?') : data({ course: php }),
    ),
  );
  renderApp('/courses/php', { user: sara });

  const retry = await screen.findByRole('button', { name: 'إعادة المحاولة' });
  expect(await title()).toBeVisible();
  isDown = false;
  await userEvent.click(retry);

  expect(await screen.findByRole('link', { name: 'المقدمة' })).toHaveAttribute(
    'href',
    '/courses/php/lessons/1',
  );
});

test('an archived course has no outline for a student who left it', async () => {
  const asked = vi.fn(() => data({ course: php }));
  server.use(http.get(PHP_ENROLLED, asked));
  answers(missing, () => data(archived(cancelled)));
  renderApp('/courses/php', { user: sara });

  expect(await screen.findByText(/ما دامت مؤرشفة/)).toBeVisible();
  expect(asked).not.toHaveBeenCalled();
});

test('says why a student cannot come back to an archived course', async () => {
  answers(missing, () => data(archived(cancelled)));
  renderApp('/courses/php', { user: sara });

  expect(await title()).toBeVisible();
  expect(
    screen.getByText(/لا يمكنك العودة إليها ما دامت مؤرشفة/),
  ).toBeVisible();
  expect(within(await panel()).queryByRole('button')).toBeNull();
});

test.each([
  ['a guest', null],
  ['a user who is no student', teacher],
  ['a student without an enrollment', sara],
])('a missing course is unavailable for %s', async (_, user) => {
  answers(missing, missing);
  renderApp('/courses/php', { user });

  expect(await unavailable()).toBeVisible();
  expect(screen.getByRole('link', { name: 'تصفّح الدورات' })).toHaveAttribute(
    'href',
    '/courses',
  );
});

test('does not call a course unavailable before the user is known', async () => {
  const session = later();
  answers(missing, () => data(archived(enrolled)));
  renderApp('/courses/php', {
    answer: async () => {
      await session.promise;

      return sessionResponse(sara);
    },
  });

  expect(within(await panel()).getByText('جارٍ التحميل…')).toBeVisible();
  expect(screen.queryByText('الدورة غير متاحة')).toBeNull();
  session.resolve();

  expect(await title()).toBeVisible();
});

test('the course stays readable when the session cannot be checked', async () => {
  let isDown = true;
  answers(
    () => data(php),
    () => data(null),
  );
  renderApp('/courses/php', {
    answer: () => (isDown ? new HttpResponse('?') : sessionResponse(sara)),
  });
  await title();

  const retry = await within(await panel()).findByRole('button', {
    name: 'إعادة المحاولة',
  });
  expect(screen.getByText('المقدمة')).toBeVisible();
  isDown = false;
  await userEvent.click(retry);

  expect(
    await screen.findByRole('button', { name: 'سجّل في الدورة' }),
  ).toBeVisible();
});

test('an enrollment that cannot be read can be asked for again', async () => {
  let isDown = true;
  answers(
    () => data(php),
    () => (isDown ? new HttpResponse('?') : data(enrolled)),
  );
  renderApp('/courses/php', { user: sara });

  const retry = await screen.findByRole('button', { name: 'إعادة المحاولة' });
  isDown = false;
  await userEvent.click(retry);

  expect(await screen.findByText('أنت مسجّل في هذه الدورة.')).toBeVisible();
});

test('a course that fails to load can be loaded again', async () => {
  let isDown = true;
  answers(() => (isDown ? new HttpResponse('?') : data(php)));
  renderApp('/courses/php');

  const retry = await screen.findByRole('button', { name: 'إعادة المحاولة' });
  isDown = false;
  await userEvent.click(retry);

  expect(await title()).toBeVisible();
});

test.each([
  ['null', () => data(null)],
  ['a published course', () => data(cancelled)],
])(
  'loads a course again when it was restored meanwhile, and the enrollment says %s',
  async (_, enrollment) => {
    let calls = 0;
    answers(() => (++calls === 1 ? missing() : data(php)), enrollment);
    renderApp('/courses/php', { user: sara });

    expect(await title()).toBeVisible();
    expect(await screen.findByText('المقدمة')).toBeVisible();
    expect(calls).toBe(2);
  },
);

test.each([
  ['its student', () => data(archived(enrolled)), title],
  ['others', missing, unavailable],
])(
  'loads a course again when it was archived meanwhile, for %s',
  async (_, enrollment, heading) => {
    const read = later();
    let calls = 0;
    answers(() => (++calls === 1 ? data(php) : missing()));
    server.use(
      http.get(PHP_ENROLLMENT, async () => {
        await read.promise;

        return enrollment();
      }),
    );
    renderApp('/courses/php', { user: sara });
    expect(await screen.findByText('المقدمة')).toBeVisible();
    read.resolve();

    await waitFor(() => {
      expect(screen.queryByText('المقدمة')).toBeNull();
    });
    expect(await heading()).toBeVisible();
    expect(calls).toBe(2);
  },
);

test('waits for a course that may have been restored instead of calling it unavailable', async () => {
  const restored = later();
  const asked = vi.fn();
  server.use(
    http.get(PHP, async () => {
      asked();

      if (asked.mock.calls.length === 1) return missing();
      await restored.promise;

      return data(php);
    }),
    http.get(PHP_ENROLLMENT, () => data(null)),
  );
  renderApp('/courses/php', { user: sara });

  await waitFor(() => {
    expect(asked).toHaveBeenCalledTimes(2);
  });
  expect(await screen.findByText('جارٍ التحميل…')).toBeVisible();
  expect(screen.queryByText('الدورة غير متاحة')).toBeNull();
  restored.resolve();

  expect(await title()).toBeVisible();
});

test('an enrolled student never reads that the course is unavailable when it is archived', async () => {
  let isArchived = false;
  const read = later();
  answers(() => (isArchived ? missing() : data(php)));
  server.use(
    http.get(PHP_ENROLLMENT, async () => {
      if (!isArchived) return data(enrolled);
      await read.promise;

      return data(archived(enrolled));
    }),
  );
  renderApp('/courses/php', { user: sara });
  await userEvent.click(
    await screen.findByRole('button', { name: 'إلغاء التسجيل' }),
  );
  isArchived = true;

  act(() => {
    focusManager.setFocused(false);
    focusManager.setFocused(true);
  });

  // The course answers first. The question stays, and so does the title.
  await waitFor(() => {
    expect(screen.queryByText('المقدمة')).toBeNull();
  });
  expect(await title()).toBeVisible();
  expect(screen.getByText(/هل تريد إلغاء تسجيلك/)).toBeVisible();
  read.resolve();

  expect(await screen.findByText(/لن تتمكن من العودة/)).toBeVisible();
});

test('asks for the enrollment again when the course was archived right after it', async () => {
  const course = later();
  let isArchived = false;
  server.use(
    http.get(PHP, async () => {
      await course.promise;

      return missing();
    }),
    http.get(PHP_ENROLLMENT, () =>
      data(isArchived ? archived(enrolled) : enrolled),
    ),
  );
  const { client } = renderApp('/courses/php', { user: sara });
  await waitFor(() => {
    expect(client.getQueryData(['enrollments', sara.id, 'php'])).toEqual(
      enrolled,
    );
  });
  isArchived = true;
  course.resolve();

  expect(await screen.findByText(/وهي مؤرشفة الآن/)).toBeVisible();
});

test('two answers that keep contradicting each other do not repeat requests', async () => {
  const course = vi.fn(missing);
  answers(course, () => data(null));
  renderApp('/courses/php', { user: sara });

  expect(await unavailable()).toBeVisible();
  await new Promise((done) => setTimeout(done, 100));
  expect(course.mock.calls.length).toBeLessThanOrEqual(3);
});

test('a slug cannot reach another part of the API', async () => {
  const asked = vi.fn();
  server.use(
    http.get('/api/v1/*', ({ request }) => {
      asked(new URL(request.url).pathname);

      return missing();
    }),
  );
  renderApp('/courses/..%2Fauth%2Fme');

  expect(await unavailable()).toBeVisible();
  expect(asked.mock.calls).toEqual([['/api/v1/courses/..%2Fauth%2Fme']]);
});
