import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { useLocation, useParams } from 'react-router';

import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { Markdown } from '@/components/Markdown';
import { PageTitle } from '@/components/PageTitle';
import { TextLink } from '@/components/TextLink';
import { returnHere } from '@/features/auth/authNavigation';
import { useSession } from '@/features/auth/session';
import { isCourseComplete } from '@/features/courses/completions';
import { CourseOutline } from '@/features/courses/CourseOutline';
import { lessonQuery } from '@/features/courses/courseQueries';
import type { Lesson, LessonRefusal } from '@/features/courses/coursesApi';
import { LessonCompletion } from '@/features/courses/LessonCompletion';
import { LessonNavigation } from '@/features/courses/LessonNavigation';
import { LessonVideo } from '@/features/courses/LessonVideo';
import { UnavailablePage } from '@/features/courses/UnavailablePage';
import { useCourse } from '@/features/courses/useCourse';

export function LessonPage() {
  const { slug = '', id = '' } = useParams();

  // The key also loads the outline again, which can have changed.
  return (
    <LessonOfCourse
      key={`${slug}/${id}`}
      slug={slug}
      // No lesson has the ID 0. Number() would also accept "1e0" or "0x1".
      id={/^[1-9]\d*$/.test(id) ? Number(id) : 0}
    />
  );
}

/**
 * The API shows a lesson without saying to which course it belongs. So nothing
 * is asked about the lesson until the outline of the course has it. An older
 * outline is enough for that, because lessons never move to another course.
 */
function LessonOfCourse({ slug, id }: { slug: string; id: number }) {
  const { t } = useTranslation();
  const session = useSession();
  const {
    title,
    isUnavailable,
    sections,
    failed,
    isFetching,
    active,
    enrolledCourse,
    completions,
  } = useCourse(slug);

  const section = sections?.find(({ lessons }) =>
    lessons.some((lesson) => lesson.id === id),
  );
  const summary = section?.lessons.find((lesson) => lesson.id === id);
  const isSessionSettled = session.data !== undefined || session.isError;

  const lesson = useQuery({
    ...lessonQuery(session.data?.id, id),
    enabled: summary !== undefined && isSessionSettled,
  });

  const unavailable = (
    <UnavailablePage
      title={t('lesson.unavailable')}
      description={t('lesson.unavailableReason')}
    >
      <TextLink to={`/courses/${encodeURIComponent(slug)}`}>
        {t('lesson.toCourse')}
      </TextLink>
    </UnavailablePage>
  );

  if (!sections || !section || !summary) {
    if (isUnavailable) {
      return unavailable;
    }

    // An old outline can miss a new lesson, so the new one decides.
    if (isFetching || !isSessionSettled) {
      return <LoadingState />;
    }

    return failed ? (
      <ErrorState error={failed.error} onRetry={() => void failed.refetch()} />
    ) : (
      unavailable
    );
  }

  if (lesson.data?.refusal === 'not_found') {
    return unavailable;
  }

  return (
    <div className="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
      <article className="flex min-w-0 flex-col gap-6">
        <PageTitle>{summary.title}</PageTitle>
        <header className="flex flex-col gap-2">
          <p className="wrap-anywhere">
            <TextLink to={`/courses/${encodeURIComponent(slug)}`} dir="auto">
              {title}
            </TextLink>
          </p>
          <h1 className="text-2xl font-bold wrap-anywhere">
            <bdi>{summary.title}</bdi>
          </h1>
          <p className="text-slate-600 wrap-anywhere">
            {t('lesson.section')} <bdi>{section.title}</bdi>
          </p>
        </header>
        {lesson.data?.lesson ? (
          <LessonContent lesson={lesson.data.lesson} />
        ) : lesson.data ? (
          <Refusal reason={lesson.data.refusal} slug={slug} />
        ) : lesson.error && !lesson.isFetching ? (
          <ErrorState
            error={lesson.error}
            onRetry={() => void lesson.refetch()}
          />
        ) : (
          <LoadingState />
        )}
        {lesson.data?.lesson && active && session.data && (
          <LessonCompletion
            key={session.data.id}
            userId={session.data.id}
            slug={slug}
            enrollmentId={active.id}
            lessonId={id}
            completedAt={completions?.get(id)}
            isCourseComplete={
              completions !== undefined &&
              isCourseComplete(sections, completions)
            }
            isFetching={enrolledCourse.isFetching}
            error={enrolledCourse.error}
            onRetry={() => void enrolledCourse.refetch()}
          />
        )}
        <LessonNavigation
          slug={slug}
          sections={sections}
          currentId={id}
          isCompleted={Boolean(completions?.get(id))}
        />
      </article>
      <CourseOutline
        slug={slug}
        sections={sections}
        currentId={id}
        completions={completions}
      />
    </div>
  );
}

function LessonContent({ lesson }: { lesson: Lesson }) {
  const { t } = useTranslation();
  const hasText = lesson.content !== null && lesson.content.trim() !== '';

  return (
    <>
      {lesson.type === 'video' && (
        <LessonVideo link={lesson.video_url} title={lesson.title} />
      )}
      {hasText ? (
        <Markdown text={lesson.content ?? ''} />
      ) : (
        lesson.type === 'text' && <p>{t('lesson.empty')}</p>
      )}
    </>
  );
}

function Refusal({ reason, slug }: { reason: LessonRefusal; slug: string }) {
  const { t } = useTranslation();
  const location = useLocation();

  return (
    <div className="flex flex-col items-start gap-3 rounded-lg border border-slate-200 bg-white p-4">
      {reason === 'unauthenticated' ? (
        <>
          <p>{t('lesson.loginRequired')}</p>
          <TextLink to="/login" state={returnHere(location)}>
            {t('login.title')}
          </TextLink>
        </>
      ) : (
        <>
          <p>{t('errors.enrollment_required')}</p>
          <TextLink to={`/courses/${encodeURIComponent(slug)}`}>
            {t('lesson.toCourse')}
          </TextLink>
        </>
      )}
    </div>
  );
}
