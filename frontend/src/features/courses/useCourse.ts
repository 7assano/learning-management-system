import { useQuery } from '@tanstack/react-query';
import { useEffect } from 'react';

import { useSession } from '@/features/auth/session';
import {
  courseQuery,
  enrolledCourseQuery,
} from '@/features/courses/courseQueries';
import { useEnrollment } from '@/features/courses/useEnrollment';

/**
 * A course as this user can see it. An archived course is missing for everyone,
 * but its students still have an enrollment. So a missing course is only
 * unavailable once that is known.
 */
export function useCourse(slug: string) {
  const course = useQuery(courseQuery(slug));
  const session = useSession();
  const user = session.data;
  const enrollment = useEnrollment(slug);

  const isMissing = course.data === null;
  const status = enrollment.enrollment?.course.status;

  // Two answers from different moments can contradict each other when the
  // course was archived or restored in between.
  const isContradiction = isMissing
    ? enrollment.query.data === null || status === 'published'
    : course.data !== undefined &&
      (status === 'archived' || enrollment.isUnavailable);
  const { refetch } = course;
  const { refetch: refetchEnrollment } = enrollment.query;

  // Runs once for each contradiction, so it cannot repeat forever.
  useEffect(() => {
    if (isContradiction) {
      void refetch({ cancelRefetch: false });
      void refetchEnrollment({ cancelRefetch: false });
    }
  }, [isContradiction, refetch, refetchEnrollment]);

  // The student of an archived course gets its outline with the enrollment.
  const active =
    isMissing && enrollment.enrollment?.status === 'active'
      ? enrollment.enrollment
      : undefined;
  const enrolledCourse = useQuery({
    ...enrolledCourseQuery(user?.id, active?.id ?? 0),
    enabled: active !== undefined,
  });

  const isChecking = course.isFetching || enrollment.query.isFetching;
  // Maybe the course was restored after it was missing. See above.
  const isAskingAgain =
    isMissing && !enrollment.enrollment && isContradiction && isChecking;
  const isNoStudent = user !== undefined && !enrollment.isStudent;
  const queries = [
    course,
    ...(isMissing ? [session] : []),
    ...(isMissing && enrollment.isStudent ? [enrollment.query] : []),
    ...(active ? [enrolledCourse] : []),
  ];

  return {
    course,
    enrollment,
    title: course.data?.title ?? enrollment.enrollment?.course.title,
    isUnavailable:
      isMissing &&
      !enrollment.enrollment &&
      !isAskingAgain &&
      (isNoStudent || enrollment.query.data !== undefined),
    isAskingAgain,
    /** Undefined while it is loading, failed or not open to this user. */
    sections: course.data?.sections ?? enrolledCourse.data?.sections,
    /** The request to repeat, first of all one that left nothing to show. */
    failed:
      queries.find((query) => query.error && query.data === undefined) ??
      queries.find((query) => query.error),
    isFetching: isChecking || enrolledCourse.isFetching,
  };
}
