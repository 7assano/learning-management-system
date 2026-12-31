export const CONTENT_ID = 'content';

/** Moves keyboard and screen reader users to the main area of the page. */
export function focusContent(): void {
  document.getElementById(CONTENT_ID)?.focus({ preventScroll: true });
}
