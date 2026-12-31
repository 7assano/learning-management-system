import { useTranslation } from 'react-i18next';

import type { CourseSummary } from '@/features/courses/coursesApi';
import { formatDate } from '@/features/courses/format';

export function CourseFacts({ course }: { course: CourseSummary }) {
  const { t, i18n } = useTranslation();
  const facts = [
    [t('course.category'), course.category.name],
    [t('course.instructor'), course.instructor.name],
    [t('course.published'), formatDate(course.published_at, i18n.language)],
  ];

  return (
    <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
      {facts.map(([label, value]) => (
        <div key={label} className="contents">
          <dt className="text-slate-600">{label}</dt>
          <dd className="min-w-0 wrap-anywhere">
            <bdi>{value}</bdi>
          </dd>
        </div>
      ))}
    </dl>
  );
}
