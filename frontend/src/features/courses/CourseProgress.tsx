import { useTranslation } from 'react-i18next';

import { ButtonLink } from '@/components/ButtonLink';
import { ErrorState } from '@/components/ErrorState';
import {
  type Completions,
  firstIncomplete,
  isCourseComplete,
} from '@/features/courses/completions';
import type { Section } from '@/features/courses/coursesApi';
import { formatDate } from '@/features/courses/format';
import { lessonPath } from '@/features/courses/lessonPath';

interface CourseProgressProps {
  slug: string;
  sections: Section[];
  /** Undefined while it is loading or when it failed. */
  completions: Completions | undefined;
  /** When the student first completed the course. */
  completedAt: string | null;
  error: unknown;
  onRetry: () => void;
}

/** Where an enrolled student goes on, or that nothing is left. */
export function CourseProgress({
  slug,
  sections,
  completions,
  completedAt,
  error,
  onRetry,
}: CourseProgressProps) {
  const { t, i18n } = useTranslation();

  if (!completions) {
    return error ? <ErrorState error={error} onRetry={onRetry} /> : null;
  }

  const next = firstIncomplete(sections, completions);
  const isComplete = isCourseComplete(sections, completions);
  const hasStarted = [...completions.values()].some(Boolean);
  const date = completedAt && formatDate(completedAt, i18n.language);

  if (!next && !isComplete) {
    return null;
  }

  return (
    <div className="flex flex-col items-start gap-3">
      {isComplete && (
        <p className="font-bold text-green-800">{t('completion.course')}</p>
      )}
      {date && (
        <p className="text-slate-600">
          {t(isComplete ? 'completion.completedOn' : 'completion.before', {
            date,
          })}
        </p>
      )}
      {next && (
        <ButtonLink to={lessonPath(slug, next.id)} className="wrap-anywhere">
          {t(hasStarted ? 'completion.continue' : 'completion.start')}{' '}
          <bdi>{next.title}</bdi>
        </ButtonLink>
      )}
    </div>
  );
}
