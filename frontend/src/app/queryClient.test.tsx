import {
  onlineManager,
  QueryClientProvider,
  useMutation,
  useQuery,
} from '@tanstack/react-query';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';

import { api } from '@/api/client';
import { createQueryClient } from '@/app/queryClient';
import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { server } from '@/test/server';

const COURSES = '/api/v1/courses';

function Courses() {
  const courses = useQuery({
    queryKey: ['courses'],
    queryFn: ({ signal }) => api.get('/courses', { signal }),
    retryDelay: 1,
  });
  const enroll = useMutation({ mutationFn: () => api.post('/courses') });

  return (
    <>
      {courses.isPending && <LoadingState />}
      {courses.isError && (
        <ErrorState
          error={courses.error}
          onRetry={() => void courses.refetch()}
        />
      )}
      {courses.isSuccess && <p>Loaded</p>}
      <button
        onClick={() => {
          enroll.mutate();
        }}
      >
        Enroll
      </button>
      {enroll.isError && <p>Not enrolled</p>}
    </>
  );
}

function renderCourses() {
  render(
    <QueryClientProvider client={createQueryClient()}>
      <Courses />
    </QueryClientProvider>,
  );
}

beforeEach(() => {
  document.cookie = 'XSRF-TOKEN=abc; path=/';
});

afterEach(() => {
  onlineManager.setOnline(true);
});

test('shows loading, then an error after two more attempts, then the data', async () => {
  let isDown = true;
  const read = vi.fn(() =>
    isDown
      ? new HttpResponse(null, { status: 502 })
      : HttpResponse.json({ data: [] }),
  );
  server.use(http.get(COURSES, read));
  renderCourses();

  expect(screen.getByRole('status')).toHaveTextContent('جارٍ التحميل…');
  expect(await screen.findByRole('alert')).toHaveTextContent(
    'الخدمة غير متاحة الآن.',
  );
  expect(read).toHaveBeenCalledTimes(3);

  isDown = false;
  await userEvent.click(screen.getByRole('button', { name: 'إعادة المحاولة' }));

  expect(await screen.findByText('Loaded')).toBeVisible();
});

test.each([404, 409, 429])('reads only once after %i', async (status) => {
  const read = vi.fn(() => new HttpResponse(null, { status }));
  server.use(http.get(COURSES, read));
  renderCourses();

  await screen.findByRole('alert');

  expect(read).toHaveBeenCalledTimes(1);
});

test('reads only once after a timeout', async () => {
  const read = vi.fn(() => HttpResponse.json({ data: [] }));
  server.use(http.get(COURSES, read));
  const spy = vi
    .spyOn(AbortSignal, 'timeout')
    .mockImplementation(() =>
      AbortSignal.abort(new DOMException('', 'TimeoutError')),
    );
  renderCourses();

  expect(await screen.findByRole('alert')).toHaveTextContent('استغرق الطلب');
  expect(spy).toHaveBeenCalledTimes(1);
});

test('fails at once when offline, and does not send the change later', async () => {
  onlineManager.setOnline(false);
  const change = vi.fn(() => HttpResponse.error());
  server.use(
    http.get(COURSES, () => HttpResponse.error()),
    http.post(COURSES, change),
  );
  renderCourses();

  expect(await screen.findByRole('alert')).toHaveTextContent('تعذّر الاتصال.');
  await userEvent.click(screen.getByRole('button', { name: 'Enroll' }));
  expect(await screen.findByText('Not enrolled')).toBeVisible();
  expect(change).toHaveBeenCalledTimes(1);

  server.use(http.get(COURSES, () => HttpResponse.json({ data: [] })));
  onlineManager.setOnline(true);

  expect(await screen.findByText('Loaded')).toBeVisible();
  expect(change).toHaveBeenCalledTimes(1);
});
