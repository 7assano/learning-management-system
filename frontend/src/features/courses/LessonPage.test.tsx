import { focusManager } from '@tanstack/react-query';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';

import type { User } from '@/features/auth/authApi';
import type { Course, Lesson } from '@/features/courses/coursesApi';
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
import { renderApp, sara, sessionResponse } from '@/test/renderApp';
import { server } from '@/test/server';

// The page is loaded on demand. Loading it here keeps that out of the first test.
import '@/features/courses/LessonPage';

const teacher: User = { ...sara, roles: ['instructor'] };
const URL_2 = '/courses/php/lessons/2';

const text: Lesson = {
  id: 2,
  title: 'المتغيرات',
  type: 'text',
  duration_seconds: null,
  is_preview: false,
  content: 'نص **الدرس**',
  video_url: null,
};
const video: Lesson = {
  ...text,
  id: 1,
  title: 'المقدمة',
  type: 'video',
  content: null,
  video_url: 'https://youtu.be/dQw4w9WgXcQ',
};

const missing = () => failure(404, 'not_found');
const title = (name = 'المتغيرات') =>
  screen.findByRole('heading', { level: 1, name });
const unavailable = () => title('الدرس غير متاح');

/** The lessons that were requested from the API. */
let asked: string[];
/** What the API answers for a lesson. */
let answer: (id: string) => Response | Promise<Response>;

beforeEach(() => {
  asked = [];
  answer = (id) => data(id === '1' ? video : text);
  server.use(
    http.get(PHP, () => data(php)),
    http.get(PHP_ENROLLMENT, () => data(enrolled)),
    http.get(PHP_ENROLLED, () => data(details())),
    http.get<{ id: string }>('/api/v1/lessons/:id', ({ params }) => {
      asked.push(params.id);

      return answer(params.id);
    }),
  );
});

afterEach(() => {
  focusManager.setFocused(undefined);
});

function returnToTab() {
  act(() => {
    focusManager.setFocused(false);
    focusManager.setFocused(true);
  });
}

test('shows a lesson with its course and section', async () => {
  renderApp(URL_2, { user: sara });

  expect(await title()).toBeVisible();
  expect((await screen.findByText('الدرس')).tagName).toBe('STRONG');
  expect(document.title).toBe('المتغيرات | منصة إدارة التعلم');
  expect(screen.getByRole('link', { name: 'أساسيات PHP' })).toHaveAttribute(
    'href',
    '/courses/php',
  );
  expect(screen.getByText('القسم:')).toHaveTextContent('البداية');
});

test('plays a video and links to it', async () => {
  renderApp('/courses/php/lessons/1', { user: sara });

  const player = await screen.findByTitle('فيديو الدرس: المقدمة');
  expect(player).toHaveAttribute(
    'src',
    'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
  );
  expect(player).toHaveAttribute(
    'referrerpolicy',
    'strict-origin-when-cross-origin',
  );
  expect(player.getAttribute('sandbox')).not.toMatch(/top-navigation|forms/);
  expect(screen.getByRole('link', { name: /افتح الفيديو في/ })).toHaveAttribute(
    'href',
    'https://youtu.be/dQw4w9WgXcQ',
  );
});

test('a video of another site is only a link, next to its text', async () => {
  answer = () =>
    data({ ...video, video_url: 'https://example.com/a.mp4', content: 'شرح' });
  renderApp('/courses/php/lessons/1', { user: sara });

  expect(
    await screen.findByRole('link', { name: /example\.com/ }),
  ).toHaveAttribute('href', 'https://example.com/a.mp4');
  expect(screen.getByText('شرح')).toBeVisible();
  expect(document.querySelector('iframe, video')).toBeNull();
});

test.each([
  [{ ...text, content: null }, 'لا يوجد محتوى لهذا الدرس بعد.'],
  [{ ...text, content: ' \n ' }, 'لا يوجد محتوى لهذا الدرس بعد.'],
  [{ ...video, video_url: null }, 'رابط الفيديو غير صالح.'],
  [{ ...video, video_url: 'javascript:alert(1)' }, 'رابط الفيديو غير صالح.'],
])('says that a lesson has nothing to show (%#)', async (lesson, message) => {
  answer = () => data(lesson);
  renderApp(`/courses/php/lessons/${String(lesson.id)}`, { user: sara });

  expect(await screen.findByText(message)).toBeVisible();
  expect(document.querySelector('iframe')).toBeNull();
});

