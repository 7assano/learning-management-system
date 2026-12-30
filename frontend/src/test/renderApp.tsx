import { type QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { createMemoryRouter, type RouteObject } from 'react-router';
import { RouterProvider } from 'react-router/dom';

import { createQueryClient } from '@/app/queryClient';
import { routes } from '@/app/router';
import type { User } from '@/features/auth/authApi';
import { server } from '@/test/server';

export const ME = '/api/v1/auth/me';

export const sara: User = {
  id: 1,
  name: 'Sara',
  email: 'sara@example.com',
  roles: ['student'],
};

/** What the API answers to "who is logged in?". */
export function sessionResponse(user: User | null) {
  return user
    ? HttpResponse.json({ data: user })
    : HttpResponse.json({ code: 'unauthenticated' }, { status: 401 });
}

interface Options {
  user?: User | null;
  /** Replaces the whole answer about the session, for example to delay it. */
  answer?: () => Response | Promise<Response>;
  routes?: RouteObject[];
}

/** Renders the real routes and query settings, as a guest unless told otherwise. */
export function renderApp(
  path: string,
  {
    user = null,
    answer = () => sessionResponse(user),
    routes: appRoutes = routes,
  }: Options = {},
) {
  server.use(http.get(ME, answer));

  const client: QueryClient = createQueryClient();
  const router = createMemoryRouter(appRoutes, { initialEntries: [path] });
  render(
    <QueryClientProvider client={client}>
      <RouterProvider router={router} />
    </QueryClientProvider>,
  );

  return { client, router };
}
