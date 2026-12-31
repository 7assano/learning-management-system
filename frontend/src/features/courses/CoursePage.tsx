import { useTranslation } from 'react-i18next';
import { useParams } from 'react-router';

import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { PageTitle } from '@/components/PageTitle';
import { TextLink } from '@/components/TextLink';
import { CourseFacts } from '@/features/courses/CourseFacts';
import { CourseOutline } from '@/features/courses/CourseOutline';
import { EnrollmentPanel } from '@/features/courses/EnrollmentPanel';
import { UnavailablePage } from '@/features/courses/UnavailablePage';
import { useCourse } from '@/features/courses/useCourse';

export function CoursePage() {
  const { slug = '' } = useParams();

  // The key keeps errors and open questions from moving to another course.
  return <CourseContent key={slug} slug={slug} />;
}

function CourseContent({ slug }: { slug: string }) {
  const { t } = useTranslation();
  const {
    course,
    enrollment,
    title,
    isUnavailable,
    isAskingAgain,
    sections,
    failed,
    isFetching,
  } = useCourse(slug);

  if (course.data === undefined) {
    return course.error ? (
      <ErrorState error={course.error} onRetry={() => void course.refetch()} />
    ) : (
      <LoadingState />
    );
  }

  if (isAskingAgain) {
    return <LoadingState />;
  }

  if (isUnavailable) {
    return (
      <UnavailablePage
        title={t('course.unavailable')}
        description={t('course.unavailableReason')}
      >
        <TextLink to="/courses">{t('home.browse')}</TextLink>
      </UnavailablePage>
    );
  }

  const details = course.data;
  const isStudentOfArchived =
    !details && enrollment.enrollment?.status === 'active';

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
      {sections ? (
        <CourseOutline slug={slug} sections={sections} />
      ) : (
        isStudentOfArchived &&
        (isFetching ? (
          <LoadingState />
        ) : (
          failed && (
            <ErrorState
              error={failed.error}
              onRetry={() => void failed.refetch()}
            />
          )
        ))
      )}
    </div>
  );
}
