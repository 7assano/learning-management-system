import { TextLink } from '@/components/TextLink';
import { CourseFacts } from '@/features/courses/CourseFacts';
import type { CourseSummary } from '@/features/courses/coursesApi';

export function CourseCard({ course }: { course: CourseSummary }) {
  return (
    <li className="flex min-w-0 flex-col gap-3 rounded-lg border border-slate-200 bg-white p-4">
      <h3 className="font-bold wrap-anywhere">
        <TextLink to={`/courses/${course.slug}`} dir="auto">
          {course.title}
        </TextLink>
      </h3>
      <CourseFacts course={course} />
    </li>
  );
}
