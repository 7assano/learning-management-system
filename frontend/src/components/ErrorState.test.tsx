import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, test, vi } from 'vitest';

import { ApiError } from '@/api/ApiError';
import { ErrorState } from '@/components/ErrorState';

test.each([
  ['network_error', undefined],
  ['timeout', undefined],
  ['unexpected_response', 200],
  ['server_error', 500],
])('offers to try again after %s', (code, status) => {
  render(
    <ErrorState error={new ApiError({ code, status })} onRetry={vi.fn()} />,
  );

  expect(screen.getByRole('button', { name: 'إعادة المحاولة' })).toBeVisible();
});

test.each([
  ['forbidden', 403],
  ['not_found', 404],
  ['conflict', 409],
  ['too_many_requests', 429],
])('does not offer to try again after %s', (code, status) => {
  render(
    <ErrorState error={new ApiError({ code, status })} onRetry={vi.fn()} />,
  );

  expect(screen.getByRole('alert')).not.toBeEmptyDOMElement();
  expect(screen.queryByRole('button')).not.toBeInTheDocument();
});

test('does not offer to repeat a change that may have been made', () => {
  const error = new ApiError({ code: 'network_error', outcomeUnknown: true });
  render(<ErrorState error={error} onRetry={vi.fn()} />);

  expect(screen.getByRole('alert')).toHaveTextContent('تعذّر تأكيد العملية');
  expect(screen.queryByRole('button')).not.toBeInTheDocument();
});

test('keeps the focus on the page when the button is used', async () => {
  const retry = vi.fn();
  render(
    <main id="content" tabIndex={-1}>
      <ErrorState error={new ApiError({ code: 'timeout' })} onRetry={retry} />
    </main>,
  );

  await userEvent.click(screen.getByRole('button'));

  expect(retry).toHaveBeenCalledOnce();
  expect(screen.getByRole('main')).toHaveFocus();
});
