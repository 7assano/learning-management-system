import { expect, test } from 'vitest';

import { readFilters, toSearchParams } from '@/features/courses/courseFilters';
import { formatDate, formatDuration } from '@/features/courses/format';

test.each([
  ['', 1],
  ['2', 2],
  ['100000', 100_000],
  ['100001', 1],
  ['0', 1],
  ['-1', 1],
  ['1.5', 1],
  ['1e3', 1],
  ['abc', 1],
  ['٣', 1],
])('reads the page "%s" as %i', (page, expected) => {
  expect(readFilters(new URLSearchParams({ page })).page).toBe(expected);
});

test('leaves out what changes nothing', () => {
  const filters = readFilters(new URLSearchParams('search=+&category=&page=1'));

  expect(filters).toEqual({ search: '', category: '', page: 1 });
  expect(toSearchParams(filters).toString()).toBe('');
});

test('keeps every filter in the address, whatever the text', () => {
  const filters = { search: 'C++ & بايثون 100%', category: 'web', page: 3 };

  expect(
    readFilters(new URLSearchParams(toSearchParams(filters).toString())),
  ).toEqual(filters);
});

test.each([
  [0, '0:00'],
  [5, '0:05'],
  [245, '4:05'],
  [3600, '1:00:00'],
  [3845, '1:04:05'],
])('formats %i seconds as %s', (seconds, expected) => {
  expect(formatDuration(seconds)).toBe(expected);
});

test('formats dates in the Gregorian calendar with the digits 0-9', () => {
  expect(formatDate('2026-03-05T12:00:00Z', 'ar')).toBe('5 مارس 2026');
});
