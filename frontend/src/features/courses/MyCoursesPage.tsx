import { useQuery } from '@tanstack/react-query';
import { useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { useSearchParams } from 'react-router';

import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { PageTitle } from '@/components/PageTitle';
import { StatusPage } from '@/components/StatusPage';
import { TextLink } from '@/components/TextLink';
import { useSession } from '@/features/auth/session';
import { readPage } from '@/features/courses/courseFilters';
import { myCoursesQuery } from '@/features/courses/courseQueries';
import type { Enrollment } from '@/features/courses/coursesApi';
import { MyCourseCard } from '@/features/courses/MyCourseCard';
import { opensElsewhere } from '@/features/courses/opensElsewhere';
import { Pagination } from '@/features/courses/Pagination';

type Status = Enrollment['status'];

const STATUSES: Status[] = ['active', 'cancelled'];

/** The courses of a student. The address holds the status and the page. */
export function MyCoursesPage() {
  const { t } = useTranslation();
  const { data: user } = useSession();

  if (!user) {
    return null;
  }

  return user.roles.includes('student') ? (
    <MyCourses userId={user.id} />
  ) : (
    <StatusPage
      title={t('myCourses.title')}
      description={t('myCourses.studentsOnly')}
    >
      <TextLink to="/courses">{t('home.browse')}</TextLink>
    </StatusPage>
  );
}

function searchFor(status: Status, page: number): string {
  const params = new URLSearchParams();

  if (status !== 'active') params.set('status', status);
  if (page > 1) params.set('page', String(page));

  return params.toString();
}

function MyCourses({ userId }: { userId: number }) {
  const { t } = useTranslation();
  const [params] = useSearchParams();
  const status = params.get('status') === 'cancelled' ? 'cancelled' : 'active';
  const courses = useQuery(
    myCoursesQuery(userId, { status, page: readPage(params) }),
  );
  const heading = useRef<HTMLHeadingElement>(null);
  const page = courses.data;

  // For links that can be gone on the new page.
  const focusResults = () => {
    heading.current?.focus({ preventScroll: true });
  };

  return (
    <div className="flex flex-col gap-6">
      <PageTitle>{t('myCourses.title')}</PageTitle>
      <h1 className="text-2xl font-bold">{t('myCourses.title')}</h1>
      <nav aria-label={t('myCourses.filter')} className="flex flex-wrap gap-6">
        {STATUSES.map((value) => (
          <TextLink
            key={value}
            to={{ search: searchFor(value, 1) }}
            aria-current={value === status ? 'page' : undefined}
            className="aria-[current=page]:font-bold aria-[current=page]:text-slate-900 aria-[current=page]:no-underline"
          >
            {t(`myCourses.${value}`)}
          </TextLink>
        ))}
      </nav>
      <section aria-labelledby="results" className="flex flex-col gap-4">
        <div className="flex flex-wrap items-baseline justify-between gap-x-4">
          <h2
            id="results"
            ref={heading}
            tabIndex={-1}
            className="text-lg font-bold outline-none"
          >
            {t(`myCourses.${status}`)}
          </h2>
          {/* Always here, so that screen readers read a new number. */}
          <p role="status" className="text-slate-600">
            {page &&
              !courses.isPlaceholderData &&
              t('catalog.count', { count: page.meta.total })}
          </p>
        </div>
        {page ? (
          <div
            aria-busy={courses.isPlaceholderData}
            className={`flex flex-col gap-6 ${courses.isPlaceholderData ? 'opacity-60' : ''}`}
          >
            {page.data.length > 0 ? (
              <>
                <ul className="grid gap-4 sm:grid-cols-2">
                  {page.data.map((enrollment) => (
                    <MyCourseCard key={enrollment.id} enrollment={enrollment} />
                  ))}
                </ul>
                {/* Until the new list is here, these would lead to wrong pages. */}
                {!courses.isPlaceholderData && (
                  <Pagination
                    current={page.meta.current_page}
                    last={page.meta.last_page}
                    searchFor={(number) => searchFor(status, number)}
                    onChange={focusResults}
                  />
                )}
              </>
            ) : (
              <div className="flex flex-col items-center gap-3 py-10 text-center">
                {page.meta.total > 0 ? (
                  <>
                    <p>{t('catalog.pastLastPage')}</p>
                    <TextLink
                      to={{ search: searchFor(status, 1) }}
                      onClick={(event) => {
                        if (!opensElsewhere(event)) focusResults();
                      }}
                    >
                      {t('catalog.firstPage')}
                    </TextLink>
                  </>
                ) : (
                  <>
                    <p>
                      {t(
                        status === 'active'
                          ? 'myCourses.noActive'
                          : 'myCourses.noCancelled',
                      )}
                    </p>
                    <TextLink to="/courses">{t('home.browse')}</TextLink>
                  </>
                )}
              </div>
            )}
          </div>
        ) : courses.error ? (
          <ErrorState
            error={courses.error}
            onRetry={() => void courses.refetch()}
          />
        ) : (
          <LoadingState />
        )}
      </section>
    </div>
  );
}
