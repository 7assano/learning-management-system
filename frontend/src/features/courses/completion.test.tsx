import { focusManager } from '@tanstack/react-query';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';

import type { User } from '@/features/auth/authApi';
import type { Course, Enrollment } from '@/features/courses/coursesApi';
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
  progressOf,
} from '@/test/courses';
import { later } from '@/test/later';
import { ME, renderApp, sara, sessionResponse } from '@/test/renderApp';
import { server } from '@/test/server';

// The page is loaded on demand. Loading it here keeps that out of the first test.
import '@/features/courses/LessonPage';

const omar: User = { ...sara, id: 2, name: 'Omar', email: 'omar@example.com' };

const LESSON = '/courses/php/lessons/2';
const COMPLETION = '/api/v1/lessons/2/completion';
const DATE = '2026-05-01T08:00:00.000000Z';
const COMPLETE = 'إكمال الدرس';
const UNDO = 'تراجع عن الإكمال';
const COURSE_DONE = 'تهانينا! أكملت كل دروس الدورة.';

/** What the server knows. */
let completed: number[];
let enrollment: Enrollment;
let course: Course;
let writes: string[];

const missing = () => failure(404, 'not_found');
const button = (name: string) => screen.findByRole('button', { name });
const noButton = () =>
  screen.queryByRole('button', { name: /إكمال الدرس|تراجع عن الإكمال/ });
const box = () => screen.findByRole('region', { name: 'حالة الدرس' });
const outline = () => screen.getByRole('region', { name: 'محتوى الدورة' });
const marks = () => within(outline()).queryAllByText('مكتمل');
const settle = () => act(() => new Promise((done) => setTimeout(done, 50)));

const lessonIds = () =>
  course.sections.flatMap(({ lessons }) => lessons.map(({ id }) => id));

function current(): Enrollment {
  return {
    ...enrollment,
    progress: progressOf(completed.length, lessonIds().length),
  };
}

/** Changes what the server knows and answers like it. */
function save(id: number, isCompleted: boolean): Response {
  completed = completed.filter((lesson) => lesson !== id);

  if (isCompleted) completed.push(id);

  if (completed.length === lessonIds().length) {
    enrollment = {
      ...enrollment,
      completed_at: enrollment.completed_at ?? DATE,
    };
  }

  return data({
    lesson: { id, completed_at: isCompleted ? DATE : null },
    enrollment: {
      id: enrollment.id,
      completed_at: enrollment.completed_at,
      progress: current().progress,
    },
  });
}

function returnToTab() {
  act(() => {
    focusManager.setFocused(false);
    focusManager.setFocused(true);
  });
}

beforeEach(() => {
  document.cookie = 'XSRF-TOKEN=abc; path=/';
  completed = [1];
  enrollment = enrolled;
  course = php;
  writes = [];
  server.use(
    http.get(PHP, () => data(course)),
    http.get(PHP_ENROLLMENT, () => data(current())),
    http.get(PHP_ENROLLED, () => data(details(completed, enrollment, course))),
    http.get<{ id: string }>('/api/v1/lessons/:id', ({ params }) =>
      data({
        id: Number(params.id),
        title: `الدرس ${params.id}`,
        type: 'text',
        duration_seconds: null,
        is_preview: params.id === '1',
        content: `نص ${params.id}`,
        video_url: null,
      }),
    ),
    http.put<{ id: string }>('/api/v1/lessons/:id/completion', ({ params }) => {
      writes.push('PUT');

      return save(Number(params.id), true);
    }),
    http.delete<{ id: string }>(
      '/api/v1/lessons/:id/completion',
      ({ params }) => {
        writes.push('DELETE');

        return save(Number(params.id), false);
      },
    ),
  );
});

afterEach(() => {
  focusManager.setFocused(undefined);
});

