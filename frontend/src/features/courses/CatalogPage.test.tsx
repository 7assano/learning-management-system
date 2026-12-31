import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { beforeEach, expect, test } from 'vitest';

import {
  CATEGORIES,
  COURSES,
  data,
  design,
  failure,
  pageOf,
  phpSummary,
  programming,
} from '@/test/courses';
import { later } from '@/test/later';
import { renderApp } from '@/test/renderApp';
import { server } from '@/test/server';

/** The query strings that the catalog asked for. */
let asked: string[];

function answerWith(
  answer: (params: URLSearchParams) => Response | Promise<Response>,
) {
  server.use(
    http.get(COURSES, ({ request }) => {
      const { searchParams } = new URL(request.url);
      asked.push(searchParams.toString());

      return answer(searchParams);
    }),
  );
}

const searchField = () => screen.getByRole('searchbox');
const categoryField = () => screen.getByRole('combobox', { name: 'التصنيف' });
const resultsHeading = () =>
  screen.getByRole('heading', { name: 'الأحدث نشرًا' });
const courseLink = (name = 'أساسيات PHP') =>
  screen.findByRole('link', { name });

beforeEach(() => {
  asked = [];
  server.use(http.get(CATEGORIES, () => data([programming, design])));
  answerWith(() => pageOf([phpSummary]));
});

test('is one click away from every page and shows what a course is about', async () => {
  const { router } = renderApp('/');
  await userEvent.click(screen.getByRole('link', { name: 'الدورات' }));

  const card = within(await screen.findByRole('listitem'));
  expect(card.getByRole('link', { name: 'أساسيات PHP' })).toHaveAttribute(
    'href',
    '/courses/php',
  );
  expect(card.getByText('البرمجة')).toBeVisible();
  expect(card.getByText('Omar')).toBeVisible();
  expect(card.getByText('5 مارس 2026')).toBeVisible();
  expect(screen.getByText('دورة واحدة')).toHaveRole('status');
  expect(router.state.location.pathname).toBe('/courses');
  expect(asked).toEqual(['page=1']);
  await waitFor(() => {
    expect(document.title).toBe('الدورات | منصة إدارة التعلم');
  });
});

test('searches when the form is sent, and Back brings the old text again', async () => {
  const { router } = renderApp('/courses?page=3');
  await courseLink();

  await userEvent.type(searchField(), '  بايثون & C++ ');
  expect(asked).toEqual(['page=3']);
  await userEvent.keyboard('{Enter}');

  await waitFor(() => {
    expect(asked).toHaveLength(2);
  });
  const sent = new URLSearchParams(asked[1]);
  expect(Object.fromEntries(sent)).toEqual({
    search: 'بايثون & C++',
    page: '1',
  });
  expect(searchField()).toHaveFocus();
  expect(searchField()).toHaveValue('بايثون & C++');

  await act(() => router.navigate(-1));
  expect(router.state.location.search).toBe('?page=3');
  expect(searchField()).toHaveValue('');
});

test('a category applies at once, together with the text in the search field', async () => {
  const { router } = renderApp('/courses?page=2');
  await courseLink();

  await userEvent.type(searchField(), 'php');
  await userEvent.selectOptions(categoryField(), 'التصميم');

  expect(router.state.location.search).toBe('?search=php&category=design');
  expect(categoryField()).toHaveValue('design');
  await waitFor(() => {
    expect(asked.at(-1)).toBe('search=php&category=design&page=1');
  });
});

test('takes the filters from the address', async () => {
  renderApp('/courses?search=php&category=design&page=2');
  await courseLink();

  expect(asked).toEqual(['search=php&category=design&page=2']);
  expect(searchField()).toHaveValue('php');
  expect(categoryField()).toHaveDisplayValue('التصميم');
});

test('goes through the pages, keeps the filters and moves the focus', async () => {
  answerWith((params) => {
    const current = Number(params.get('page'));

    return pageOf([{ ...phpSummary, title: `Course ${String(current)}` }], {
      current,
      last: 2,
      total: 21,
    });
  });
  const { router } = renderApp('/courses?search=c');
  await courseLink('Course 1');
  expect(screen.getByText('الصفحة 1 من 2')).toBeVisible();
  expect(screen.getByText('21 دورة')).toBeVisible();
  expect(screen.queryByRole('link', { name: 'السابق' })).toBeNull();

  await userEvent.click(screen.getByRole('link', { name: 'التالي' }));

  await courseLink('Course 2');
  expect(router.state.location.search).toBe('?search=c&page=2');
  expect(resultsHeading()).toHaveFocus();
  expect(screen.queryByRole('link', { name: 'التالي' })).toBeNull();

  // Back must not pull the page away from where the user was.
  searchField().focus();
  await act(() => router.navigate(-1));
  await courseLink('Course 1');
  expect(searchField()).toHaveFocus();
});

test('opening a page in another tab leaves the focus alone', async () => {
  answerWith(() => pageOf([phpSummary], { last: 2, total: 21 }));
  renderApp('/courses');
  await courseLink();

  const user = userEvent.setup();
  await user.keyboard('{Control>}');
  await user.click(screen.getByRole('link', { name: 'التالي' }));

  expect(resultsHeading()).not.toHaveFocus();
});

