import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import { ApiError } from '@/api/ApiError';
import {
  handleSessionError,
  isLoggedInAs,
  useSession,
} from '@/features/auth/session';
import {
  courseQuery,
  enrollmentQuery,
  lessonsKey,
  myCoursesKey,
} from '@/features/courses/courseQueries';
import {
  cancelEnrollment,
  enroll,
  isNotFound,
} from '@/features/courses/coursesApi';

type Action = 'enroll' | 'cancel';

interface Failure {
  action: Action;
  error: unknown;
  userId: number;
}

/** The enrollment of the logged-in student in one course, and its changes. */
export function useEnrollment(slug: string) {
  const client = useQueryClient();
  const { data: user } = useSession();
  const isStudent = user?.roles.includes('student') ?? false;
  const query = useQuery({
    ...enrollmentQuery(user?.id, slug),
    enabled: isStudent,
  });
  const isUnavailable = query.data === 'unavailable';
  const enrollment = query.data === 'unavailable' ? null : query.data;
  const [sendingFor, setSendingFor] = useState<number>();
  const isSending = user != null && sendingFor === user.id;
  const [failure, setFailure] = useState<Failure>();

  // Nothing to report any more when the enrollment is as the user wanted it
  // after all, or when somebody else is logged in.
  const isDone =
    enrollment !== undefined &&
    (enrollment?.status === 'active') === (failure?.action === 'enroll');

  if (failure && (isDone || failure.userId !== user?.id)) {
    setFailure(undefined);
  }

  async function change(action: Action): Promise<void> {
    if (isSending || !user) return;

    const { queryKey } = enrollmentQuery(user.id, slug);

    setSendingFor(user.id);
    setFailure(undefined);

    try {
      if (action === 'enroll') {
        const enrolled = await enroll(user.id, slug);

        // A read from before the change must not arrive later and undo it.
        await client.cancelQueries({ queryKey });

        if (isLoggedInAs(client, user.id)) {
          client.setQueryData(queryKey, enrolled);
        }
      } else {
        await cancelEnrollment(user.id, slug);
        await client.cancelQueries({ queryKey });

        if (enrollment && isLoggedInAs(client, user.id)) {
          client.setQueryData(queryKey, { ...enrollment, status: 'cancelled' });
        }

        // The course can have been archived in the meantime.
        void client.invalidateQueries({ queryKey });
      }
    } catch (error) {
      setFailure({ action, error, userId: user.id });
      handleSessionError(client, error);

      if (error instanceof ApiError && error.outcomeUnknown) {
        // Drops the old status: only a new answer tells what happened.
        await client.resetQueries({ queryKey });
      } else if (isNotFound(error)) {
        await Promise.all([
          client.invalidateQueries({ queryKey }),
          client.invalidateQueries({ queryKey: courseQuery(slug).queryKey }),
        ]);
      }
    } finally {
      // Being enrolled decides which lessons the student can read.
      client.removeQueries({ queryKey: lessonsKey(user.id) });
      client.removeQueries({ queryKey: myCoursesKey(user.id) });

      // Somebody else can be sending by now.
      setSendingFor((id) => (id === user.id ? undefined : id));
    }
  }

  return {
    isStudent,
    query,
    enrollment,
    /** The course is missing for this student. */
    isUnavailable,
    isSending,
    error: failure?.error,
    change,
  };
}
