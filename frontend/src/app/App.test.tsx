import { render, screen } from '@testing-library/react';
import { http } from 'msw';
import { expect, test } from 'vitest';

import { App } from '@/app/App';
import { ME, sessionResponse } from '@/test/renderApp';
import { server } from '@/test/server';

test('shows the platform name as the page heading', () => {
  server.use(http.get(ME, () => sessionResponse(null)));
  render(<App />);

  expect(
    screen.getByRole('heading', { level: 1, name: 'منصة إدارة التعلم' }),
  ).toBeVisible();
});
