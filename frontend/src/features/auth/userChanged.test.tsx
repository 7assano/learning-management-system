import type { QueryClient } from '@tanstack/react-query';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { beforeEach, describe, expect, test } from 'vitest';

import { setShownUser } from '@/api/shownUser';
import { logout, type User } from '@/features/auth/authApi';
import {
  cancelEnrollment,
  enroll,
  fetchEnrolledCourse,
  fetchEnrollment,
  fetchLesson,
  fetchMyCourses,
  saveCompletion,
} from '@/features/courses/coursesApi';
import {
  data,
  details,
  enrolled,
  failure,
  pageOf,
  php,
  phpSummary,
  progressOf,
} from '@/test/courses';
import { later } from '@/test/later';
import { ME, renderApp, sara, sessionResponse } from '@/test/renderApp';
import { server } from '@/test/server';

// The page is loaded on demand. Loading it here keeps that out of the first test.
import '@/features/courses/LessonPage';

/**
 * This tab shows Sara, or nobody, while Omar has logged in from another tab.
 * The server below refuses like the real one.
 */
const omar: User = { ...sara, id: 2, name: 'Omar', email: 'omar@example.com' };

const LESSON = '/courses/php/lessons/2';

/** Who is logged in for the server. */
let current: User | null;
/** Requests that the server did, as "method path user". */
let done: string[];
/** Requests that it refused. */
let refused: string[];
let isEnrolled: Record<number, boolean>;

const nameOf = (id: string | null) =>
  id === '1' ? 'Sara' : id === '2' ? 'Omar' : (id ?? 'nobody');

const settle = () => act(() => new Promise((ready) => setTimeout(ready, 50)));
const button = (name: string) => screen.findByRole('button', { name });
const account = (name: string) => screen.findByRole('link', { name });
const writes = (list: string[]) => list.filter((it) => !it.startsWith('GET'));

function enrollmentOf(user: User | null) {
  return user && isEnrolled[user.id]
    ? { ...enrolled, id: user.id * 10 + 3 }
    : null;
}

function answer(method: string, path: string): Response {
  const enrollment = enrollmentOf(current);

  switch (`${method} ${path}`) {
    case 'GET /courses':
      return pageOf([phpSummary]);
    case 'GET /categories':
      return data([]);
    case 'GET /courses/php':
      return data(php);
    case 'GET /courses/php/enrollment':
      return data(enrollment);
    case 'GET /me/enrollments':
      return HttpResponse.json({
        data: [
          {
            ...enrolled,
            course: {
              ...enrolled.course,
              title: `دورة ${current?.name ?? ''}`,
            },
          },
        ],
        meta: { current_page: 1, last_page: 1, total: 1 },
      });
    case 'GET /me/enrollments/13':
    case 'GET /me/enrollments/23':
      return enrollment && path.endsWith(String(enrollment.id))
        ? data(details(current === omar ? [1, 2] : [1], enrollment))
        : failure(404, 'not_found');
    case 'GET /lessons/2':
      return data({
        ...php.sections[0]?.lessons[1],
        content: `نص يراه ${current?.name ?? 'الزائر'}`,
        video_url: null,
      });
    case 'PUT /lessons/2/completion':
    case 'DELETE /lessons/2/completion':
      return data({
        lesson: { id: 2, completed_at: null },
        enrollment: {
          id: enrollment?.id,
          completed_at: null,
          progress: progressOf(1, 2),
        },
      });
    default:
      return new HttpResponse(null, { status: 204 });
  }
}

beforeEach(() => {
  document.cookie = 'XSRF-TOKEN=abc; path=/';
  current = sara;
  done = [];
  refused = [];
  isEnrolled = { 1: true, 2: true };
  server.use(
    http.all('/api/v1/*', ({ request }) => {
      const path = new URL(request.url).pathname.replace('/api/v1', '');
      const shown = request.headers.get('X-User-Id');
      const line = `${request.method} ${path} ${nameOf(shown)}`;

      if (current && shown !== null && shown !== String(current.id)) {
        refused.push(line);

        return failure(409, 'user_changed');
      }

      done.push(line);

      return answer(request.method, path);
    }),
  );
});

/** Shows the page to this user. Then Omar logs in elsewhere. */
async function openThenOmarLogsIn(
  path: string,
  ready: () => Promise<unknown>,
  shown: User | null = sara,
) {
  current = shown;
  const app = renderApp(path, { answer: () => sessionResponse(current) });
  await ready();
  await settle();
  current = omar;
  done = [];

  return app;
}