describe('completing a lesson', () => {
  test('shows it only after the server has answered', async () => {
    const answer = later();
    server.use(
      http.put(COMPLETION, async () => {
        await answer.promise;

        return save(2, true);
      }),
    );
    renderApp(LESSON, { user: sara });
    await userEvent.click(await button(COMPLETE));

    expect(within(await box()).getByRole('status')).toHaveTextContent(
      'جارٍ الإرسال…',
    );
    await settle();
    expect(marks()).toHaveLength(1);
    expect(screen.queryByRole('button', { name: UNDO })).toBeNull();
    answer.resolve();

    expect(await button(UNDO)).toHaveFocus();
    expect(marks()).toHaveLength(2);
  });

  test('stays on the lesson, and undoing it needs no question', async () => {
    const { router } = renderApp(LESSON, { user: sara });
    await userEvent.click(await button(COMPLETE));
    await userEvent.click(await button(UNDO));

    expect(await button(COMPLETE)).toHaveFocus();
    expect(screen.getByText('لم تكمل هذا الدرس بعد.')).toHaveRole('status');
    expect(marks()).toHaveLength(1);
    expect(writes).toEqual(['PUT', 'DELETE']);
    expect(router.state.location.pathname).toBe(LESSON);
  });

  test('makes the link to the next lesson stand out', async () => {
    completed = [];
    renderApp('/courses/php/lessons/1', { user: sara });
    const next = () => screen.getByRole('link', { name: /الدرس التالي/ });
    await button(COMPLETE);
    expect(next()).not.toHaveClass('bg-blue-700');

    await userEvent.click(await button(COMPLETE));

    await button(UNDO);
    expect(next()).toHaveClass('bg-blue-700');
  });

  test('two clicks send one request', async () => {
    renderApp(LESSON, { user: sara });
    await userEvent.dblClick(await button(COMPLETE));
    await button(UNDO);
    await settle();

    expect(writes).toEqual(['PUT']);
  });

  test('the last lesson completes the course', async () => {
    renderApp(LESSON, { user: sara });
    await userEvent.click(await button(COMPLETE));

    expect(await screen.findByText(COURSE_DONE)).toHaveRole('status');
  });

  test('an older read that arrives late does not undo it', async () => {
    const { client } = renderApp(LESSON, { user: sara });
    await button(COMPLETE);
    const old = later();
    const before = details([1]);
    let reads = 0;
    server.use(
      http.get(PHP_ENROLLED, async () => {
        if (++reads === 1) {
          await old.promise;

          return data(before);
        }

        return data(details(completed, enrollment));
      }),
    );
    void client.invalidateQueries({ queryKey: ['enrolled-courses'] });
    await waitFor(() => {
      expect(reads).toBe(1);
    });

    await userEvent.click(await button(COMPLETE));
    await button(UNDO);
    old.resolve();
    await settle();

    expect(await button(UNDO)).toBeVisible();
    expect(marks()).toHaveLength(2);
  });

  test('works in an archived course', async () => {
    enrollment = archived(enrolled);
    server.use(http.get(PHP, missing));
    renderApp(LESSON, { user: sara });
    await userEvent.click(await button(COMPLETE));

    expect(await button(UNDO)).toBeVisible();
    expect(screen.getByText('نص 2')).toBeVisible();
  });

  test.each<[string, User | null, Enrollment]>([
    ['a guest', null, enrolled],
    ['an instructor', { ...sara, roles: ['instructor'] }, enrolled],
    ['a student who left the course', sara, cancelled],
  ])('is not offered to %s, also for a preview', async (_, user, state) => {
    enrollment = state;
    renderApp('/courses/php/lessons/1', { user });

    expect(await screen.findByText('نص 1')).toBeVisible();
    await settle();
    expect(screen.queryByRole('region', { name: 'حالة الدرس' })).toBeNull();
    expect(marks()).toHaveLength(0);
  });
});

