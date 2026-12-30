import { useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, Outlet, ScrollRestoration, useLocation } from 'react-router';

import { CONTENT_ID, focusContent } from '@/components/focusContent';

export function AppLayout() {
  const { t } = useTranslation();
  useFocusOnNavigation();

  return (
    <div className="min-h-dvh bg-slate-50 text-slate-900">
      <a
        href={`#${CONTENT_ID}`}
        className="sr-only focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:shadow"
      >
        {t('layout.skipToContent')}
      </a>
      <header className="border-b border-slate-200 bg-white">
        <div className="mx-auto max-w-5xl px-4 py-4">
          <Link to="/" className="text-lg font-bold">
            {t('app.name')}
          </Link>
        </div>
      </header>
      <main
        id={CONTENT_ID}
        tabIndex={-1}
        className="mx-auto max-w-5xl px-4 py-8 outline-none"
      >
        <Outlet />
      </main>
      <ScrollRestoration />
    </div>
  );
}

/**
 * Browsers do this on a full page load. Only a new page counts: focus must stay
 * in a search field while its text changes the query string.
 */
function useFocusOnNavigation(): void {
  const { pathname } = useLocation();
  const previous = useRef(pathname);

  useEffect(() => {
    if (previous.current !== pathname) {
      previous.current = pathname;
      focusContent();
    }
  }, [pathname]);
}
