import { useQuery } from '@tanstack/react-query';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { useParams } from 'react-router';

import { ErrorState } from '@/components/ErrorState';
import { focusContent } from '@/components/focusContent';
import { LoadingState } from '@/components/LoadingState';
import { PageTitle } from '@/components/PageTitle';
import { StatusPage } from '@/components/StatusPage';
import { TextLink } from '@/components/TextLink';
import { useSession } from '@/features/auth/session';
import { CourseFacts } from '@/features/courses/CourseFacts';
import { CourseOutline } from '@/features/courses/CourseOutline';
import { courseQuery } from '@/features/courses/courseQueries';
import { EnrollmentPanel } from '@/features/courses/EnrollmentPanel';
import { useEnrollment } from '@/features/courses/useEnrollment';

export function CoursePage() {
  const { slug = '' } = useParams();

  // The key keeps errors and open questions from moving to another course.
  return <CourseContent key={slug} slug={slug} />;
}

/**
 * An archived course is missing for everyone, but its students still have an
 * enrollment. So a missing course is only unavailable once that is known.
 */
function CourseContent({ slug }: { slug: string }) {
  const { t } = useTranslation();
  const course = useQuery(courseQuery(slug));
  const { data: user } = useSession();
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

  if (course.data === undefined) {
    return course.error ? (
      <ErrorState error={course.error} onRetry={() => void refetch()} />
    ) : (
      <LoadingState />
    );
  }

  if (isMissing && !enrollment.enrollment) {
    // Maybe the course was restored after it was missing. See above.
    if (isContradiction && (course.isFetching || enrollment.query.isFetching)) {
      return <LoadingState />;
    }

    const isNoStudent = user !== undefined && !enrollment.isStudent;

    if (isNoStudent || enrollment.query.data !== undefined) {
      return <UnavailablePage />;
    }
  }

  const details = course.data;
  const title = details?.title ?? enrollment.enrollment?.course.title;

  return (
    <div className="flex flex-col gap-6">
      {title !== undefined && (
        <>
          <PageTitle>{title}</PageTitle>
          <h1 className="text-2xl font-bold wrap-anywhere">
            <bdi>{title}</bdi>
          </h1>
        </>
      )}
      {details && <CourseFacts course={details} />}
      <EnrollmentPanel enrollment={enrollment} />
      {details?.description && (
        <section aria-labelledby="description">
          <h2 id="description" className="mb-2 text-lg font-bold">
            {t('course.description')}
          </h2>
          <p dir="auto" className="wrap-anywhere whitespace-pre-line">
            {details.description}
          </p>
        </section>
      )}
      {details && <CourseOutline sections={details.sections} />}
    </div>
  );
}

function UnavailablePage() {
  const { t } = useTranslation();

  // The page can replace the button that the user just pressed.
  useEffect(() => {
    if (document.activeElement === document.body) {
      focusContent();
    }
  }, []);

  return (
    <StatusPage
      title={t('course.unavailable')}
      description={t('course.unavailableReason')}
    >
      <TextLink to="/courses">{t('home.browse')}</TextLink>
    </StatusPage>
  );
}
