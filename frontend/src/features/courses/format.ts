/** A Gregorian date with the digits 0-9, like the other numbers on the page. */
export function formatDate(date: string, language: string): string {
  return new Intl.DateTimeFormat(`${language}-u-ca-gregory-nu-latn`, {
    dateStyle: 'long',
  }).format(new Date(date));
}

/** Like the clock of a video player: "4:05" or "1:04:05". */
export function formatDuration(seconds: number): string {
  const parts = [
    Math.floor(seconds / 3600),
    Math.floor((seconds % 3600) / 60),
    seconds % 60,
  ];

  if (parts[0] === 0) parts.shift();

  return parts
    .map((part, index) => (index === 0 ? part : String(part).padStart(2, '0')))
    .join(':');
}
