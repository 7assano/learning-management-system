import { focusManager } from '@tanstack/react-query';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { afterEach, beforeEach, expect, test } from 'vitest';

import type { User } from '@/features/auth/authApi';
import type { Enrollment } from '@/features/courses/coursesApi';
import {
  archived,
  cancelled,
  data,
  details,
  enrolled,
  php,
  PHP,
  PHP_ENROLLED,
  PHP_ENROLLMENT,
  progressOf,
} from '@/test/courses';
import { later } from '@/test/later';
import { ME, renderApp, sara, sessionResponse } from '@/test/renderApp';
import { server } from '@/test/server';

// The page is loaded on demand. Loading it here keeps that out of the tests.
import '@/features/courses/LessonPage';

const omar: User = { ...sara, id: 2, name: 'Omar', email: 'omar@example.com' };
const LIST = '/api/v1/me/enrollments';

const design: Enrollment = {
  ...enrolled,
  id: 9,
  course: { id: 9, title: 'التصميم', slug: 'design', status: 'published' },
};

let asked: string[];
let answer: (query: URLSearchParams) => Response | Promise<Response>;

function list(items: Enrollment[], { current = 1, last = 1 } = {}) {
  return HttpResponse.json({
    data: items,
    links: {},
    meta: {
      current_page: current,
      last_page: last,
      total: items.length + (last - 1) * 20,
    },
  });
}

const card = async (title = 'أساسيات PHP') => {
  const link = await screen.findByRole('link', { name: title });

  return within(link.closest('li') as HTMLElement);
};

function returnToTab() {
  act(() => {
    focusManager.setFocused(false);
    focusManager.setFocused(true);
  });
}

beforeEach(() => {
  asked = [];
  answer = () => list([enrolled]);
  server.use(
    http.get(LIST, ({ request }) => {
      const { search, searchParams } = new URL(request.url);
      asked.push(search);

      return answer(searchParams);
    }),
  );
});

afterEach(() => {
  focusManager.setFocused(undefined);
});

test('shows the courses of a student with their progress', async () => {
  renderApp('/my-courses', { user: sara });

  const course = await card();
  expect(course.getByText(/1 من 2 \(50%\)/)).toBeVisible();
  expect(course.getByText('سجّلت في 1 أبريل 2026.')).toBeVisible();
  expect(screen.getByRole('link', { name: 'أساسيات PHP' })).toHaveAttribute(
    'href',
    '/courses/php',
  );
  expect(course.queryByText('مكتملة')).toBeNull();
  expect(document.title).toContain('دوراتي');
  expect(asked).toEqual(['?status=active&page=1']);
});

test('marks completed and archived courses', async () => {
  answer = () =>
    list([
      {
        ...archived(enrolled),
        completed_at: '2026-05-01T08:00:00.000000Z',
        progress: progressOf(2, 2),
      },
    ]);
  renderApp('/my-courses', { user: sara });

  const course = await card();
  expect(course.getByText('مكتملة')).toBeVisible();
  expect(course.getByText('مؤرشفة')).toBeVisible();
  expect(course.getByText('أُكملت الدورة في 1 مايو 2026.')).toBeVisible();
});

test('a course with a new lesson is not complete any more', async () => {
  answer = () =>
    list([{ ...enrolled, completed_at: '2026-05-01T08:00:00.000000Z' }]);
  renderApp('/my-courses', { user: sara });

  const course = await card();
  expect(course.queryByText('مكتملة')).toBeNull();
  expect(course.getByText('سبق أن أكملت الدورة في 1 مايو 2026.')).toBeVisible();
});

test('a course without lessons is not complete', async () => {
  answer = () => list([{ ...enrolled, progress: progressOf(0, 0) }]);
  renderApp('/my-courses', { user: sara });

  const course = await card();
  expect(course.getByText('لم يُضف محتوى بعد.')).toBeVisible();
  expect(course.queryByText('مكتملة')).toBeNull();
});

test('the address holds the status and the page', async () => {
  answer = (query) =>
    query.get('status') === 'cancelled'
      ? list([{ ...cancelled }], {
          current: Number(query.get('page')),
          last: 2,
        })
      : list([design]);
  const { router } = renderApp('/my-courses', { user: sara });
  await card('التصميم');

  await userEvent.click(screen.getByRole('link', { name: 'الملغاة' }));
  await card();
  expect(screen.queryByText('التصميم')).toBeNull();
  expect(screen.getByRole('link', { name: 'الملغاة' })).toHaveAttribute(
    'aria-current',
    'page',
  );
  await userEvent.click(await screen.findByRole('link', { name: 'التالي' }));

  expect(await screen.findByText('الصفحة 2 من 2')).toBeVisible();
  expect(router.state.location.search).toBe('?status=cancelled&page=2');
  expect(screen.getByRole('heading', { level: 2 })).toHaveFocus();
});

