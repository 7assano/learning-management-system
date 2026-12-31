import { useQuery } from '@tanstack/react-query';
import { type MouseEvent, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSearchParams } from 'react-router';

import { ApiError } from '@/api/ApiError';
import { ErrorState } from '@/components/ErrorState';
import { FormAlert } from '@/components/FormAlert';
import { LoadingState } from '@/components/LoadingState';
import { PageTitle } from '@/components/PageTitle';
import { TextLink } from '@/components/TextLink';
import { CourseCard } from '@/features/courses/CourseCard';
import { CourseFilterForm } from '@/features/courses/CourseFilterForm';
import { readFilters, toSearchParams } from '@/features/courses/courseFilters';
import { coursesQuery } from '@/features/courses/courseQueries';
import { opensElsewhere } from '@/features/courses/opensElsewhere';
import { Pagination } from '@/features/courses/Pagination';

/** Published courses. The address holds the filters and the page. */
export function CatalogPage() {
  const { t } = useTranslation();
  const [params, setParams] = useSearchParams();
  const filters = readFilters(params);
  const courses = useQuery(coursesQuery(filters));
  const resultsHeading = useRef<HTMLHeadingElement>(null);

  const [clearings, setClearings] = useState(0);

  // For links that can be gone on the new page.
  const focusResults = () => {
    resultsHeading.current?.focus({ preventScroll: true });
  };

  const clearFilters = (
    <TextLink
      to={{ search: '' }}
      onClick={(event: MouseEvent) => {
        if (!opensElsewhere(event)) {
          focusResults();
          setClearings(clearings + 1);
        }
      }}
    >
      {t('catalog.clearFilters')}
    </TextLink>
  );

  const page = courses.data;
  const hasFilters = filters.search !== '' || filters.category !== '';

  return (
    <div className="flex flex-col gap-6">
      <PageTitle>{t('catalog.title')}</PageTitle>
      <h1 className="text-2xl font-bold">{t('catalog.title')}</h1>
      <CourseFilterForm
        // Starting again also empties a text that was not sent yet.
        key={clearings}
        filters={filters}
        onChange={(changed) => {
          setParams(toSearchParams({ ...changed, page: 1 }), {
            preventScrollReset: true,
            // The arrow keys go through the categories one by one. Back should
            // not do that too.
            replace:
              filters.category !== '' && filters.category !== changed.category,
          });
        }}
      />
      <section aria-labelledby="results" className="flex flex-col gap-4">
        <div className="flex flex-wrap items-baseline justify-between gap-x-4">
          <h2
            id="results"
            ref={resultsHeading}
            tabIndex={-1}
            className="text-lg font-bold outline-none"
          >
            {t('catalog.latest')}
          </h2>
          {/* Always here, so that screen readers read a new number. */}
          <p role="status" className="text-slate-600">
            {page && t('catalog.count', { count: page.meta.total })}
          </p>
        </div>
        {page ? (
          <div
            aria-busy={courses.isPlaceholderData}
            className={`flex flex-col gap-6 ${courses.isPlaceholderData ? 'opacity-60' : ''}`}
          >
            {page.data.length > 0 ? (
              <>
                <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                  {page.data.map((course) => (
                    <CourseCard key={course.id} course={course} />
                  ))}
                </ul>
                {/* Until the new list is here, these would lead to wrong pages. */}
                {!courses.isPlaceholderData && (
                  <Pagination
                    current={page.meta.current_page}
                    last={page.meta.last_page}
                    searchFor={(number) =>
                      toSearchParams({ ...filters, page: number }).toString()
                    }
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
                      to={{
                        search: toSearchParams({
                          ...filters,
                          page: 1,
                        }).toString(),
                      }}
                      onClick={(event) => {
                        if (!opensElsewhere(event)) focusResults();
                      }}
                    >
                      {t('catalog.firstPage')}
                    </TextLink>
                  </>
                ) : hasFilters ? (
                  <>
                    <p>{t('catalog.noMatches')}</p>
                    {clearFilters}
                  </>
                ) : (
                  <p>{t('catalog.empty')}</p>
                )}
              </div>
            )}
          </div>
        ) : courses.error ? (
          isRefusedFilter(courses.error) ? (
            <div className="flex flex-col items-start gap-3">
              <FormAlert>
                {Object.values(courses.error.fieldErrors).flat().join(' ')}
              </FormAlert>
              {clearFilters}
            </div>
          ) : (
            <ErrorState
              error={courses.error}
              onRetry={() => void courses.refetch()}
            />
          )
        ) : (
          <LoadingState />
        )}
      </section>
    </div>
  );
}

/** An address can hold a longer text than the search field accepts. */
function isRefusedFilter(error: unknown): error is ApiError {
  return (
    error instanceof ApiError &&
    error.code === 'validation_failed' &&
    Object.keys(error.fieldErrors).length > 0
  );
}