test('keeps the old results, marked as busy, until the new ones arrive', async () => {
  const answer = later();
  answerWith(async (params) => {
    if (params.has('search')) {
      await answer.promise;

      return pageOf([{ ...phpSummary, id: 8, title: 'New' }]);
    }

    return pageOf([phpSummary], { last: 3, total: 41 });
  });
  renderApp('/courses');
  const old = await courseLink();
  expect(screen.getByRole('link', { name: 'التالي' })).toBeVisible();
  await userEvent.type(searchField(), 'new{Enter}');

  expect(old).toBeVisible();
  expect(old.closest('[aria-busy]')).toHaveAttribute('aria-busy', 'true');
  expect(screen.queryByRole('link', { name: 'التالي' })).toBeNull();
  answer.resolve();

  const link = await courseLink('New');
  expect(link.closest('[aria-busy]')).toHaveAttribute('aria-busy', 'false');
  expect(old).not.toBeInTheDocument();
});

test('says that nothing is published yet', async () => {
  answerWith(() => pageOf([]));
  renderApp('/courses');

  expect(await screen.findByText('لم تُنشر أي دورة بعد.')).toBeVisible();
  expect(screen.queryByText('مسح البحث والتصنيف')).toBeNull();
});

test('offers to clear filters that match nothing', async () => {
  answerWith((params) => pageOf(params.has('search') ? [] : [phpSummary]));
  const { router } = renderApp('/courses?search=nothing&category=design');

  expect(
    await screen.findByText('لا توجد دورات تطابق اختياراتك.'),
  ).toBeVisible();
  await userEvent.click(
    screen.getByRole('link', { name: 'مسح البحث والتصنيف' }),
  );

  await courseLink();
  expect(router.state.location.search).toBe('');
  expect(searchField()).toHaveValue('');
  expect(categoryField()).toHaveValue('');
  expect(resultsHeading()).toHaveFocus();
});

test('leads back from a page after the last one', async () => {
  answerWith((params) =>
    params.get('page') === '9'
      ? pageOf([], { current: 9, last: 2, total: 21 })
      : pageOf([phpSummary], { last: 2, total: 21 }),
  );
  const { router } = renderApp('/courses?category=design&page=9');

  await userEvent.click(
    await screen.findByRole('link', { name: 'الذهاب إلى الصفحة الأولى' }),
  );

  await courseLink();
  expect(router.state.location.search).toBe('?category=design');
  expect(resultsHeading()).toHaveFocus();
});

test('clearing also empties a text that was not sent yet', async () => {
  answerWith((params) => pageOf(params.has('category') ? [] : [phpSummary]));
  renderApp('/courses?category=design');
  const clear = await screen.findByRole('link', {
    name: 'مسح البحث والتصنيف',
  });
  await userEvent.type(searchField(), 'php');

  await userEvent.click(clear);

  await courseLink();
  expect(searchField()).toHaveValue('');
});

test('Back leaves the category filter, however many were tried', async () => {
  const { router } = renderApp('/courses');
  await courseLink();

  await userEvent.selectOptions(categoryField(), 'البرمجة');
  await userEvent.selectOptions(categoryField(), 'التصميم');
  expect(router.state.location.search).toBe('?category=design');
  await act(() => router.navigate(-1));

  expect(router.state.location.search).toBe('');
  expect(categoryField()).toHaveValue('');
});

test('names a category that does not exist', async () => {
  answerWith(() => pageOf([]));
  renderApp('/courses?category=gone');

  await waitFor(() => {
    expect(categoryField()).toHaveDisplayValue('تصنيف غير معروف');
  });
  expect(
    screen.getByRole('link', { name: 'مسح البحث والتصنيف' }),
  ).toBeVisible();
});

test('shows why the API refused a filter, with a way out', async () => {
  answerWith(() =>
    failure(422, 'validation_failed', { search: ['النص طويل جدًا.'] }),
  );
  renderApp(`/courses?search=${'x'.repeat(256)}`);

  expect(await screen.findByRole('alert')).toHaveTextContent('النص طويل جدًا.');
  expect(
    screen.getByRole('link', { name: 'مسح البحث والتصنيف' }),
  ).toHaveAttribute('href', '/courses');
  expect(searchField()).toHaveAttribute('maxlength', '255');
});

test('courses still work without the categories, which can be loaded again', async () => {
  let isDown = true;
  server.use(
    http.get(CATEGORIES, () =>
      isDown ? new HttpResponse('?') : data([programming, design]),
    ),
  );
  renderApp('/courses?category=design');
  await courseLink();

  expect(await screen.findByText('تعذّر تحميل التصنيفات.')).toBeVisible();
  expect(categoryField()).toHaveValue('design');
  isDown = false;
  await userEvent.click(screen.getByRole('button', { name: 'إعادة المحاولة' }));

  await waitFor(() => {
    expect(categoryField()).toHaveDisplayValue('التصميم');
  });
});

test('a failed list can be loaded again', async () => {
  let isDown = true;
  answerWith(() => (isDown ? new HttpResponse('?') : pageOf([phpSummary])));
  renderApp('/courses');
  expect(screen.getByText('جارٍ التحميل…')).toBeVisible();

  const retry = await screen.findByRole('button', { name: 'إعادة المحاولة' });
  isDown = false;
  await userEvent.click(retry);

  expect(await courseLink()).toBeVisible();
});

test('looks for a wrong page number as page 1', async () => {
  renderApp('/courses?page=100001');
  await courseLink();

  expect(asked).toEqual(['page=1']);
});
