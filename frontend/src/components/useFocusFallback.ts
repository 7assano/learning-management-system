import { type RefObject, useLayoutEffect } from 'react';

import { focusContent } from '@/components/focusContent';

/** Keeps the focus on the page when the part that has it disappears. */
export function useFocusFallback(part: RefObject<HTMLElement | null>): void {
  useLayoutEffect(() => {
    const element = part.current;

    // Runs while the element is still on the page.
    return () => {
      if (element?.contains(document.activeElement)) {
        focusContent();
      }
    };
  }, [part]);
}
