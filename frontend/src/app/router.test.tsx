import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { createMemoryRouter, type RouteObject } from 'react-router';
import { RouterProvider } from 'react-router/dom';
import { expect, test, vi } from 'vitest';

import { AppLayout } from '@/app/AppLayout';
import { routes } from '@/app/router';

function renderAt(path: string, appRoutes: RouteObject[] = routes) {
  const router = createMemoryRouter(appRoutes, { initialEntries: [path] });
  render(<RouterProvider router={router} />);

  return router;
}

function Broken(): never {
  throw new Error('A secret detail');
}

function BreaksOnClick() {
  const [isBroken, setIsBroken] = useState(false);

  return isBroken ? (
    <Broken />
  ) : (
    <button
      onClick={() => {
        setIsBroken(true);
      }}
    >
      Break
    </button>
  );
}

test('shows a page in Arabic for an unknown address, with a way home', async () => {
  renderAt('/no/such/page');

  expect(
    screen.getByRole('heading', { level: 1, name: 'الصفحة غير موجودة' }),
  ).toBeVisible();
  await waitFor(() => {
    expect(document.title).toBe('الصفحة غير موجودة | منصة إدارة التعلم');
  });

  await userEvent.click(
    screen.getByRole('link', { name: 'العودة إلى الرئيسية' }),
  );

  expect(
    screen.getByRole('heading', { level: 1, name: 'منصة إدارة التعلم' }),
  ).toBeVisible();
});

test('starts with a link that skips to the content', async () => {
  renderAt('/');

  await userEvent.tab();

  const link = screen.getByRole('link', { name: 'تخطَّ إلى المحتوى' });
  expect(link).toHaveFocus();
  expect(link).toHaveAttribute('href', `#${screen.getByRole('main').id}`);
});

test('moves the focus to the content on a new page only', async () => {
  const router = renderAt('/');
  expect(document.body).toHaveFocus();

  await act(() => router.navigate('/?search=php'));
  expect(document.body).toHaveFocus();

  await act(() => router.navigate('/other'));
  expect(screen.getByRole('main')).toHaveFocus();
});

test('keeps the header and the focus, and hides the details, when a page fails', async () => {
  vi.spyOn(console, 'error').mockImplementation(() => undefined);
  const pages = routes[0]?.children?.[0];
  renderAt('/broken', [
    {
      ...routes[0],
      children: [
        {
          ...pages,
          children: [
            { path: 'broken', Component: BreaksOnClick },
            ...(pages?.children ?? []),
          ],
        },
      ],
    } as RouteObject,
  ]);

  await userEvent.click(screen.getByRole('button', { name: 'Break' }));

  expect(
    screen.getByRole('heading', { name: 'حدث خطأ غير متوقع' }),
  ).toBeVisible();
  expect(screen.getByRole('main')).toHaveFocus();
  expect(document.body).not.toHaveTextContent('secret');

  await userEvent.click(
    screen.getByRole('link', { name: 'منصة إدارة التعلم' }),
  );
  expect(screen.getByText('الواجهة قيد الإنشاء.')).toBeVisible();
});

test('shows the same page when the layout itself fails', () => {
  vi.spyOn(console, 'error').mockImplementation(() => undefined);
  expect(routes[0]?.Component).toBe(AppLayout);
  renderAt('/', [{ ...routes[0], Component: Broken }]);

  expect(screen.getByRole('main')).toHaveTextContent('حدث خطأ غير متوقع');
  expect(screen.getByRole('main')).toHaveFocus();
  expect(document.body).not.toHaveTextContent('secret');
});
