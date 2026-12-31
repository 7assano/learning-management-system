import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { beforeEach, expect, test, vi } from 'vitest';

import { later } from '@/test/later';
import { ME, renderApp, sara, sessionResponse } from '@/test/renderApp';
import { server } from '@/test/server';

const LOGIN = '/api/v1/auth/login';

const email = () => screen.findByLabelText('البريد الإلكتروني');
const password = () => screen.findByLabelText('كلمة المرور');

async function send(emailText = 'sara@example.com', passwordText = 'secret') {
  await userEvent.type(await email(), emailText);
  await userEvent.type(await password(), `${passwordText}{Enter}`);
}

function answer(status: number, body: object, headers?: HeadersInit) {
  server.use(
    http.post(LOGIN, () => HttpResponse.json(body, { status, headers })),
  );
}

beforeEach(() => {
  document.cookie = 'XSRF-TOKEN=abc; path=/';
});

test('works with password managers and Arabic pages', async () => {
  renderApp('/login');

  expect(await email()).toHaveAttribute('autocomplete', 'username');
  expect(await email()).toHaveAttribute('dir', 'ltr');
  expect(await password()).toHaveAttribute('autocomplete', 'current-password');
  expect(await password()).toHaveAttribute('type', 'password');
});

test('asks for the missing fields without sending', async () => {
  renderApp('/login');

  await userEvent.click(
    await screen.findByRole('button', { name: 'تسجيل الدخول' }),
  );

  await waitFor(async () => {
    expect(await email()).toHaveAccessibleDescription('هذا الحقل مطلوب.');
  });
  expect(await email()).toBeInvalid();
  expect(await email()).toHaveFocus();
  expect(await password()).toHaveAccessibleDescription('هذا الحقل مطلوب.');
});

test('sends an unusual email and the exact password', async () => {
  let sent: unknown;
  server.use(
    http.post(LOGIN, async ({ request }) => {
      sent = await request.json();

      return HttpResponse.json({ data: sara });
    }),
  );
  renderApp('/login');

  await send('admin@localhost', ' two spaces ');

  expect(await screen.findByRole('link', { name: 'Sara' })).toBeVisible();
  expect(sent).toEqual({ email: 'admin@localhost', password: ' two spaces ' });
});

test('after wrong credentials keeps the email and asks for the password again', async () => {
  answer(401, { code: 'invalid_credentials' });
  const { router } = renderApp('/login');

  await send();

  expect(await screen.findByRole('alert')).toHaveTextContent(
    'البريد الإلكتروني أو كلمة المرور غير صحيحة.',
  );
  expect(await email()).toHaveValue('sara@example.com');
  expect(await password()).toHaveValue('');
  expect(await password()).toHaveFocus();
  expect(router.state.location.pathname).toBe('/login');
});

test('removes the alert while trying again, so that it is read again', async () => {
  answer(401, { code: 'invalid_credentials' });
  renderApp('/login');
  await send();
  await screen.findByRole('alert');

  const wait = later();
  server.use(
    http.post(LOGIN, async () => {
      await wait.promise;

      return HttpResponse.json(
        { code: 'invalid_credentials' },
        { status: 401 },
      );
    }),
  );
  await userEvent.type(await password(), 'again{Enter}');

  await waitFor(() => {
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });
  wait.resolve();
  expect(await screen.findByRole('alert')).toBeVisible();
});

test('shows server messages under their fields, and others above the form', async () => {
  answer(422, {
    code: 'validation_failed',
    errors: { email: ['البريد غير صالح.'], device: ['الجهاز غير معروف.'] },
  });
  renderApp('/login');

  await send();

  expect(await screen.findByText('البريد غير صالح.')).toBeVisible();
  expect(await email()).toHaveAccessibleDescription('البريد غير صالح.');
  expect(await email()).toHaveFocus();
  expect(screen.getByRole('alert')).toHaveTextContent('الجهاز غير معروف.');
});

test('says how long to wait after too many attempts', async () => {
  answer(429, { code: 'too_many_requests' }, { 'Retry-After': '45' });
  renderApp('/login');

  await send();

  expect(await screen.findByRole('alert')).toHaveTextContent('بعد 45 ثانية');
});

test('names the account when somebody is already logged in', async () => {
  renderApp('/login');
  await email();
  answer(409, { code: 'conflict' });
  server.use(http.get(ME, () => sessionResponse(sara)));

  await send('omar@example.com');

  expect(
    await screen.findByText('تصفّح الدورات وسجّل فيما يناسبك.'),
  ).toBeVisible();
  expect(screen.getByRole('alert')).toHaveTextContent(
    'الحساب المفتوح: sara@example.com',
  );

  await userEvent.click(screen.getByRole('link', { name: 'Sara' }));
  expect(screen.queryByRole('alert')).not.toBeInTheDocument();
});

test('does not name the account after a later login of their own', async () => {
  answer(409, { code: 'conflict' });
  renderApp('/login');
  await send();
  await screen.findByRole('alert');

  answer(200, { data: sara });
  await userEvent.type(await password(), '{Enter}');

  expect(await screen.findByRole('link', { name: 'Sara' })).toBeVisible();
  expect(screen.queryByRole('alert')).not.toBeInTheDocument();
});

test('without an answer, names the account when it is another one', async () => {
  renderApp('/login');
  await email();
  server.use(
    http.post(LOGIN, () => HttpResponse.error()),
    http.get(ME, () => sessionResponse(sara)),
  );

  await send('omar@example.com');

  expect(await screen.findByRole('alert')).toHaveTextContent(
    'الحساب المفتوح: sara@example.com',
  );
});

test.each([
  ['goes on when the session has started', sara],
  ['asks to try again when it has not', null],
])('without an answer, it %s', async (_, user) => {
  renderApp('/login');
  await email();
  server.use(
    http.post(LOGIN, () => HttpResponse.error()),
    http.get(ME, () => sessionResponse(user)),
  );

  await send();

  if (user) {
    expect(await screen.findByRole('link', { name: 'Sara' })).toBeVisible();
  } else {
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'تعذّر تأكيد تسجيل الدخول. حاول مرة أخرى.',
    );
  }
});

test('pressing Enter twice sends one request', async () => {
  const wait = later();
  const handler = vi.fn(async () => {
    await wait.promise;

    return HttpResponse.json({ data: sara });
  });
  server.use(http.post(LOGIN, handler));
  renderApp('/login');

  await send();
  await userEvent.type(await password(), '{Enter}{Enter}');
  const button = screen.getByRole('button', { name: 'جارٍ الإرسال…' });
  expect(button).toHaveAttribute('aria-disabled', 'true');
  await userEvent.click(button);
  wait.resolve();

  await screen.findByRole('link', { name: 'Sara' });
  expect(handler).toHaveBeenCalledTimes(1);
});
