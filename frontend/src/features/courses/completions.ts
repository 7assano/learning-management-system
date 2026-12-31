import type { LessonSummary, Section } from '@/features/courses/coursesApi';

/**
 * When the student completed each lesson, or null. A lesson that is undefined
 * or missing here is one that nobody knows about at the moment.
 */
export type Completions = ReadonlyMap<number, string | null | undefined>;

export function completionsIn(
  sections: readonly {
    lessons: readonly { id: number; completed_at?: string | null }[];
  }[],
): Completions {
  return new Map(
    sections.flatMap(({ lessons }) =>
      lessons.map((lesson) => [lesson.id, lesson.completed_at] as const),
    ),
  );
}

/** Where the student goes on. Undefined when no lesson is left. */
export function firstIncomplete(
  sections: readonly Section[],
  completions: Completions,
): LessonSummary | undefined {
  return sections
    .flatMap(({ lessons }) => lessons)
    .find((lesson) => !completions.get(lesson.id));
}

/** A course without lessons is never complete. The API says the same. */
export function isCourseComplete(
  sections: readonly Section[],
  completions: Completions,
): boolean {
  return (
    sections.some(({ lessons }) => lessons.length > 0) &&
    firstIncomplete(sections, completions) === undefined
  );
}
