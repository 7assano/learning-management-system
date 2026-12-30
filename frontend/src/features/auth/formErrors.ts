import type { FieldValues, Path, UseFormSetError } from 'react-hook-form';

import type { ApiError } from '@/api/ApiError';

/**
 * Shows the server's messages under their fields and moves the focus to the
 * first one. Returns the messages of fields that the form does not have.
 */
export function showFieldErrors<T extends FieldValues>(
  { fieldErrors }: ApiError,
  fields: readonly Path<T>[],
  setError: UseFormSetError<T>,
): string[] {
  const invalid = fields.filter((field) => fieldErrors[field]?.length);

  invalid.forEach((field, index) => {
    setError(
      field,
      { type: 'server', message: fieldErrors[field]?.[0] },
      { shouldFocus: index === 0 },
    );
  });

  return Object.entries(fieldErrors)
    .filter(([field]) => !fields.some((known) => known === field))
    .flatMap(([, messages]) => messages);
}
