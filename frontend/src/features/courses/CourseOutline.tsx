import { useTranslation } from 'react-i18next';

import { TextLink } from '@/components/TextLink';
import type { Completions } from '@/features/courses/completions';
import type { LessonSummary, Section } from '@/features/courses/coursesApi';
import { formatDuration } from '@/features/courses/format';
import { lessonPath } from '@/features/courses/lessonPath';

interface CourseOutlineProps {
  slug: string;
  sections: Section[];
  /** The lesson on this page. */
  currentId?: number;
  /** For enrolled students only. */
  completions?: Completions;
}

/** Every lesson is a link: only the server knows who can read it. */
export function CourseOutline({
  slug,
  sections,
  currentId,
  completions,
}: CourseOutlineProps) {
  const { t } = useTranslation();

  return (
    <section aria-labelledby="outline" className="flex flex-col gap-4">
      <h2 id="outline" className="text-lg font-bold">
        {t('course.outline')}
      </h2>
      {sections.length === 0 && <p>{t('course.noSections')}</p>}
      {sections.map((section) => (
        <div
          key={section.id}
          className="flex flex-col gap-3 rounded-lg border border-slate-200 bg-white p-4"
        >
          <h3 className="font-bold wrap-anywhere">
            <bdi>{section.title}</bdi>
          </h3>
          {section.lessons.length === 0 ? (
            <p className="text-slate-600">{t('course.noLessons')}</p>
          ) : (
            <ol className="flex list-inside list-decimal flex-col gap-3">
              {section.lessons.map((lesson) => (
                <Lesson
                  key={lesson.id}
                  slug={slug}
                  lesson={lesson}
                  isCurrent={lesson.id === currentId}
                  isCompleted={Boolean(completions?.get(lesson.id))}
                />
              ))}
            </ol>
          )}
        </div>
      ))}
    </section>
  );
}

interface LessonProps {
  slug: string;
  lesson: LessonSummary;
  isCurrent: boolean;
  isCompleted: boolean;
}

function Lesson({ slug, lesson, isCurrent, isCompleted }: LessonProps) {
  const { t } = useTranslation();

  return (
    <li className="wrap-anywhere">
      <TextLink
        to={lessonPath(slug, lesson.id)}
        dir="auto"
        aria-current={isCurrent ? 'page' : undefined}
        className="aria-[current=page]:font-bold aria-[current=page]:text-slate-900 aria-[current=page]:no-underline"
      >
        {lesson.title}
      </TextLink>
      <div className="flex flex-wrap gap-x-4 text-sm text-slate-600">
        <span>{t(`course.lessonTypes.${lesson.type}`)}</span>
        {lesson.duration_seconds !== null && (
          <span>
            {t('course.duration')}{' '}
            <bdi>{formatDuration(lesson.duration_seconds)}</bdi>
          </span>
        )}
        {isCompleted && (
          <span className="font-medium text-green-800">
            <span aria-hidden="true">✓</span> {t('completion.mark')}
          </span>
        )}
        {lesson.is_preview && (
          <span className="font-medium text-green-800">
            {t('course.preview')}
          </span>
        )}
      </div>
    </li>
  );
}
