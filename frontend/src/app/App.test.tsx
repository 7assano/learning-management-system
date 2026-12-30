import { render, screen } from '@testing-library/react';
import { expect, test } from 'vitest';

import { App } from '@/app/App';

test('shows the platform name as the page heading', () => {
  render(<App />);

  expect(
    screen.getByRole('heading', { level: 1, name: 'منصة إدارة التعلم' }),
  ).toBeVisible();
});
