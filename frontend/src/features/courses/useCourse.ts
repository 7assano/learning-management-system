import { useQuery } from '@tanstack/react-query';
import { useEffect } from 'react';

import { useSession } from '@/features/auth/session';
import { completionsIn } from '@/features/courses/completions';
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

  // Tells which lessons are completed. The student of an archived course gets
  // the outline from here too.
  const active =
    enrollment.enrollment?.status === 'active'
      ? enrollment.enrollment
      : undefined;
  const enrolledCourse = useQuery({
    ...enrolledCourseQuery(user?.id, active?.id ?? 0),
    enabled: active !== undefined,
  });

  // Cancelled in the meantime, or just enrolled again.
  const isActiveInDoubt = active !== undefined && enrolledCourse.data === null;
  const { refetch: refetchEnrolledCourse } = enrolledCourse;

  useEffect(() => {
    if (isActiveInDoubt) {
      void refetchEnrollment({ cancelRefetch: false });
      void refetchEnrolledCourse({ cancelRefetch: false });
    }
  }, [isActiveInDoubt, refetchEnrollment, refetchEnrolledCourse]);

  const isChecking = course.isFetching || enrollment.query.isFetching;
  // Maybe the course was restored after it was missing. See above.
  const isAskingAgain =
    isMissing && !enrollment.enrollment && isContradiction && isChecking;
  const isNoStudent = user !== undefined && !enrollment.isStudent;
  const queries = [
    course,
    ...(isMissing ? [session] : []),
    ...(isMissing && enrollment.isStudent ? [enrollment.query] : []),
    ...(isMissing && active ? [enrolledCourse] : []),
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
    sections: isMissing
      ? enrolledCourse.data?.course.sections
      : course.data?.sections,
    /** The active enrollment. Undefined when there is none. */
    active,
    /** Problems with it must not keep the student from reading. */
    enrolledCourse,
    completions: enrolledCourse.data
      ? completionsIn(enrolledCourse.data.course.sections)
      : undefined,
    /** The request to repeat, first of all one that left nothing to show. */
    failed:
      queries.find((query) => query.error && query.data === undefined) ??
      queries.find((query) => query.error),
    isFetching: isChecking || (isMissing && enrolledCourse.isFetching),
  };
}
