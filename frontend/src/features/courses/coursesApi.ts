import { ApiError } from '@/api/ApiError';
import { api } from '@/api/client';
import type { Paginated, Resource } from '@/api/types';

export interface Category {
  id: number;
  name: string;
  slug: string;
}

export interface CourseSummary {
  id: number;
  title: string;
  slug: string;
  category: Category;
  instructor: { name: string };
  published_at: string;
}

export interface LessonSummary {
  id: number;
  title: string;
  type: 'text' | 'video';
  duration_seconds: number | null;
  is_preview: boolean;
}

export interface Section {
  id: number;
  title: string;
  lessons: LessonSummary[];
}

export interface Course extends CourseSummary {
  description: string | null;
  sections: Section[];
}

export interface Enrollment {
  id: number;
  status: 'active' | 'cancelled';
  enrolled_at: string;
  /** The first completion. Lessons added later can lower the progress again. */
  completed_at: string | null;
  progress: {
    completed_lessons: number;
    total_lessons: number;
    percentage: number;
  };
  course: {
    id: number;
    title: string;
    slug: string;
    /** Students never see an enrollment in a draft. */
    status: 'published' | 'archived';
  };
}

/** An active enrollment with the outline of its course. */
export interface EnrolledCourse extends Enrollment {
  course: Enrollment['course'] & {
    sections: (Omit<Section, 'lessons'> & {
      lessons: (LessonSummary & {
        /** Undefined after a change whose answer was lost. */
        completed_at?: string | null;
      })[];
    })[];
  };
}

/** The answer to a completed lesson, or to one that is not completed now. */
export interface LessonCompletion {
  lesson: { id: number; completed_at: string | null };
  enrollment: Pick<Enrollment, 'id' | 'completed_at' | 'progress'>;
}

export interface MyCoursesFilters {
  status: Enrollment['status'];
  page: number;
}

export interface Lesson extends LessonSummary {
  /** Markdown written by the instructor. Show it with <Markdown> only. */
  content: string | null;
  /** Any address on the web. Use videoSource() before showing it. */
  video_url: string | null;
}

/** Why the API does not show a lesson. */
export type LessonRefusal =
  'not_found' | 'unauthenticated' | 'enrollment_required';

export interface CourseFilters {
  search: string;
  category: string;
  page: number;
}

/**
 * The slug comes from the address bar. Without encoding, "../auth/me" would
 * reach another part of the API.
 */
function coursePath(slug: string): `/courses/${string}` {
  return `/courses/${encodeURIComponent(slug)}`;
}

export async function fetchCategories(
  signal?: AbortSignal,
): Promise<Category[]> {
  const { data } = await api.get<Resource<Category[]>>('/categories', {
    signal,
  });

  return data;
}

export function fetchCourses(
  { search, category, page }: CourseFilters,
  signal?: AbortSignal,
): Promise<Paginated<CourseSummary>> {
  return api.get('/courses', {
    query: {
      search: search || undefined,
      category: category || undefined,
      page,
    },
    signal,
  });
}

/** Null when the course is missing, which includes drafts and archived ones. */
export function fetchCourse(
  slug: string,
  signal?: AbortSignal,
): Promise<Course | null> {
  return unlessMissing(async () => {
    const { data } = await api.get<Resource<Course>>(coursePath(slug), {
      signal,
    });

    return data;
  }, null);
}

/**
 * Null when the student never enrolled. "unavailable" when the course is
 * missing for this student.
 */
export function fetchEnrollment(
  userId: number | undefined,
  slug: string,
  signal?: AbortSignal,
): Promise<Enrollment | null | 'unavailable'> {
  return unlessMissing(async () => {
    const { data } = await api.get<Resource<Enrollment | null>>(
      `${coursePath(slug)}/enrollment`,
      { signal, userId },
    );

    return data;
  }, 'unavailable' as const);
}

export function fetchMyCourses(
  userId: number,
  filters: MyCoursesFilters,
  signal?: AbortSignal,
): Promise<Paginated<Enrollment>> {
  return api.get<Paginated<Enrollment>>('/me/enrollments', {
    query: { ...filters },
    signal,
    userId,
  });
}

/** Repeating it changes nothing. */
export async function saveCompletion(
  userId: number,
  lessonId: number,
  isCompleted: boolean,
): Promise<LessonCompletion> {
  const path = `/lessons/${String(lessonId)}/completion` as const;
  const { data } = await (isCompleted
    ? api.put<Resource<LessonCompletion>>(path, { userId })
    : api.delete<Resource<LessonCompletion>>(path, { userId }));

  return data;
}

/**
 * The outline of a course for its active student, also when it is archived.
 * It tells which lessons are completed.
 */
export function fetchEnrolledCourse(
  userId: number | undefined,
  enrollmentId: number,
  signal?: AbortSignal,
): Promise<EnrolledCourse | null> {
  return unlessMissing(async () => {
    const { data } = await api.get<Resource<EnrolledCourse>>(
      `/me/enrollments/${String(enrollmentId)}`,
      { signal, userId },
    );

    return data;
  }, null);
}

export async function fetchLesson(
  userId: number | undefined,
  id: number,
  signal?: AbortSignal,
): Promise<Lesson> {
  const { data } = await api.get<Resource<Lesson>>(`/lessons/${String(id)}`, {
    signal,
    userId,
  });

  return data;
}

export function lessonRefusal(error: unknown): LessonRefusal | undefined {
  const refusals: LessonRefusal[] = [
    'not_found',
    'unauthenticated',
    'enrollment_required',
  ];

  return error instanceof ApiError
    ? refusals.find((code) => code === error.code)
    : undefined;
}

/** Also brings back a cancelled enrollment. Repeating it changes nothing. */
export async function enroll(
  userId: number,
  slug: string,
): Promise<Enrollment> {
  const { data } = await api.post<Resource<Enrollment>>(
    `${coursePath(slug)}/enrollment`,
    { userId },
  );

  return data;
}

/** Keeps the progress. Repeating it changes nothing. */
export async function cancelEnrollment(
  userId: number,
  slug: string,
): Promise<void> {
  await api.delete<undefined>(`${coursePath(slug)}/enrollment`, { userId });
}

/**
 * A missing course is an answer here, not a failure. Unlike an error, it stays
 * on the page while it is checked again.
 */
async function unlessMissing<T, M>(
  read: () => Promise<T>,
  missing: M,
): Promise<T | M> {
  try {
    return await read();
  } catch (error) {
    if (isNotFound(error)) {
      return missing;
    }

    throw error;
  }
}

export function isNotFound(error: unknown): boolean {
  return error instanceof ApiError && error.code === 'not_found';
}