// ---------------------------------------------------------------------------
// The lesson must belong to the course in the address.

test('a lesson of another course is never requested or shown', async () => {
  answer = () => data({ ...text, id: 99, content: 'سر دورة أخرى' });
  const seen = vi.fn();
  const observer = new MutationObserver(() => {
    if (document.body.textContent.includes('سر دورة أخرى')) seen();
  });
  observer.observe(document.body, { childList: true, subtree: true });
  renderApp('/courses/php/lessons/99', { user: sara });

  expect(await unavailable()).toBeVisible();
  expect(
    screen.getByRole('link', { name: 'الانتقال إلى صفحة الدورة' }),
  ).toHaveAttribute('href', '/courses/php');
  observer.disconnect();
  expect(asked).toEqual([]);
  expect(seen).not.toHaveBeenCalled();
});

test('waits for the outline before it asks for the lesson', async () => {
  const outline = later();
  server.use(
    http.get(PHP, async () => {
      await outline.promise;

      return data(php);
    }),
  );
  renderApp(URL_2, { user: sara });

  expect(await screen.findByText('جارٍ التحميل…')).toBeVisible();
  await act(() => new Promise((done) => setTimeout(done, 50)));
  expect(asked).toEqual([]);
  outline.resolve();

  expect(await screen.findByText('الدرس')).toBeVisible();
});

test('a lesson already read in its own course is not shown in another', async () => {
  const design: Course = { ...php, id: 8, slug: 'design', sections: [] };
  server.use(
    http.get('/api/v1/courses/design', () => data(design)),
    http.get('/api/v1/courses/design/enrollment', () => data(null)),
  );
  const { router } = renderApp(URL_2, { user: sara });
  await screen.findByText('الدرس');

  await act(() => router.navigate('/courses/design/lessons/2'));

  expect(screen.queryByText('الدرس')).toBeNull();
  expect(await unavailable()).toBeVisible();
  expect(asked).toEqual(['2']);
});

test.each(['0', '02', '2.0', '2e0', '0x2', '-2', 'abc', '%202'])(
  'the lesson "%s" does not exist',
  async (id) => {
    renderApp(`/courses/php/lessons/${id}`, { user: sara });

    expect(await unavailable()).toBeVisible();
    expect(asked).toEqual([]);
  },
);

test('shows an error, not the lesson, when the outline cannot load', async () => {
  let isDown = true;
  server.use(http.get(PHP, () => (isDown ? new HttpResponse('?') : data(php))));
  renderApp(URL_2, { user: sara });

  const retry = await screen.findByRole('button', { name: 'إعادة المحاولة' });
  expect(asked).toEqual([]);
  isDown = false;
  await userEvent.click(retry);

  expect(await screen.findByText('الدرس')).toBeVisible();
});

test('a lesson that is new since the outline was read is found', async () => {
  let sections: Course['sections'] = [];
  server.use(http.get(PHP, () => data({ ...php, sections })));
  const { router } = renderApp('/courses/php', { user: sara });
  await screen.findByText('لم يُضف محتوى بعد.');
  sections = php.sections;

  await act(() => router.navigate(URL_2));

  expect(await screen.findByText('الدرس')).toBeVisible();
});

// ---------------------------------------------------------------------------
// Who can read it.

test('a guest reads a preview lesson', async () => {
  renderApp('/courses/php/lessons/1');

  expect(await screen.findByTitle('فيديو الدرس: المقدمة')).toBeVisible();
});

test('a guest logs in and comes back to the lesson', async () => {
  let user: User | null = null;
  answer = () => (user ? data(text) : failure(401, 'unauthenticated'));
  document.cookie = 'XSRF-TOKEN=abc; path=/';
  server.use(
    http.get('/sanctum/csrf-cookie', () => new HttpResponse(null)),
    http.post('/api/v1/auth/login', () => {
      user = sara;

      return sessionResponse(sara);
    }),
  );
  const { router } = renderApp(URL_2, {
    answer: () => sessionResponse(user),
  });

  expect(
    await screen.findByText('سجّل الدخول لمشاهدة هذا الدرس.'),
  ).toBeVisible();
  await userEvent.click(
    within(screen.getByRole('main')).getByRole('link', {
      name: 'تسجيل الدخول',
    }),
  );
  await userEvent.type(
    await screen.findByLabelText('البريد الإلكتروني'),
    sara.email,
  );
  await userEvent.type(screen.getByLabelText('كلمة المرور'), 'password');
  await userEvent.click(screen.getByRole('button', { name: 'تسجيل الدخول' }));

  expect(await screen.findByText('الدرس')).toBeVisible();
  expect(router.state.location.pathname).toBe(URL_2);
});

