import { focusManager, useQuery } from '@tanstack/react-query';
import { act, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import type { RouteObject } from 'react-router';
import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';

import { api } from '@/api/client';
import { AppLayout } from '@/app/AppLayout';
import type { User } from '@/features/auth/authApi';
import { LoginPage } from '@/features/auth/LoginPage';
import { RequireAuth } from '@/features/auth/RequireAuth';
import { RequireGuest } from '@/features/auth/RequireGuest';
import { later } from '@/test/later';
import { ME, renderApp, sara, sessionResponse } from '@/test/renderApp';
import { server } from '@/test/server';

const omar: User = { ...sara, id: 2, name: 'Omar', email: 'omar@example.com' };

/** Public in the API, but with something about the user in the answer. */
function CoursePage() {
  const course = useQuery({
    queryKey: ['course'],
    queryFn: ({ signal }) =>
      api.get<{ data: string }>('/courses/php', { signal }),
  });

  return (
    <>
      <h1>Course</h1>
      <p>{course.data?.data ?? (course.isError ? 'No answer' : 'Waiting')}</p>
    </>
  );
}

function NotesPage() {
  return <input aria-label="Notes" />;
}

const testRoutes: RouteObject[] = [
  {
    Component: AppLayout,
    children: [
      { index: true, element: <h1>Home</h1> },
      { path: 'course', Component: CoursePage },
      {
        Component: RequireGuest,
        children: [{ path: 'login', Component: LoginPage }],
      },
      {
        Component: RequireAuth,
        children: [{ path: 'notes', Component: NotesPage }],
      },
    ],
  },
];

function returnToTab() {
  act(() => {
    focusManager.setFocused(false);
    focusManager.setFocused(true);
  });
}

async function sendLogin() {
  await userEvent.type(
    await screen.findByLabelText('البريد الإلكتروني'),
    'sara@example.com',
  );
  await userEvent.type(screen.getByLabelText('كلمة المرور'), 'password');
  await userEvent.click(screen.getByRole('button', { name: 'تسجيل الدخول' }));
}

const logoutButton = () =>
  screen.findByRole('button', { name: 'تسجيل الخروج' });

const loginLink = () => screen.findByRole('link', { name: 'تسجيل الدخول' });

/** Enough for an answer that must be ignored to arrive and be handled. */
const settle = () => act(() => new Promise((done) => setTimeout(done, 50)));

beforeEach(() => {
  document.cookie = 'XSRF-TOKEN=abc; path=/';
});

afterEach(() => {
  focusManager.setFocused(undefined);
});

describe('an old answer about the user', () => {
  test('does not undo a login when it arrives after it', async () => {
    renderApp('/login', { routes: testRoutes });
    await screen.findByLabelText('البريد الإلكتروني');

    const old = later();
    const asked = vi.fn();
    server.use(
      http.get(ME, async () => {
        asked();
        await old.promise;

        return sessionResponse(null);
      }),
      http.post('/api/v1/auth/login', async () => {
        // The user comes back to the tab while the login is on its way.
        returnToTab();
        await waitFor(() => {
          expect(asked).toHaveBeenCalled();
        });

        return HttpResponse.json({ data: sara });
      }),
    );
    await sendLogin();
    await logoutButton();
    old.resolve();
    await settle();

    expect(asked).toHaveBeenCalledTimes(1);
    expect(screen.getByRole('link', { name: 'Sara' })).toBeVisible();
  });

  test('that started before the login does not undo it either', async () => {
    const { client } = renderApp('/login', { routes: testRoutes });
    await screen.findByLabelText('البريد الإلكتروني');

    const old = later();
    const asked = vi.fn();
    server.use(
      http.get(ME, async () => {
        asked();
        await old.promise;

        return sessionResponse(null);
      }),
      http.post('/api/v1/auth/login', () => {
        // Its cookies must not arrive after the ones of the login either.
        fetching = client.isFetching({ queryKey: ['me'] });

        return HttpResponse.json({ data: sara });
      }),
    );
    let fetching: number | undefined;
    returnToTab();
    await waitFor(() => {
      expect(asked).toHaveBeenCalled();
    });
    await sendLogin();
    await logoutButton();
    old.resolve();
    await settle();

    expect(fetching).toBe(0);
    expect(screen.getByRole('link', { name: 'Sara' })).toBeVisible();
  });

  test('does not bring the user back after a logout', async () => {
    renderApp('/', { routes: testRoutes, user: sara });
    await logoutButton();

    const old = later();
    const asked = vi.fn();
    server.use(
      http.get(ME, async () => {
        asked();
        await old.promise;

        return sessionResponse(sara);
      }),
      http.post('/api/v1/auth/logout', async () => {
        returnToTab();
        await waitFor(() => {
          expect(asked).toHaveBeenCalled();
        });

        return new HttpResponse(null, { status: 204 });
      }),
    );
    await userEvent.click(await logoutButton());
    await loginLink();
    old.resolve();
    await settle();

    expect(screen.queryByText('Sara')).not.toBeInTheDocument();
  });
});

describe('when the user changes', () => {
  test('data of the previous user goes, and the current page loads again', async () => {
    let answer = 'For Sara';
    server.use(
      http.get('/api/v1/courses/php', () =>
        HttpResponse.json({ data: answer }),
      ),
    );
    const { client } = renderApp('/course', {
      routes: testRoutes,
      user: sara,
    });
    expect(await screen.findByText('For Sara')).toBeVisible();
    client.setQueryData(['enrollments'], 'private to Sara');

    // Another tab logged in as Omar.
    answer = 'For Omar';
    server.use(http.get(ME, () => sessionResponse(omar)));
    returnToTab();

    expect(await screen.findByText('For Omar')).toBeVisible();
    expect(screen.getByRole('link', { name: 'Omar' })).toBeVisible();
    expect(screen.queryByText('For Sara')).not.toBeInTheDocument();
    expect(client.getQueryData(['enrollments'])).toBeUndefined();
  });

  test('a late answer for the previous user is not kept', async () => {
    const old = later();
    const asked = vi.fn();
    server.use(
      http.get(
        '/api/v1/courses/php',
        async () => {
          asked();
          await old.promise;

          return HttpResponse.json({ data: 'For Sara' });
        },
        { once: true },
      ),
      http.get('/api/v1/courses/php', () =>
        HttpResponse.json({ data: 'For Omar' }),
      ),
    );
    renderApp('/course', { routes: testRoutes, user: sara });
    await logoutButton();
    await waitFor(() => {
      expect(asked).toHaveBeenCalled();
    });

    server.use(http.get(ME, () => sessionResponse(omar)));
    returnToTab();
    expect(await screen.findByText('For Omar')).toBeVisible();
    old.resolve();
    await settle();

    expect(screen.getByText('For Omar')).toBeVisible();
  });

  test('a page that loads its data by hand is emptied too', async () => {
    function ManualPage() {
      const { data } = useQuery({
        queryKey: ['manual'],
        queryFn: () => 'For Sara',
        enabled: false,
      });

      return <p>{data ?? 'Empty'}</p>;
    }
    const { client } = renderApp('/', {
      routes: [
        {
          Component: AppLayout,
          children: [{ index: true, Component: ManualPage }],
        },
      ],
      user: sara,
    });
    await logoutButton();
    act(() => {
      client.setQueryData(['manual'], 'For Sara');
    });
    expect(await screen.findByText('For Sara')).toBeVisible();

    server.use(http.get(ME, () => sessionResponse(omar)));
    returnToTab();

    expect(await screen.findByText('Empty')).toBeVisible();
  });

  test('data from before the user was known goes as well', async () => {
    const { client } = renderApp('/login', {
      routes: testRoutes,
      answer: () => new HttpResponse(null, { status: 404 }),
    });
    await screen.findByLabelText('البريد الإلكتروني');
    client.setQueryData(['course'], 'for somebody');
    server.use(
      http.post('/api/v1/auth/login', () => HttpResponse.json({ data: sara })),
    );

    await sendLogin();
    await logoutButton();

    expect(client.getQueryData(['course'])).toBeUndefined();
  });

  test('nothing goes when it is still the same user', async () => {
    const { client } = renderApp('/', { routes: testRoutes, user: sara });
    await logoutButton();
    client.setQueryData(['enrollments'], 'private to Sara');

    const asked = vi.fn(() => sessionResponse(sara));
    server.use(http.get(ME, asked));
    returnToTab();
    await waitFor(() => {
      expect(asked).toHaveBeenCalled();
    });
    await settle();

    expect(client.getQueryData(['enrollments'])).toBe('private to Sara');
  });
});

describe('when a request finds that the session is over', () => {
  test('the user becomes a guest, without asking again and again', async () => {
    const course = vi.fn(() =>
      HttpResponse.json({ code: 'unauthenticated' }, { status: 401 }),
    );
    const asked = vi.fn(() => sessionResponse(null));
    server.use(http.get('/api/v1/courses/php', course));
    const { client, router } = renderApp('/', {
      routes: testRoutes,
      user: sara,
    });
    await logoutButton();
    client.setQueryData(['enrollments'], 'private to Sara');

    server.use(http.get(ME, asked));
    await act(() => router.navigate('/course'));

    await loginLink();
    expect(await screen.findByText('No answer')).toBeVisible();
    await settle();
    expect(client.getQueryData(['enrollments'])).toBeUndefined();
    expect(asked).toHaveBeenCalledTimes(1);

    // Once for Sara and once for the guest.
    expect(course).toHaveBeenCalledTimes(2);
  });

  test('the server decides, so an old error does not log out a new user', async () => {
    server.use(
      http.get('/api/v1/courses/php', () =>
        HttpResponse.json({ code: 'unauthenticated' }, { status: 401 }),
      ),
    );
    renderApp('/course', { routes: testRoutes, user: sara });

    expect(await screen.findByText('No answer')).toBeVisible();
    await settle();

    expect(await logoutButton()).toBeVisible();
  });
});

describe('a failed check in the background', () => {
  test('keeps a protected page and the text in it', async () => {
    renderApp('/notes', { routes: testRoutes, user: sara });
    await userEvent.type(await screen.findByLabelText('Notes'), 'My text');

    const asked = vi.fn(() => new HttpResponse(null, { status: 404 }));
    server.use(http.get(ME, asked));
    returnToTab();
    await waitFor(() => {
      expect(asked).toHaveBeenCalled();
    });
    await settle();

    expect(screen.getByLabelText('Notes')).toHaveValue('My text');
  });

  test('keeps the login form and the text in it', async () => {
    const { client } = renderApp('/login', { routes: testRoutes });
    server.use(http.get(ME, () => new HttpResponse(null, { status: 404 })));
    const email = await screen.findByLabelText('البريد الإلكتروني');
    await userEvent.type(email, 'sara');

    returnToTab();
    await settle();

    expect(client.getQueryState(['me'])?.status).toBe('error');
    expect(screen.getByLabelText('البريد الإلكتروني')).toHaveValue('sara');
  });

  test('keeps the login form when the first check failed too', async () => {
    const { client } = renderApp('/login', {
      routes: testRoutes,
      answer: () => new HttpResponse(null, { status: 404 }),
    });
    const old = later();
    const asked = vi.fn();
    const email = await screen.findByLabelText('البريد الإلكتروني');
    await userEvent.type(email, 'sara');

    server.use(
      http.get(ME, async () => {
        asked();
        await old.promise;

        return sessionResponse(null);
      }),
    );
    expect(client.getQueryData(['me'])).toBeUndefined();
    returnToTab();
    await waitFor(() => {
      expect(asked).toHaveBeenCalled();
    });

    expect(screen.getByLabelText('البريد الإلكتروني')).toHaveValue('sara');
    old.resolve();
  });
});

test('a refused question about the user is not asked again and again', async () => {
  renderApp('/', { user: sara });
  await logoutButton();
  const refuse = vi.fn(() =>
    HttpResponse.json({ code: 'forbidden' }, { status: 403 }),
  );
  server.use(http.get(ME, refuse));

  returnToTab();
  await waitFor(() => {
    expect(refuse).toHaveBeenCalled();
  });
  await settle();

  expect(refuse).toHaveBeenCalledTimes(1);
  expect(await logoutButton()).toBeVisible();
});