/** Nothing of Sara is left, also not where only a later page would find it. */
function expectNothingOfSara(client: QueryClient) {
  const keys = client
    .getQueryCache()
    .getAll()
    .filter(({ queryKey }) => queryKey[1] === sara.id);

  expect(keys.filter((query) => query.state.data !== undefined)).toEqual([]);
  expect(screen.queryByText('Sara')).toBeNull();
}

describe('a change from an old tab', () => {
  test.each([
    ['completing a lesson', LESSON, 'إكمال الدرس', 'PUT /lessons/2/completion'],
    ['logging out', '/', 'تسجيل الخروج', 'POST /auth/logout'],
    [
      'enrolling',
      '/courses/php',
      'سجّل في الدورة',
      'POST /courses/php/enrollment',
    ],
  ])(
    '%s is refused, not sent again, and shows the new user',
    async (_, path, name, request) => {
      if (request.startsWith('POST /courses')) isEnrolled = {};

      const { client } = await openThenOmarLogsIn(path, () => button(name));
      await userEvent.click(await button(name));

      expect(await account('Omar')).toBeVisible();
      await settle();
      expect(writes(refused)).toEqual([`${request} Sara`]);
      expect(writes(done)).toEqual([]);
      expectNothingOfSara(client);
    },
  );

  test('asks for nothing more while nobody knows who it is now', async () => {
    await openThenOmarLogsIn(LESSON, () => button('إكمال الدرس'));
    const session = later();
    server.use(
      http.get(ME, async () => {
        await session.promise;

        return sessionResponse(omar);
      }),
    );
    await userEvent.click(await button('إكمال الدرس'));
    await waitFor(() => {
      expect(screen.queryByText('Sara')).toBeNull();
    });
    await settle();

    expect(refused).toEqual(['PUT /lessons/2/completion Sara']);
    expect(done).toEqual([]);
    session.resolve();
    expect(await account('Omar')).toBeVisible();
  });

  test('undoing a completion is refused too', async () => {
    server.use(
      http.get('/api/v1/me/enrollments/13', () =>
        data(details([1, 2], { ...enrolled, id: 13 })),
      ),
    );
    await openThenOmarLogsIn(LESSON, () => button('تراجع عن الإكمال'));
    await userEvent.click(await button('تراجع عن الإكمال'));

    expect(await account('Omar')).toBeVisible();
    await settle();
    expect(writes(refused)).toEqual(['DELETE /lessons/2/completion Sara']);
    expect(writes(done)).toEqual([]);
  });

  test('cancelling the enrollment is refused too', async () => {
    await openThenOmarLogsIn('/courses/php', () => button('إلغاء التسجيل'));
    await userEvent.click(await button('إلغاء التسجيل'));
    await userEvent.click(await button('نعم، ألغِ التسجيل'));

    expect(await account('Omar')).toBeVisible();
    await settle();
    expect(writes(refused)).toEqual(['DELETE /courses/php/enrollment Sara']);
    expect(writes(done)).toEqual([]);
  });

  test('a question that the old user left open is gone', async () => {
    const { client } = await openThenOmarLogsIn('/courses/php', () =>
      button('إلغاء التسجيل'),
    );
    await userEvent.click(await button('إلغاء التسجيل'));
    await button('نعم، ألغِ التسجيل');

    await act(() => client.refetchQueries({ queryKey: ['me'] }));
    await account('Omar');

    expect(await button('إلغاء التسجيل')).toBeVisible();
    expect(screen.queryByRole('button', { name: /نعم/ })).toBeNull();
  });

  test('the page then works for the new user', async () => {
    isEnrolled = {};
    await openThenOmarLogsIn('/courses/php', () => button('سجّل في الدورة'));
    await userEvent.click(await button('سجّل في الدورة'));
    await account('Omar');
    await userEvent.click(await button('سجّل في الدورة'));

    await waitFor(() => {
      expect(writes(done)).toEqual(['POST /courses/php/enrollment Omar']);
    });
  });

  test('a refused logout keeps the focus on the page', async () => {
    await openThenOmarLogsIn('/', () => button('تسجيل الخروج'));
    await userEvent.click(await button('تسجيل الخروج'));

    expect(await account('Omar')).toBeVisible();
    expect(screen.getByRole('main')).toHaveFocus();
  });
});