test('sends a student without an enrollment to the course', async () => {
  answer = () => failure(403, 'enrollment_required');
  server.use(http.get(PHP_ENROLLMENT, () => data(null)));
  renderApp(URL_2, { user: sara });

  expect(
    await screen.findByText('سجّل في الدورة لمشاهدة هذا الدرس.'),
  ).toBeVisible();
  expect(
    screen.getByRole('link', { name: 'الانتقال إلى صفحة الدورة' }),
  ).toBeVisible();
  // The rest of the course can still be found.
  expect(screen.getByRole('link', { name: /الدرس السابق/ })).toBeVisible();
});

test('forgets a refusal as soon as the student enrolls', async () => {
  let enrollment: unknown = null;
  const read = later();
  answer = async () => {
    if (!enrollment) return failure(403, 'enrollment_required');
    await read.promise;

    return data(text);
  };
  document.cookie = 'XSRF-TOKEN=abc; path=/';
  server.use(
    http.get(PHP_ENROLLMENT, () => data(enrollment)),
    http.post(PHP_ENROLLMENT, () => {
      enrollment = enrolled;

      return data(enrolled, 201);
    }),
  );
  renderApp(URL_2, { user: sara });
  await userEvent.click(
    await screen.findByRole('link', { name: 'الانتقال إلى صفحة الدورة' }),
  );
  await userEvent.click(
    await screen.findByRole('button', { name: 'سجّل في الدورة' }),
  );
  await screen.findByText('أنت مسجّل في هذه الدورة.');
  await userEvent.click(screen.getByRole('link', { name: 'المتغيرات' }));

  expect(await title()).toBeVisible();
  expect(screen.queryByText('سجّل في الدورة لمشاهدة هذا الدرس.')).toBeNull();
  read.resolve();
  expect(await screen.findByText('الدرس')).toBeVisible();
});

test('hides the lesson when the student may not read it any more', async () => {
  renderApp(URL_2, { user: sara });
  await screen.findByText('الدرس');
  answer = () => failure(403, 'enrollment_required');

  returnToTab();

  expect(
    await screen.findByText('سجّل في الدورة لمشاهدة هذا الدرس.'),
  ).toBeVisible();
  expect(screen.queryByText('الدرس')).toBeNull();
});

test('hides the lesson when the session is over', async () => {
  let user: User | null = sara;
  answer = () => (user ? data(text) : failure(401, 'unauthenticated'));
  renderApp(URL_2, { answer: () => sessionResponse(user) });
  await screen.findByText('الدرس');
  user = null;

  returnToTab();

  // The page can load again in between.
  await waitFor(() => {
    expect(screen.getByText('سجّل الدخول لمشاهدة هذا الدرس.')).toBeVisible();
  });
  expect(screen.queryByText('الدرس')).toBeNull();
});

test('a refused lesson shows everywhere that the session is over', async () => {
  let user: User | null = sara;
  answer = (id) => (id === '1' ? data(video) : failure(401, 'unauthenticated'));
  const { router } = renderApp('/courses/php/lessons/1', {
    answer: () => sessionResponse(user),
  });
  await screen.findByRole('button', { name: 'تسجيل الخروج' });
  await screen.findByTitle('فيديو الدرس: المقدمة');
  user = null;

  await act(() => router.navigate(URL_2));

  // The page can load again in between.
  await waitFor(() => {
    expect(screen.getByText('سجّل الدخول لمشاهدة هذا الدرس.')).toBeVisible();
  });
  await waitFor(() => {
    expect(screen.queryByRole('button', { name: 'تسجيل الخروج' })).toBeNull();
  });
});

test('a lesson that was just deleted is unavailable', async () => {
  answer = missing;
  renderApp(URL_2, { user: sara });

  expect(await unavailable()).toBeVisible();
});

test('keeps the lesson on the page when the connection is lost', async () => {
  renderApp(URL_2, { user: sara });
  await screen.findByText('الدرس');
  answer = () => new HttpResponse('?');
  server.use(http.get(PHP, () => new HttpResponse('?')));

  returnToTab();
  await waitFor(() => {
    expect(asked.length).toBeGreaterThan(1);
  });
  await act(() => new Promise((done) => setTimeout(done, 50)));

  expect(screen.getByText('الدرس')).toBeVisible();
  expect(screen.queryByRole('alert')).toBeNull();
});

