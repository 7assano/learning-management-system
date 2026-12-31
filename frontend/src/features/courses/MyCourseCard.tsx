import { useTranslation } from 'react-i18next';

import { TextLink } from '@/components/TextLink';
import type { Enrollment } from '@/features/courses/coursesApi';
import { formatDate } from '@/features/courses/format';

export function MyCourseCard({ enrollment }: { enrollment: Enrollment }) {
  const { t, i18n } = useTranslation();
  const { course, progress, completed_at: completedAt } = enrollment;
  const { completed_lessons: completed, total_lessons: total } = progress;

  // The date stays when lessons are added later, so it does not tell this.
  const isComplete = total > 0 && completed >= total;

  return (
    <li className="flex min-w-0 flex-col gap-3 rounded-lg border border-slate-200 bg-white p-4">
      <h3 className="font-bold wrap-anywhere">
        <TextLink to={`/courses/${encodeURIComponent(course.slug)}`} dir="auto">
          {course.title}
        </TextLink>
      </h3>
      {(isComplete || course.status === 'archived') && (
        <ul className="flex flex-wrap gap-2 text-sm font-medium">
          {isComplete && (
            <li className="rounded-full bg-green-100 px-3 py-1 text-green-900">
              {t('myCourses.complete')}
            </li>
          )}
          {course.status === 'archived' && (
            <li className="rounded-full bg-slate-200 px-3 py-1 text-slate-900">
              {t('myCourses.archived')}
            </li>
          )}
        </ul>
      )}
      {total > 0 ? (
        <div className="flex flex-col gap-1">
          <p>
            {t('enrollment.progress', {
              completed,
              total,
              percentage: progress.percentage,
            })}
          </p>
          {/* The text above says the same. */}
          <div
            aria-hidden="true"
            className="h-2 overflow-hidden rounded-full bg-slate-200"
          >
            <div
              className="h-full bg-blue-700"
              style={{ width: `${String(progress.percentage)}%` }}
            />
          </div>
        </div>
      ) : (
        <p>{t('course.noSections')}</p>
      )}
      <p className="text-sm text-slate-600">
        {completedAt
          ? t(isComplete ? 'completion.completedOn' : 'completion.before', {
              date: formatDate(completedAt, i18n.language),
            })
          : t('myCourses.enrolledOn', {
              date: formatDate(enrollment.enrolled_at, i18n.language),
            })}
      </p>
    </li>
  );
}
