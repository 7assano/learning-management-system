import { type ComponentProps, useEffect } from 'react';

import { focusContent } from '@/components/focusContent';
import { StatusPage } from '@/components/StatusPage';

/** Replaces a page whose course or lesson is not there, maybe not any more. */
export function UnavailablePage(props: ComponentProps<typeof StatusPage>) {
  // The page can replace the button that the user just pressed.
  useEffect(() => {
    if (document.activeElement === document.body) {
      focusContent();
    }
  }, []);

  return <StatusPage {...props} />;
}
