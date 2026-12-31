import { useTranslation } from 'react-i18next';

import { ButtonLink } from '@/components/ButtonLink';
import { TextLink } from '@/components/TextLink';
import type { Section } from '@/features/courses/coursesApi';
import { lessonPath } from '@/features/courses/lessonPath';

interface LessonNavigationProps {
  slug: string;
  sections: Section[];
  currentId: number;
  /** The student has completed this one, so the next one is what to do. */
  isCompleted: boolean;
}

/** The lessons before and after this one, also in other sections. */
export function LessonNavigation({
  slug,
  sections,
  currentId,
  isCompleted,
}: LessonNavigationProps) {
  const { t } = useTranslation();
  const lessons = sections.flatMap((section) => section.lessons);
  const index = lessons.findIndex((lesson) => lesson.id === currentId);
  const neighbours = [
    {
      label: t('lesson.previous'),
      lesson: lessons[index - 1],
      Link: TextLink,
    },
    {
      label: t('lesson.next'),
      lesson: lessons[index + 1],
      Link: isCompleted ? ButtonLink : TextLink,
    },
  ];

  if (lessons.length < 2) {
    return null;
  }

  return (
    <nav
      aria-label={t('lesson.navigation')}
      className="flex flex-wrap items-center justify-between gap-4 border-t border-slate-200 pt-4"
    >
      {neighbours.map(
        ({ label, lesson, Link }) =>
          lesson && (
            <Link
              key={label}
              to={lessonPath(slug, lesson.id)}
              className="wrap-anywhere"
            >
              {label} <bdi>{lesson.title}</bdi>
            </Link>
          ),
      )}
    </nav>
  );
}