describe('when something goes wrong', () => {
  test.each([
    ['was made', true],
    ['was not made', false],
  ])(
    'asks the server when the answer was lost and it %s',
    async (_, isMade) => {
      server.use(
        http.put(COMPLETION, () => {
          if (isMade) save(2, true);

          return HttpResponse.error();
        }),
      );
      renderApp(LESSON, { user: sara });
      await userEvent.click(await button(COMPLETE));

      if (isMade) {
        expect(await button(UNDO)).toBeVisible();
        expect(screen.queryByRole('alert')).toBeNull();
      } else {
        expect(await screen.findByRole('alert')).toHaveTextContent('لم تُحفظ');
        expect(await button(COMPLETE)).toBeVisible();
      }
    },
  );

  test('shows no mark while nobody knows, and the lesson stays', async () => {
    completed = [1, 2];
    renderApp(LESSON, { user: sara });
    await button(UNDO);
    let isDown = true;
    server.use(
      http.delete(COMPLETION, () => {
        save(2, false);

        return HttpResponse.error();
      }),
      http.get(PHP_ENROLLED, () =>
        isDown
          ? new HttpResponse('?')
          : data(details(completed, enrollment, course)),
      ),
    );

    await userEvent.click(await button(UNDO));

    const check = await button('تحقق من الحالة');
    expect(screen.getByRole('alert')).toHaveTextContent('وربما نُفّذت');
    expect(marks()).toHaveLength(1);
    expect(noButton()).toBeNull();
    expect(screen.getByText('نص 2')).toBeVisible();
    isDown = false;
    await userEvent.click(check);

    expect(await button(COMPLETE)).toBeVisible();
    expect(await box()).toHaveFocus();
    expect(screen.queryByRole('alert')).toBeNull();
  });

  test('says why a change was refused', async () => {
    server.use(http.put(COMPLETION, () => failure(429, 'too_many_requests')));
    renderApp(LESSON, { user: sara });
    await userEvent.click(await button(COMPLETE));

    expect(await screen.findByRole('alert')).toHaveTextContent('محاولات كثيرة');
    expect(await button(COMPLETE)).toHaveFocus();
    expect(marks()).toHaveLength(1);
  });

  test('the lesson can be read when the marks cannot load', async () => {
    let isDown = true;
    server.use(
      http.get(PHP_ENROLLED, () =>
        isDown ? new HttpResponse('?') : data(details()),
      ),
    );
    renderApp(LESSON, { user: sara });

    const check = await button('تحقق من الحالة');
    expect(screen.getByText('نص 2')).toBeVisible();
    expect(marks()).toHaveLength(0);
    expect(noButton()).toBeNull();
    isDown = false;
    await userEvent.click(check);

    expect(await button(COMPLETE)).toBeVisible();
    expect(marks()).toHaveLength(1);
  });

  test('a lesson that was deleted meanwhile becomes unavailable', async () => {
    completed = [1, 2];
    renderApp(LESSON, { user: sara });
    await button(UNDO);
    completed = [1];
    course = {
      ...php,
      sections: php.sections.map((section) => ({
        ...section,
        lessons: section.lessons.filter(({ id }) => id !== 2),
      })),
    };
    server.use(
      http.get('/api/v1/lessons/2', missing),
      http.delete(COMPLETION, missing),
    );

    await userEvent.click(await button(UNDO));

    expect(
      await screen.findByRole('heading', { name: 'الدرس غير متاح' }),
    ).toBeVisible();
    expect(noButton()).toBeNull();
    expect(screen.queryByText('مكتمل')).toBeNull();
    expect(screen.getByRole('main')).toHaveFocus();

    await userEvent.click(
      screen.getByRole('link', { name: 'الانتقال إلى صفحة الدورة' }),
    );
    expect(await screen.findByText(COURSE_DONE)).toBeVisible();
    expect(marks()).toHaveLength(1);
  });
});

