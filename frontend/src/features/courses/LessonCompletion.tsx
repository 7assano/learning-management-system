import { type ReactNode, useRef } from 'react';
import { useTranslation } from 'react-i18next';

import { ApiError } from '@/api/ApiError';
import { Button } from '@/components/Button';
import { FormAlert } from '@/components/FormAlert';
import { LoadingState } from '@/components/LoadingState';
import { useFocusFallback } from '@/components/useFocusFallback';
import { useCompletion } from '@/features/courses/useCompletion';
import { errorMessage } from '@/locales/errorMessage';

interface LessonCompletionProps {
  /** Use a key for each user, so nothing here moves to another one. */
  userId: number;
  slug: string;
  enrollmentId: number;
  lessonId: number;
  /** Undefined when it is not known. */
  completedAt: string | null | undefined;
  isCourseComplete: boolean;
  /** The question which lessons are completed. */
  isFetching: boolean;
  error: unknown;
  onRetry: () => void;
}

/** The button of an enrolled student under a lesson. */
export function LessonCompletion({
  completedAt,
  isCourseComplete,
  isFetching,
  error,
  onRetry,
  ...place
}: LessonCompletionProps) {
  const { t } = useTranslation();
  const { isSending, failure, change } = useCompletion(place);
  const section = useRef<HTMLElement>(null);
  useFocusFallback(section);
  const isCompleted = completedAt !== null;

  let content: ReactNode;

  if (completedAt === undefined) {
    content =
      isSending || isFetching ? (
        <LoadingState />
      ) : (
        <>
          <FormAlert>
            {failure?.error instanceof ApiError && failure.error.outcomeUnknown
              ? errorMessage(failure.error, t)
              : error
                ? errorMessage(error, t)
                : t('completion.unknown')}
          </FormAlert>
          <Button
            variant="secondary"
            onClick={() => {
              // This button is about to disappear, and focus with it.
              section.current?.focus({ preventScroll: true });
              onRetry();
            }}
          >
            {t('enrollment.checkStatus')}
          </Button>
        </>
      );
  } else {
    content = (
      <>
        {/* Always here, so that screen readers read a new status. */}
        <p role="status">
          {isSending
            ? t('states.sending')
            : isCompleted
              ? t(isCourseComplete ? 'completion.course' : 'completion.done')
              : t('completion.notDone')}
        </p>
        {failure && failure.isCompleted !== isCompleted && !isSending && (
          <FormAlert>
            {failure.error instanceof ApiError && failure.error.outcomeUnknown
              ? t('completion.notSaved')
              : errorMessage(failure.error, t)}
          </FormAlert>
        )}
        <Button
          variant={isCompleted ? 'secondary' : 'primary'}
          aria-disabled={isSending}
          onClick={() => void change(!isCompleted)}
        >
          {t(isCompleted ? 'completion.undo' : 'completion.complete')}
        </Button>
      </>
    );
  }

  return (
    <section
      ref={section}
      tabIndex={-1}
      aria-label={t('completion.title')}
      className="flex flex-col items-start gap-3 rounded-lg border border-slate-200 bg-white p-4 outline-none"
    >
      {content}
    </section>
  );
}