test.each(['?status=x&page=0', '?status=&page=abc', '?page=100001'])(
  'the address %s shows the first page of the active courses',
  async (search) => {
    renderApp(`/my-courses${search}`, { user: sara });

    await card();
    expect(asked).toEqual(['?status=active&page=1']);
  },
);

test('says when there is nothing', async () => {
  answer = () => list([]);
  renderApp('/my-courses', { user: sara });

  expect(await screen.findByText('لست مسجّلًا في أي دورة الآن.')).toBeVisible();
  await userEvent.click(screen.getByRole('link', { name: 'الملغاة' }));
  expect(
    await screen.findByText('لا توجد دورات ألغيت تسجيلك فيها.'),
  ).toBeVisible();
});

test('leads back from a page after the last', async () => {
  answer = (query) =>
    query.get('page') === '9'
      ? list([], { current: 9, last: 2 })
      : list([enrolled]);
  renderApp('/my-courses?page=9', { user: sara });

  await userEvent.click(
    await screen.findByRole('link', { name: 'الذهاب إلى الصفحة الأولى' }),
  );
  expect(await card()).toBeDefined();
});

test('can be tried again', async () => {
  answer = () => new HttpResponse('?');
  renderApp('/my-courses', { user: sara });
  const retry = await screen.findByRole('button', { name: 'إعادة المحاولة' });
  answer = () => list([enrolled]);

  await userEvent.click(retry);

  expect(await card()).toBeDefined();
});

test('a guest has to log in', async () => {
  const { router } = renderApp('/my-courses');

  expect(
    await screen.findByRole('heading', { name: 'تسجيل الدخول' }),
  ).toBeVisible();
  expect(router.state.location.state).toMatchObject({ from: '/my-courses' });
  expect(screen.queryByRole('link', { name: 'دوراتي' })).toBeNull();
  expect(asked).toEqual([]);
});

test('users who are no students are told so, without a link in the header', async () => {
  renderApp('/my-courses', { user: { ...sara, roles: ['instructor'] } });

  expect(await screen.findByText('هذه الصفحة لحسابات الطلاب.')).toBeVisible();
  expect(screen.queryByRole('link', { name: 'دوراتي' })).toBeNull();
  expect(asked).toEqual([]);
});

test('never shows the list of the user before', async () => {
  renderApp('/my-courses', { user: sara });
  await card();
  const own = later();
  answer = async () => {
    await own.promise;

    return list([design]);
  };
  server.use(http.get(ME, () => sessionResponse(omar)));

  returnToTab();
  await screen.findByRole('link', { name: 'Omar' });

  expect(screen.queryByText('أساسيات PHP')).toBeNull();
  own.resolve();
  expect(await card('التصميم')).toBeDefined();
  expect(screen.queryByText('أساسيات PHP')).toBeNull();
});

test('shows the new progress after a lesson was completed', async () => {
  document.cookie = 'XSRF-TOKEN=abc; path=/';
  let completed = [1];
  const now = () => ({
    ...enrolled,
    progress: progressOf(completed.length, 2),
  });
  answer = () => list([now()]);
  server.use(
    http.get(PHP, () => data(php)),
    http.get(PHP_ENROLLMENT, () => data(now())),
    http.get(PHP_ENROLLED, () => data(details(completed))),
    http.get('/api/v1/lessons/2', () =>
      data({ id: 2, title: 'المتغيرات', type: 'text', content: 'نص' }),
    ),
    http.put('/api/v1/lessons/2/completion', () => {
      completed = [1, 2];

      return data({
        lesson: { id: 2, completed_at: '2026-05-01T08:00:00.000000Z' },
        enrollment: { ...now(), completed_at: '2026-05-01T08:00:00.000000Z' },
      });
    }),
  );
  renderApp('/my-courses', { user: sara });
  await card();
  await userEvent.click(screen.getByRole('link', { name: 'أساسيات PHP' }));
  await userEvent.click(await screen.findByRole('link', { name: /تابع/ }));
  await userEvent.click(
    await screen.findByRole('button', { name: 'إكمال الدرس' }),
  );
  await screen.findByRole('button', { name: 'تراجع عن الإكمال' });

  const reload = later();
  answer = async () => {
    await reload.promise;

    return list([now()]);
  };
  await userEvent.click(screen.getByRole('link', { name: 'دوراتي' }));

  // The old number is not even there while the list loads.
  expect(await screen.findByText('جارٍ التحميل…')).toBeVisible();
  expect(screen.queryByText(/1 من 2/)).toBeNull();
  reload.resolve();
  expect((await card()).getByText(/2 من 2 \(100%\)/)).toBeVisible();
  await waitFor(() => {
    expect(screen.getByText('مكتملة')).toBeVisible();
  });
});
