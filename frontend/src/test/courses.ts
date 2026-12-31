import { HttpResponse } from 'msw';

import type { Paginated } from '@/api/types';
import type {
  Course,
  CourseSummary,
  EnrolledCourse,
  Enrollment,
} from '@/features/courses/coursesApi';

export const COURSES = '/api/v1/courses';
export const CATEGORIES = '/api/v1/categories';
export const PHP = `${COURSES}/php`;
/** The active enrollment, with the outline of the course. */
export const PHP_ENROLLED = '/api/v1/me/enrollments/3';
export const PHP_ENROLLMENT = `${PHP}/enrollment`;

export const programming = { id: 1, name: 'البرمجة', slug: 'programming' };
export const design = { id: 2, name: 'التصميم', slug: 'design' };

export const phpSummary: CourseSummary = {
  id: 7,
  title: 'أساسيات PHP',
  slug: 'php',
  category: programming,
  instructor: { name: 'Omar' },
  published_at: '2026-03-05T12:00:00.000000Z',
};

export const php: Course = {
  ...phpSummary,
  description: 'السطر الأول\n<b>السطر الثاني</b>',
  sections: [
    {
      id: 1,
      title: 'البداية',
      lessons: [
        {
          id: 1,
          title: 'المقدمة',
          type: 'video',
          duration_seconds: 245,
          is_preview: true,
        },
        {
          id: 2,
          title: 'المتغيرات',
          type: 'text',
          duration_seconds: null,
          is_preview: false,
        },
      ],
    },
    { id: 2, title: 'قسم فارغ', lessons: [] },
  ],
};

export const enrolled: Enrollment = {
  id: 3,
  status: 'active',
  enrolled_at: '2026-04-01T08:00:00.000000Z',
  completed_at: null,
  progress: { completed_lessons: 1, total_lessons: 2, percentage: 50 },
  course: { id: 7, title: 'أساسيات PHP', slug: 'php', status: 'published' },
};
export const cancelled: Enrollment = { ...enrolled, status: 'cancelled' };

/** The course with the dates on which the student completed its lessons. */
export function details(
  completed: number[] = [1],
  enrollment = enrolled,
  course = php,
): EnrolledCourse {
  const total = course.sections.flatMap(({ lessons }) => lessons).length;

  return {
    ...enrollment,
    progress: progressOf(completed.length, total),
    course: {
      ...enrollment.course,
      sections: course.sections.map((section) => ({
        ...section,
        lessons: section.lessons.map((lesson) => ({
          ...lesson,
          completed_at: completed.includes(lesson.id)
            ? '2026-04-02T08:00:00.000000Z'
            : null,
        })),
      })),
    },
  };
}

export function progressOf(completed: number, total: number) {
  return {
    completed_lessons: completed,
    total_lessons: total,
    percentage: total === 0 ? 0 : Math.floor((completed * 100) / total),
  };
}

export function archived(enrollment: Enrollment): Enrollment {
  return {
    ...enrollment,
    course: { ...enrollment.course, status: 'archived' },
  };
}

export const data = (value: unknown, status = 200) =>
  HttpResponse.json({ data: value }, { status });

export const failure = (status: number, code: string, errors?: object) =>
  HttpResponse.json({ code, message: 'English', errors }, { status });

export function pageOf(
  courses: CourseSummary[],
  { current = 1, last = 1, total = courses.length } = {},
) {
  return HttpResponse.json({
    data: courses,
    links: { first: null, last: null, prev: null, next: null },
    meta: {
      current_page: current,
      from: null,
      last_page: last,
      per_page: 20,
      to: null,
      total,
    },
  } satisfies Paginated<CourseSummary>);
}
