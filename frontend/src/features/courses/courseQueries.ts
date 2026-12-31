import { keepPreviousData, queryOptions } from '@tanstack/react-query';

import {
  type CourseFilters,
  fetchCategories,
  fetchCourse,
  fetchCourses,
  fetchEnrollment,
} from '@/features/courses/coursesApi';

export const categoriesQuery = queryOptions({
  queryKey: ['categories'],
  queryFn: ({ signal }) => fetchCategories(signal),
});

export function coursesQuery(filters: CourseFilters) {
  return queryOptions({
    queryKey: ['courses', 'list', filters],
    queryFn: ({ signal }) => fetchCourses(filters, signal),
    placeholderData: keepPreviousData,
  });
}

export function courseQuery(slug: string) {
  return queryOptions({
    queryKey: ['courses', 'details', slug],
    queryFn: ({ signal }) => fetchCourse(slug, signal),
  });
}

/** The key names the user, so a late answer never shows up for someone else. */
export function enrollmentQuery(userId: number | undefined, slug: string) {
  return queryOptions({
    queryKey: ['enrollments', userId, slug],
    queryFn: ({ signal }) => fetchEnrollment(slug, signal),
  });
}
