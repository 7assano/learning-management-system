import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { beforeEach, expect, test, vi } from 'vitest';

import { later } from '@/test/later';
import { ME, renderApp, sara, sessionResponse } from '@/test/renderApp';
import { server } from '@/test/server';

const LOGIN = '/api/v1/auth/login';
const LOGOUT = '/api/v1/auth/logout';

const header = () => within(screen.getByRole('banner'));

const logoutButton = () =>
  screen.findByRole('button', { name: 'تسجيل الخروج' });

beforeEach(() => {
  document.cookie = 'XSRF-TOKEN=abc; path=/';
});

test('a guest logs in on the way to a protected page, and gets there', async () => {
  const { router } = renderApp('/account?tab=1#email');

  expect(
    await screen.findByRole('heading', { level: 1, name: 'تسجيل الدخول' }),
  ).toBeVisible();
  expect(screen.getByText('سجّل الدخول للمتابعة.')).toBeVisible();
  expect(screen.getByRole('main')).toHaveFocus();

  // Goes to the other form and back: the way to the page is not lost.
  const main = within(screen.getByRole('main'));
  await userEvent.click(main.getByRole('link', { name: 'إنشاء حساب' }));
  await userEvent.click(main.getByRole('link', { name: 'تسجيل الدخول' }));

  server.use(http.post(LOGIN, () => HttpResponse.json({ data: sara })));
  await userEvent.type(
    screen.getByLabelText('البريد الإلكتروني'),
    'sara@example.com',
  );
  await userEvent.type(screen.getByLabelText('كلمة المرور'), 'password{Enter}');

  expect(
    await screen.findByRole('heading', { level: 1, name: 'حسابي' }),
  ).toBeVisible();
  expect(screen.getByText('sara@example.com')).toBeVisible();
  await waitFor(() => {
    expect(document.title).toBe('حسابي | منصة إدارة التعلم');
  });
  const { pathname, search, hash } = router.state.location;
  expect(pathname + search + hash).toBe('/account?tab=1#email');
});

test('the header links bring a guest back to the same page', async () => {
  const { router } = renderApp('/some/page?x=1');

  await userEvent.click(
    await screen.findByRole('link', { name: 'تسجيل الدخول' }),
  );

  expect(router.state.location.state).toEqual({ from: '/some/page?x=1' });
  expect(screen.queryByText('سجّل الدخول للمتابعة.')).not.toBeInTheDocument();
});

test.each(['/login', '/register'])(
  'a logged-in user cannot open %s',
  async (path) => {
    const { router } = renderApp(path, { user: sara });

    expect(
      await screen.findByText('تصفّح الدورات وسجّل فيما يناسبك.'),
    ).toBeVisible();
    expect(router.state.location.pathname).toBe('/');
  },
);

test('shows no account links and no page before the session is known', async () => {
  const answer = later();
  renderApp('/account', {
    answer: async () => {
      await answer.promise;

      return sessionResponse(sara);
    },
  });

  expect(screen.getByRole('main')).toHaveTextContent('جارٍ التحميل…');
  expect(
    header()
      .getAllByRole('link')
      .map((link) => link.textContent),
  ).toEqual(['منصة إدارة التعلم', 'الدورات']);
  answer.resolve();

  expect(
    await screen.findByRole('heading', { level: 1, name: 'حسابي' }),
  ).toBeVisible();
});

test('a protected page offers to try again when the session is not known', async () => {
  let isDown = true;
  renderApp('/account', {
    answer: () =>
      isDown ? new HttpResponse('?', { status: 200 }) : sessionResponse(sara),
  });

  const retry = await screen.findByRole('button', { name: 'إعادة المحاولة' });
  expect(header().getByRole('link', { name: 'تسجيل الدخول' })).toBeVisible();
  isDown = false;
  await userEvent.click(retry);

  expect(
    await screen.findByRole('heading', { level: 1, name: 'حسابي' }),
  ).toBeVisible();
});

test.each([
  ['204', () => new HttpResponse(null, { status: 204 })],
  ['401, when the session was over already', () => sessionResponse(null)],
])(
  'logging out on a protected page ends on the home page after %s',
  async (_, response) => {
    const { router } = renderApp('/account', { user: sara });
    server.use(http.post(LOGOUT, response));

    await userEvent.click(await logoutButton());

    expect(
      await screen.findByText('تصفّح الدورات وسجّل فيما يناسبك.'),
    ).toBeVisible();
    expect(
      await screen.findByRole('link', { name: 'تسجيل الدخول' }),
    ).toBeVisible();
    expect(router.state.location.pathname).toBe('/');
    expect(screen.queryByText('Sara')).not.toBeInTheDocument();
  },
);

test('a logout without an answer counts when the session is over', async () => {
  renderApp('/account', { user: sara });
  await logoutButton();
  server.use(
    http.post(LOGOUT, () => HttpResponse.error()),
    http.get(ME, () => sessionResponse(null)),
  );

  await userEvent.click(await logoutButton());

  expect(
    await screen.findByText('تصفّح الدورات وسجّل فيما يناسبك.'),
  ).toBeVisible();
});

test('a failed logout says so and keeps the user', async () => {
  const { router } = renderApp('/account', { user: sara });
  const send = vi.fn(() => HttpResponse.error());
  server.use(http.post(LOGOUT, send));

  await userEvent.click(await logoutButton());

  expect(await screen.findByRole('alert')).toHaveTextContent(
    'تعذّر تأكيد العملية',
  );
  expect(router.state.location.pathname).toBe('/account');
  expect(header().getByRole('link', { name: 'Sara' })).toBeVisible();

  server.use(http.post(LOGOUT, () => new HttpResponse(null, { status: 204 })));
  await userEvent.click(await logoutButton());

  expect(
    await screen.findByText('تصفّح الدورات وسجّل فيما يناسبك.'),
  ).toBeVisible();
  expect(screen.queryByRole('alert')).not.toBeInTheDocument();
});

test('logging out on the home page moves the focus to the content', async () => {
  renderApp('/', { user: sara });
  server.use(http.post(LOGOUT, () => new HttpResponse(null, { status: 204 })));

  await userEvent.click(await logoutButton());

  await screen.findByRole('link', { name: 'تسجيل الدخول' });
  expect(screen.getByRole('main')).toHaveFocus();
});

test('an address with two slashes does not break the login', async () => {
  const { router } = renderApp('//example.com/page');
  server.use(http.post(LOGIN, () => HttpResponse.json({ data: sara })));
  await userEvent.click(
    await screen.findByRole('link', { name: 'تسجيل الدخول' }),
  );
  await userEvent.type(
    screen.getByLabelText('البريد الإلكتروني'),
    'sara@example.com',
  );
  await userEvent.type(screen.getByLabelText('كلمة المرور'), 'password{Enter}');

  expect(
    await screen.findByRole('heading', { name: 'الصفحة غير موجودة' }),
  ).toBeVisible();
  expect(router.state.location.pathname).toBe('/example.com/page');
});

test('pressing the logout button twice sends one request', async () => {
  renderApp('/', { user: sara });
  const answer = later();
  const send = vi.fn(async () => {
    await answer.promise;

    return new HttpResponse(null, { status: 204 });
  });
  server.use(http.post(LOGOUT, send));

  await userEvent.dblClick(await logoutButton());
  answer.resolve();

  await screen.findByRole('link', { name: 'تسجيل الدخول' });
  expect(send).toHaveBeenCalledTimes(1);
});