describe('when another tab changes something', () => {
  /** The enrollment was cancelled there. */
  function cancelElsewhere() {
    enrollment = cancelled;
    server.use(
      http.get(PHP_ENROLLED, missing),
      http.put(COMPLETION, () => failure(403, 'enrollment_required')),
      http.get('/api/v1/lessons/2', () => failure(403, 'enrollment_required')),
    );
  }

  test.each(['return', 'click'])(
    'a cancelled enrollment removes the button and the marks (%s)',
    async (how) => {
      renderApp(LESSON, { user: sara });
      await button(COMPLETE);
      expect(marks()).toHaveLength(1);
      cancelElsewhere();

      if (how === 'return') returnToTab();
      else await userEvent.click(await button(COMPLETE));

      expect(
        await screen.findByText('سجّل في الدورة لمشاهدة هذا الدرس.'),
      ).toBeVisible();
      await waitFor(() => {
        expect(marks()).toHaveLength(0);
      });
      expect(noButton()).toBeNull();
      expect(screen.queryByText('نص 2')).toBeNull();
    },
  );

  test('asks for the enrollment again when only its details are gone', async () => {
    const { client } = renderApp('/courses/php', { user: sara });
    await screen.findByRole('link', { name: /تابع التعلم/ });
    cancelElsewhere();

    void client.invalidateQueries({ queryKey: ['enrolled-courses'] });

    expect(await screen.findByText(/ألغيت تسجيلك/)).toBeVisible();
    expect(screen.queryByRole('link', { name: /تابع التعلم/ })).toBeNull();
    expect(marks()).toHaveLength(0);
  });

  test('details that stay missing do not repeat requests forever', async () => {
    const asked = vi.fn(missing);
    server.use(http.get(PHP_ENROLLED, asked));
    renderApp('/courses/php', { user: sara });

    await waitFor(() => {
      expect(asked).toHaveBeenCalled();
    });
    await act(() => new Promise((done) => setTimeout(done, 150)));
    expect(asked.mock.calls.length).toBeLessThanOrEqual(3);
  });

  test('a completion there shows up here', async () => {
    renderApp(LESSON, { user: sara });
    await button(COMPLETE);
    completed = [1, 2];

    returnToTab();

    expect(await button(UNDO)).toBeVisible();
  });
});

describe('when the user is not the same any more', () => {
  /** Another tab logged in as Omar, who has completed nothing. */
  function omarLogsIn() {
    enrollment = { ...enrolled, id: 4 };
    completed = [];
    server.use(
      http.get(ME, () => sessionResponse(omar)),
      http.get('/api/v1/me/enrollments/4', () =>
        data(details(completed, enrollment)),
      ),
      http.get(PHP_ENROLLED, missing),
    );
  }

  test.each(['success', 'lost', 'refused'])(
    'a late answer for the old user is ignored (%s)',
    async (kind) => {
      const answer = later();
      server.use(
        http.put(COMPLETION, async () => {
          await answer.promise;

          if (kind === 'lost') return HttpResponse.error();
          if (kind === 'refused') return failure(403, 'enrollment_required');

          return data({
            lesson: { id: 2, completed_at: DATE },
            enrollment: {
              id: 3,
              completed_at: DATE,
              progress: progressOf(2, 2),
            },
          });
        }),
      );
      const { client } = renderApp(LESSON, { user: sara });
      await userEvent.click(await button(COMPLETE));
      omarLogsIn();
      returnToTab();
      await screen.findByRole('link', { name: 'Omar' });

      // Omar does not wait for Sara's request.
      const own = await button(COMPLETE);
      expect(own).not.toHaveAttribute('aria-disabled', 'true');
      expect(marks()).toHaveLength(0);
      answer.resolve();
      await settle();

      expect(await button(COMPLETE)).toBeVisible();
      expect(marks()).toHaveLength(0);
      expect(screen.queryByRole('alert')).toBeNull();
      // Null when Sara's details were asked for as Omar.
      expect(
        client.getQueryData(['enrolled-courses', sara.id, 3]) ?? null,
      ).toBeNull();
    },
  );

  test('an answer about the enrollment of someone else is not stored', async () => {
    renderApp(LESSON, { user: sara });
    await button(COMPLETE);

    // This tab does not know Omar yet, but the server does.
    omarLogsIn();
    await userEvent.click(await button(COMPLETE));

    expect(await screen.findByRole('link', { name: 'Omar' })).toBeVisible();
    expect(await button(UNDO)).toBeVisible();
    expect(marks()).toHaveLength(1);
  });

  test('the end of the session leaves no marks', async () => {
    renderApp(LESSON, { user: sara });
    await button(COMPLETE);
    server.use(
      http.get(ME, () => sessionResponse(null)),
      http.put(COMPLETION, () => failure(401, 'unauthenticated')),
      http.get('/api/v1/lessons/2', () => failure(401, 'unauthenticated')),
    );

    await userEvent.click(await button(COMPLETE));

    // The page can load again in between.
    await waitFor(() => {
      expect(screen.getByText('سجّل الدخول لمشاهدة هذا الدرس.')).toBeVisible();
    });
    expect(noButton()).toBeNull();
    expect(marks()).toHaveLength(0);
  });
});

