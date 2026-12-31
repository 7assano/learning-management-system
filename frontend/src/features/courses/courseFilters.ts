import type { CourseFilters } from '@/features/courses/coursesApi';

/** The API refuses higher page numbers. */
const MAX_PAGE = 100_000;

/** A page that cannot exist counts as 1. */
export function readPage(params: URLSearchParams): number {
  const page = params.get('page') ?? '';
  const isPage = /^[1-9]\d*$/.test(page) && Number(page) <= MAX_PAGE;

  return isPage ? Number(page) : 1;
}

/** Reads the filters from the address. */
export function readFilters(params: URLSearchParams): CourseFilters {
  return {
    search: (params.get('search') ?? '').trim(),
    category: (params.get('category') ?? '').trim(),
    page: readPage(params),
  };
}

/** The other way round, without the values that change nothing. */
export function toSearchParams({
  search,
  category,
  page,
}: CourseFilters): URLSearchParams {
  const params = new URLSearchParams();

  if (search) params.set('search', search);
  if (category) params.set('category', category);
  if (page > 1) params.set('page', String(page));

  return params;
}
