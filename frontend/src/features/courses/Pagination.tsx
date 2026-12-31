import type { MouseEvent } from 'react';
import { useTranslation } from 'react-i18next';

import { TextLink } from '@/components/TextLink';
import { opensElsewhere } from '@/features/courses/opensElsewhere';

interface PaginationProps {
  current: number;
  last: number;
  /** The query string of another page. */
  searchFor: (page: number) => string;
  /** The user goes to another page in this tab. */
  onChange: () => void;
}

export function Pagination({
  current,
  last,
  searchFor,
  onChange,
}: PaginationProps) {
  const { t } = useTranslation();

  if (last <= 1) {
    return null;
  }

  function handleClick(event: MouseEvent) {
    if (!opensElsewhere(event)) {
      onChange();
    }
  }

  return (
    <nav
      aria-label={t('pagination.label')}
      className="flex flex-wrap items-center justify-center gap-x-6 gap-y-2"
    >
      {current > 1 && (
        <TextLink to={{ search: searchFor(current - 1) }} onClick={handleClick}>
          {t('pagination.previous')}
        </TextLink>
      )}
      <span>{t('pagination.position', { current, last })}</span>
      {current < last && (
        <TextLink to={{ search: searchFor(current + 1) }} onClick={handleClick}>
          {t('pagination.next')}
        </TextLink>
      )}
    </nav>
  );
}
