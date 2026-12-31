import { lazy, Suspense } from 'react';

import { LoadingState } from '@/components/LoadingState';

const LessonPage = lazy(async () => {
  const { LessonPage: page } = await import('@/features/courses/LessonPage');

  return { default: page };
});

/** In a file of its own, because only lessons need the Markdown packages. */
export function LazyLessonPage() {
  return (
    <Suspense fallback={<LoadingState />}>
      <LessonPage />
    </Suspense>
  );
}
