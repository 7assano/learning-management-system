import { useQuery } from '@tanstack/react-query';
import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { Button } from '@/components/Button';
import { ErrorState } from '@/components/ErrorState';
import { TextField } from '@/components/TextField';
import { categoriesQuery } from '@/features/courses/courseQueries';
import type { CourseFilters } from '@/features/courses/coursesApi';

/** The longest search that the API accepts. */
const MAX_LENGTH = 255;

interface CourseFilterFormProps {
  filters: CourseFilters;
  onChange: (filters: CourseFilters) => void;
}

export function CourseFilterForm({ filters, onChange }: CourseFilterFormProps) {
  const { t } = useTranslation();
  const categoryId = useId();
  const [text, setText] = useState(filters.search);
  const [shownSearch, setShownSearch] = useState(filters.search);
  const { data: categories, error, refetch } = useQuery(categoriesQuery);

  // The address changed, for example with the Back button.
  if (shownSearch !== filters.search) {
    setShownSearch(filters.search);
    setText(filters.search);
  }

  // The database does not tell capital letters apart here.
  const selected = categories?.find(
    ({ slug }) => slug === filters.category.toLowerCase(),
  );

  function apply(category: string) {
    const search = text.trim();

    if (search !== filters.search || category !== filters.category) {
      onChange({ ...filters, search, category });
    }
  }

  return (
    <div className="flex flex-col gap-2">
      <form
        role="search"
        className="flex flex-wrap items-end gap-4"
        onSubmit={(event) => {
          event.preventDefault();
          apply(filters.category);
        }}
      >
        <div className="min-w-0 grow basis-60">
          <TextField
            label={t('catalog.search')}
            type="search"
            // Keeps "C++" in order. An empty field starts on the page's side.
            dir={text ? 'auto' : undefined}
            maxLength={MAX_LENGTH}
            value={text}
            onChange={(event) => {
              setText(event.target.value);
            }}
          />
        </div>
        <Button type="submit">{t('actions.search')}</Button>
        <div className="flex min-w-0 grow basis-48 flex-col gap-1">
          <label htmlFor={categoryId} className="font-medium">
            {t('catalog.category')}
          </label>
          <select
            id={categoryId}
            value={selected?.slug ?? filters.category}
            onChange={(event) => {
              apply(event.target.value);
            }}
            className="w-full rounded-lg border border-slate-400 bg-white px-3 py-2 focus-visible:outline-2 focus-visible:outline-blue-700"
          >
            <option value="">{t('catalog.allCategories')}</option>
            {/* Keeps the filter visible when it is not in the list. */}
            {filters.category && !selected && (
              <option value={filters.category} dir="auto">
                {categories ? t('catalog.unknownCategory') : filters.category}
              </option>
            )}
            {categories?.map(({ id, name, slug }) => (
              <option key={id} value={slug} dir="auto">
                {name}
              </option>
            ))}
          </select>
        </div>
      </form>
      {error && !categories && (
        <div>
          <p>{t('catalog.categoriesFailed')}</p>
          <ErrorState error={error} onRetry={() => void refetch()} />
        </div>
      )}
    </div>
  );
}
