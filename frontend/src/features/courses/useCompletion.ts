import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { ApiError } from '@/api/ApiError';
import {
  handleSessionError,
  isLoggedInAs,
  recheckSession,
} from '@/features/auth/session';
import {
  courseQuery,
  enrolledCourseQuery,
  enrollmentQuery,
  lessonQuery,
  myCoursesKey,
} from '@/features/courses/courseQueries';
import {
  type EnrolledCourse,
  type LessonCompletion,
  lessonRefusal,
  saveCompletion,
} from '@/features/courses/coursesApi';

interface Place {
  userId: number;
  slug: string;
  enrollmentId: number;
  lessonId: number;
}

interface Failure {
  /** What the user wanted. */
  isCompleted: boolean;
  error: unknown;
}

/**
 * Completes a lesson and undoes it. Nothing changes on the page before the
 * server has answered.
 */
export function useCompletion({ userId, slug, enrollmentId, lessonId }: Place) {
  const client = useQueryClient();
  const [isSending, setIsSending] = useState(false);
  const [failure, setFailure] = useState<Failure>();

  const { queryKey: detailsKey } = enrolledCourseQuery(userId, enrollmentId);
  const { queryKey: enrollmentKey } = enrollmentQuery(userId, slug);

  /** Reads from before the change must not arrive later and undo it. */
  async function cancelReads() {
    await client.cancelQueries({ queryKey: detailsKey });
    await client.cancelQueries({ queryKey: enrollmentKey });
  }

  function store({ lesson, enrollment }: LessonCompletion) {
    client.setQueryData(
      detailsKey,
      (old) =>
        old && {
          ...withCompletion(old, lesson.id, lesson.completed_at),
          completed_at: enrollment.completed_at,
          progress: enrollment.progress,
        },
    );
    client.setQueryData(enrollmentKey, (old) =>
      old && old !== 'unavailable'
        ? {
            ...old,
            completed_at: enrollment.completed_at,
            progress: enrollment.progress,
          }
        : old,
    );
  }

  async function change(isCompleted: boolean): Promise<void> {
    if (isSending) return;

    setIsSending(true);
    setFailure(undefined);

    try {
      const saved = await saveCompletion(userId, lessonId, isCompleted);
      await cancelReads();

      if (isLoggedInAs(client, userId)) {
        if (saved.enrollment.id === enrollmentId) {
          store(saved);
        } else {
          // Another tab has logged in as someone else, who got this answer.
          await recheckSession(client);
        }
      }
    } catch (error) {
      setFailure({ isCompleted, error });
      handleSessionError(client, error);

      if (error instanceof ApiError && error.outcomeUnknown) {
        await cancelReads();

        // Only a new answer tells whether the lesson is completed.
        if (isLoggedInAs(client, userId)) {
          client.setQueryData(
            detailsKey,
            (old) => old && withCompletion(old, lessonId, undefined),
          );
        }
      } else if (lessonRefusal(error)) {
        void client.invalidateQueries({ queryKey: courseQuery(slug).queryKey });
        void client.invalidateQueries({
          queryKey: lessonQuery(userId, lessonId).queryKey,
        });
      }
    } finally {
      // When it is somebody else now, this data is gone already.
      if (isLoggedInAs(client, userId)) {
        void client.invalidateQueries({ queryKey: detailsKey });
        void client.invalidateQueries({ queryKey: enrollmentKey });
      }

      client.removeQueries({ queryKey: myCoursesKey(userId) });
      setIsSending(false);
    }
  }

  return { isSending, failure, change };
}

function withCompletion(
  enrolled: EnrolledCourse,
  lessonId: number,
  completedAt: string | null | undefined,
): EnrolledCourse {
  return {
    ...enrolled,
    course: {
      ...enrolled.course,
      sections: enrolled.course.sections.map((section) => ({
        ...section,
        lessons: section.lessons.map((lesson) =>
          lesson.id === lessonId
            ? { ...lesson, completed_at: completedAt }
            : lesson,
        ),
      })),
    },
  };
}