describe('the course page', () => {
  test.each([
    ['ابدأ التعلم', [], '/courses/php/lessons/1'],
    ['تابع التعلم', [1], '/courses/php/lessons/2'],
    ['تابع التعلم', [2], '/courses/php/lessons/1'],
  ])('"%s" leads to the first lesson left (%j)', async (name, ids, href) => {
    completed = ids;
    renderApp('/courses/php', { user: sara });

    expect(
      await screen.findByRole('link', { name: new RegExp(name) }),
    ).toHaveAttribute('href', href);
    expect(marks()).toHaveLength(ids.length);
    expect(screen.queryByText(COURSE_DONE)).toBeNull();
  });

  test('a completed course has nothing left', async () => {
    completed = [1, 2];
    enrollment = { ...enrolled, completed_at: DATE };
    renderApp('/courses/php', { user: sara });

    expect(await screen.findByText(COURSE_DONE)).toBeVisible();
    expect(screen.getByText('أُكملت الدورة في 1 مايو 2026.')).toBeVisible();
    expect(screen.queryByRole('link', { name: /التعلم:/ })).toBeNull();
  });

  test('a lesson added later opens a completed course again', async () => {
    enrollment = { ...enrolled, completed_at: DATE };
    renderApp('/courses/php', { user: sara });

    expect(
      await screen.findByText('سبق أن أكملت الدورة في 1 مايو 2026.'),
    ).toBeVisible();
    expect(screen.getByRole('link', { name: /تابع التعلم/ })).toBeVisible();
    expect(screen.getByText(/1 من 2 \(50%\)/)).toBeVisible();
    expect(screen.queryByText(COURSE_DONE)).toBeNull();
  });

  test.each([
    ['no sections', []],
    ['empty sections', [{ id: 2, title: 'قسم فارغ', lessons: [] }]],
  ])(
    'with %s there is nothing to start or to celebrate',
    async (_, sections) => {
      completed = [];
      course = { ...php, sections };
      const { client } = renderApp('/courses/php', { user: sara });
      await screen.findByText('أنت مسجّل في هذه الدورة.');
      await waitFor(() => {
        expect(client.isFetching()).toBe(0);
      });

      expect(screen.queryByRole('link', { name: /التعلم:/ })).toBeNull();
      expect(screen.queryByText(COURSE_DONE)).toBeNull();
    },
  );

  test('says when the marks cannot load, and the course stays', async () => {
    let isDown = true;
    server.use(
      http.get(PHP_ENROLLED, () =>
        isDown ? new HttpResponse('?') : data(details()),
      ),
    );
    renderApp('/courses/php', { user: sara });

    const retry = await button('إعادة المحاولة');
    expect(screen.getByRole('link', { name: 'المتغيرات' })).toBeVisible();
    expect(screen.queryByRole('link', { name: /التعلم:/ })).toBeNull();
    isDown = false;
    await userEvent.click(retry);

    expect(await screen.findByRole('link', { name: /تابع/ })).toBeVisible();
  });

  test('shows the new progress after a lesson was completed', async () => {
    const { router } = renderApp('/courses/php', { user: sara });
    await userEvent.click(await screen.findByRole('link', { name: /تابع/ }));
    await userEvent.click(await button(COMPLETE));
    await button(UNDO);
    const old = vi.fn();
    const observer = new MutationObserver(() => {
      if (document.body.textContent.includes('1 من 2')) old();
    });
    observer.observe(document.body, { childList: true, subtree: true });

    await act(() => router.navigate('/courses/php'));

    expect(await screen.findByText(/2 من 2 \(100%\)/)).toBeVisible();
    expect(await screen.findByText(COURSE_DONE)).toBeVisible();
    observer.disconnect();
    expect(old).not.toHaveBeenCalled();
  });
});