describe('reading from an old tab', () => {
  test('never shows data of the new user under the old name', async () => {
    const { client } = await openThenOmarLogsIn('/my-courses', () =>
      screen.findByRole('heading', { name: 'دورة Sara' }),
    );
    const session = later();
    server.use(
      http.get(ME, async () => {
        await session.promise;

        return sessionResponse(omar);
      }),
    );

    void client.invalidateQueries({ queryKey: ['my-courses'] });

    // Sara goes before anybody knows who it is now.
    await waitFor(() => {
      expect(screen.queryByText('Sara')).toBeNull();
    });
    expect(screen.queryByText(/^دورة /)).toBeNull();
    expect(done).toEqual([]);
    session.resolve();

    expect(await screen.findByText('دورة Omar')).toBeVisible();
    expectNothingOfSara(client);
  });

  test('a tab without a user finds the new one', async () => {
    const { router } = await openThenOmarLogsIn(
      '/',
      () => screen.findByRole('link', { name: 'تسجيل الدخول' }),
      null,
    );
    await act(() => router.navigate('/courses'));

    expect(await account('Omar')).toBeVisible();
    expect(await screen.findByText('أساسيات PHP')).toBeVisible();
    expect(refused.length).toBeGreaterThan(0);
    expect(refused.every((line) => line.endsWith('guest'))).toBe(true);
  });

  test('stops and forgets everything of the old user at once', async () => {
    const { client } = await openThenOmarLogsIn('/courses/php', () =>
      button('إلغاء التسجيل'),
    );
    const course = later();
    server.use(
      http.get('/api/v1/courses/php', async () => {
        await course.promise;

        return data(php);
      }),
    );
    const reading = () =>
      client.isFetching({ queryKey: ['courses', 'details', 'php'] });
    void client.invalidateQueries({ queryKey: ['courses'] });
    expect(reading()).toBe(1);
    client.setQueryData(['private', sara.id], 'for Sara');
    const session = later();
    server.use(
      http.get(ME, async () => {
        await session.promise;

        return sessionResponse(omar);
      }),
    );

    await userEvent.click(await button('تسجيل الخروج'));
    await waitFor(() => {
      expect(screen.queryByText('Sara')).toBeNull();
    });

    // Nobody has said yet who it is now.
    expect(reading()).toBe(0);
    expect(client.getQueryData(['private', sara.id])).toBeUndefined();
    session.resolve();
    course.resolve();
    expect(await account('Omar')).toBeVisible();
  });
});

/**
 * The session can know Omar a moment before the page shows him. A click in that
 * moment is still from Sara.
 */
test('requests name the user they are for, not the one who came since', async () => {
  current = omar;
  setShownUser(omar.id);

  const answers = await Promise.allSettled([
    saveCompletion(sara.id, 2, true),
    saveCompletion(sara.id, 2, false),
    enroll(sara.id, 'php'),
    cancelEnrollment(sara.id, 'php'),
    logout(sara.id),
    fetchMyCourses(sara.id, { status: 'active', page: 1 }),
    fetchEnrollment(sara.id, 'php'),
    fetchEnrolledCourse(sara.id, 13),
    fetchLesson(sara.id, 2),
  ]);

  for (const answer of answers) {
    expect(answer).toMatchObject({ reason: { code: 'user_changed' } });
  }

  expect(refused).toHaveLength(answers.length);
  expect(done).toEqual([]);
});

describe('after the refusal', () => {
  test('a page does not wait forever when the user stays unknown', async () => {
    const { client } = await openThenOmarLogsIn(LESSON, () =>
      button('إكمال الدرس'),
    );
    server.use(http.get(ME, () => failure(404, 'not_found')));
    await userEvent.click(await button('إكمال الدرس'));

    await waitFor(() => {
      expect(client.getQueryState(['me'])?.status).toBe('error');
    });
    await settle();
    expect(
      within(screen.getByRole('main')).queryByText('جارٍ التحميل…'),
    ).toBeNull();
    expect(screen.queryByRole('button', { name: 'إكمال الدرس' })).toBeNull();
    expectNothingOfSara(client);
  });

  test('a late refusal for the old user does not disturb the new one', async () => {
    const { client } = await openThenOmarLogsIn(LESSON, () =>
      button('إكمال الدرس'),
    );
    const late = later();
    let asked = 0;
    server.use(
      http.put('/api/v1/lessons/2/completion', async () => {
        await late.promise;

        return failure(409, 'user_changed');
      }),
      http.get(ME, () => {
        asked++;

        return sessionResponse(omar);
      }),
    );
    await userEvent.click(await button('إكمال الدرس'));
    await act(() => client.refetchQueries({ queryKey: ['me'] }));
    await account('Omar');
    await button('تراجع عن الإكمال');
    late.resolve();
    await settle();

    expect(asked).toBe(1);
    expect(screen.queryByRole('alert')).toBeNull();
    expect(await screen.findByText('نص يراه Omar')).toBeVisible();
  });
});
