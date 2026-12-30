import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { beforeEach, expect, test, vi } from 'vitest';

import { ME, renderApp, sara, sessionResponse } from '@/test/renderApp';
import { server } from '@/test/server';

const REGISTER = '/api/v1/auth/register';

const valid = {
  الاسم: 'Sara',
  'البريد الإلكتروني': 'sara@example.com',
  'كلمة المرور': 'password',
  'تأكيد كلمة المرور': 'password',
};

const field = (label: string) => screen.getByLabelText(label);

/** Pastes, because typing 255 letters is slow. */
async function send(changes: Partial<typeof valid> = {}) {
  await screen.findByLabelText('الاسم');

  for (const [label, text] of Object.entries({ ...valid, ...changes })) {
    await userEvent.clear(field(label));
    await userEvent.click(field(label));
    await userEvent.paste(text);
  }

  await userEvent.click(screen.getByRole('button', { name: 'إنشاء حساب' }));
}

beforeEach(() => {
  document.cookie = 'XSRF-TOKEN=abc; path=/';
});

test('creates the account and logs in', async () => {
  let sent: unknown;
  server.use(
    http.post(REGISTER, async ({ request }) => {
      sent = await request.json();

      return HttpResponse.json({ data: sara }, { status: 201 });
    }),
  );
  renderApp('/register');

  await send();

  expect(await screen.findByRole('link', { name: 'Sara' })).toBeVisible();
  expect(sent).toEqual({
    name: 'Sara',
    email: 'sara@example.com',
    password: 'password',
    password_confirmation: 'password',
  });
});

test('works with password managers', async () => {
  renderApp('/register');
  await screen.findByLabelText('الاسم');

  expect(
    Object.keys(valid).map((label) =>
      field(label).getAttribute('autocomplete'),
    ),
  ).toEqual(['name', 'username', 'new-password', 'new-password']);
});

const ARABIC_36 = 'م'.repeat(36);

test.each([
  ['الاسم', '  ', 'هذا الحقل مطلوب.'],
  ['الاسم', 'a'.repeat(256), 'يجب ألا يزيد عدد أحرف الاسم على 255.'],
  ['البريد الإلكتروني', ' ', 'هذا الحقل مطلوب.'],
  ['البريد الإلكتروني', 'sara', 'اكتب بريدًا إلكترونيًا صالحًا'],
  ['كلمة المرور', '1234567', 'يجب ألا يقل عدد أحرف كلمة المرور عن 8.'],
  ['كلمة المرور', `${ARABIC_36}a`, 'كلمة المرور أطول من المسموح.'],
  ['تأكيد كلمة المرور', 'different', 'كلمتا المرور غير متطابقتين.'],
])('does not send %s as "%s"', async (label, text, message) => {
  renderApp('/register');

  await send({ [label]: text });

  await waitFor(() => {
    expect(field(label)).toHaveAccessibleDescription(
      expect.stringContaining(message) as string,
    );
  });
  expect(field(label)).toHaveFocus();
});

test('sends the longest values that the server accepts', async () => {
  const handler = vi.fn(() =>
    HttpResponse.json({ data: sara }, { status: 201 }),
  );
  server.use(http.post(REGISTER, handler));
  renderApp('/register');

  await send({
    الاسم: '😀'.repeat(255),
    'البريد الإلكتروني': ' سارة@localhost ',
    'كلمة المرور': ARABIC_36,
    'تأكيد كلمة المرور': ARABIC_36,
  });

  await screen.findByRole('link', { name: 'Sara' });
  expect(handler).toHaveBeenCalledTimes(1);
});

test('corrects the mismatch message when the first password changes', async () => {
  renderApp('/register');
  await send({ 'كلمة المرور': 'password1' });
  await screen.findByText('كلمتا المرور غير متطابقتين.');

  await userEvent.type(field('كلمة المرور'), '{Backspace}');

  await waitFor(() => {
    expect(
      screen.queryByText('كلمتا المرور غير متطابقتين.'),
    ).not.toBeInTheDocument();
  });
});

test('moves the focus to the first field that the server refuses', async () => {
  server.use(
    http.post(REGISTER, () =>
      HttpResponse.json(
        {
          code: 'validation_failed',
          errors: {
            password: ['كلمة المرور ضعيفة.'],
            email: ['البريد مستخدم من قبل.'],
          },
        },
        { status: 422 },
      ),
    ),
  );
  renderApp('/register');

  await send();

  await screen.findByText('البريد مستخدم من قبل.');
  expect(field('البريد الإلكتروني')).toHaveFocus();
  expect(field('البريد الإلكتروني')).toHaveAccessibleDescription(
    'البريد مستخدم من قبل.',
  );
  expect(field('كلمة المرور')).toHaveAccessibleDescription(
    'كلمة المرور ضعيفة.',
  );
  expect(screen.queryByRole('alert')).not.toBeInTheDocument();
});

test('says how many minutes to wait after too many attempts', async () => {
  server.use(
    http.post(REGISTER, () =>
      HttpResponse.json(
        { code: 'too_many_requests' },
        { status: 429, headers: { 'Retry-After': '3412' } },
      ),
    ),
  );
  renderApp('/register');

  await send();

  expect(await screen.findByRole('alert')).toHaveTextContent('بعد 57 دقيقة');
});

test('without an answer, suggests logging in with the same email', async () => {
  server.use(http.post(REGISTER, () => HttpResponse.error()));
  const { router } = renderApp('/account');
  await userEvent.click(
    (await screen.findAllByRole('link', { name: 'إنشاء حساب' }))[0] as Element,
  );
  await send();

  const alert = await screen.findByRole('alert');
  expect(alert).toHaveTextContent('ربما أُنشئ الحساب');
  await userEvent.click(
    screen.getAllByRole('link', { name: 'تسجيل الدخول' })[1] as Element,
  );

  expect(field('البريد الإلكتروني')).toHaveValue('sara@example.com');
  expect(field('كلمة المرور')).toHaveValue('');
  expect(router.state.location.state).toEqual({
    from: '/account',
    email: 'sara@example.com',
  });
});

test('names the account when somebody is already logged in', async () => {
  renderApp('/register');
  await screen.findByLabelText('الاسم');
  server.use(
    http.post(REGISTER, () =>
      HttpResponse.json({ code: 'conflict' }, { status: 409 }),
    ),
    http.get(ME, () => sessionResponse(sara)),
  );

  await send({ 'البريد الإلكتروني': 'omar@example.com' });

  expect(await screen.findByRole('alert')).toHaveTextContent(
    'الحساب المفتوح: sara@example.com',
  );
});
