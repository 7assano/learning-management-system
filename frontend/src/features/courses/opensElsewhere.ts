import type { MouseEvent } from 'react';

/** With these keys, a link opens in another tab or window. */
export function opensElsewhere(event: MouseEvent): boolean {
  return event.ctrlKey || event.metaKey || event.shiftKey || event.altKey;
}
