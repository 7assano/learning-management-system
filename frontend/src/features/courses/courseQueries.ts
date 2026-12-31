import { keepPreviousData, queryOptions } from '@tanstack/react-query';

import { handleSessionError } from '@/features/auth/session';
import {
  type CourseFilters,
  fetchCategories,
  fetchCourse,
  fetchCourses,
  fetchEnrolledCourse,
  fetchEnrollment,
  fetchLesson,
  fetchMyCourses,
  lessonRefusal,
  type MyCoursesFilters,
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
    queryFn: ({ signal }) => fetchEnrollment(userId, slug, signal),
  });
}

export function enrolledCourseQuery(
  userId: number | undefined,
  enrollmentId: number,
) {
  return queryOptions({
    queryKey: ['enrolled-courses', userId, enrollmentId],
    queryFn: ({ signal }) => fetchEnrolledCourse(userId, enrollmentId, signal),
  });
}

/** All lists of one user, to forget them when something in them changes. */
export function myCoursesKey(userId: number) {
  return ['my-courses', userId];
}

export function myCoursesQuery(userId: number, filters: MyCoursesFilters) {
  return queryOptions({
    queryKey: [...myCoursesKey(userId), filters],
    queryFn: ({ signal }) => fetchMyCourses(userId, filters, signal),
    // Never the list of another user, who was logged in before.
    placeholderData: (previous, query) =>
      query?.queryKey[1] === userId ? previous : undefined,
  });
}

/** All lessons of one user, to forget them when the enrollment changes. */
export function lessonsKey(userId: number | undefined) {
  return ['lessons', userId ?? 'guest'];
}

/**
 * A refusal is an answer here, not a failure. It replaces a lesson that is
 * already on the page, while a lost connection leaves it there.
 */
export function lessonQuery(userId: number | undefined, id: number) {
  return queryOptions({
    queryKey: [...lessonsKey(userId), id],
    queryFn: async ({ signal, client }) => {
      try {
        return { lesson: await fetchLesson(userId, id, signal) };
      } catch (error) {
        const refusal = lessonRefusal(error);

        if (!refusal) {
          throw error;
        }

        handleSessionError(client, error);

        return { refusal };
      }
    },
  });
}