test('tries a lesson again that could not load', async () => {
  answer = () => new HttpResponse('?');
  renderApp(URL_2, { user: sara });
  const retry = await screen.findByRole('button', { name: 'إعادة المحاولة' });
  answer = () => data(text);

  await userEvent.click(retry);

  expect(await screen.findByText('الدرس')).toBeVisible();
});

// ---------------------------------------------------------------------------
// Archived courses.

test('the student of an archived course still reads it', async () => {
  server.use(
    http.get(PHP, missing),
    http.get(PHP_ENROLLMENT, () => data(archived(enrolled))),
    http.get(PHP_ENROLLED, () => data(details())),
  );
  renderApp(URL_2, { user: sara });

  expect(await screen.findByText('الدرس')).toBeVisible();
  expect(screen.getByRole('link', { name: 'أساسيات PHP' })).toBeVisible();
});

test('an archived course has no lesson of another course either', async () => {
  server.use(
    http.get(PHP, missing),
    http.get(PHP_ENROLLMENT, () => data(archived(enrolled))),
    http.get(PHP_ENROLLED, () => data(details())),
  );
  renderApp('/courses/php/lessons/99', { user: sara });

  expect(await unavailable()).toBeVisible();
  expect(asked).toEqual([]);
});

test.each([
  ['a guest', null, missing],
  ['its instructor', teacher, missing],
  ['a student without an enrollment', sara, missing],
  ['a student who left it', sara, () => data(archived(cancelled))],
])(
  'lessons of an archived course are unavailable for %s',
  async (_, user, enrollment) => {
    server.use(http.get(PHP, missing), http.get(PHP_ENROLLMENT, enrollment));
    renderApp(URL_2, { user });

    expect(await unavailable()).toBeVisible();
    expect(asked).toEqual([]);
  },
);

test.each([PHP_ENROLLMENT, PHP_ENROLLED])(
  'an archived course can be tried again when %s fails',
  async (path) => {
    server.use(
      http.get(PHP, missing),
      http.get(PHP_ENROLLMENT, () => data(archived(enrolled))),
      http.get(PHP_ENROLLED, () => data(details())),
    );
    let isDown = true;
    server.use(
      http.get(path, () => (isDown ? new HttpResponse('?') : undefined)),
    );
    renderApp(URL_2, { user: sara });

    const retry = await screen.findByRole('button', { name: 'إعادة المحاولة' });
    expect(screen.queryByText('الدرس غير متاح')).toBeNull();
    isDown = false;
    await userEvent.click(retry);

    expect(await screen.findByText('الدرس')).toBeVisible();
  },
);

// ---------------------------------------------------------------------------
// Moving through the course.

test('leads to the lessons before and after, over empty sections', async () => {
  const last = { ...text, id: 5, title: 'الأخير' };
  server.use(
    http.get(PHP, () =>
      data({
        ...php,
        sections: [
          ...php.sections,
          { id: 3, title: 'النهاية', lessons: [last] },
        ],
      }),
    ),
  );
  answer = (id) =>
    data({ '1': video, '2': text, '5': { ...last, content: 'وداعًا' } }[id]);
  renderApp(URL_2, { user: sara });
  const links = within(
    await screen.findByRole('navigation', { name: 'التنقل بين الدروس' }),
  );
  expect(links.getByRole('link', { name: /السابق/ })).toHaveAttribute(
    'href',
    '/courses/php/lessons/1',
  );

  await userEvent.click(links.getByRole('link', { name: /التالي.*الأخير/ }));

  expect(await title('الأخير')).toBeVisible();
  expect(await screen.findByText('وداعًا')).toBeVisible();
  expect(screen.queryByText('الدرس')).toBeNull();
  expect(screen.queryByRole('link', { name: /التالي/ })).toBeNull();
});

test('the outline marks the lesson on the page', async () => {
  renderApp(URL_2, { user: sara });
  await title();

  const outline = within(screen.getByRole('region', { name: 'محتوى الدورة' }));
  expect(outline.getByRole('link', { name: 'المتغيرات' })).toHaveAttribute(
    'aria-current',
    'page',
  );
  expect(outline.getByRole('link', { name: 'المقدمة' })).not.toHaveAttribute(
    'aria-current',
  );
});
