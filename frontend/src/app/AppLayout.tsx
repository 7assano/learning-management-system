import { useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, Outlet, ScrollRestoration, useLocation } from 'react-router';

import { CONTENT_ID, focusContent } from '@/components/focusContent';
import { FormAlert } from '@/components/FormAlert';
import { TextLink } from '@/components/TextLink';
import { AccountMenu } from '@/features/auth/AccountMenu';
import type { NoticeState } from '@/features/auth/authNavigation';
import { useSession } from '@/features/auth/session';

export function AppLayout() {
  const { t } = useTranslation();
  const { data: user } = useSession();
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
        <div className="mx-auto flex min-h-18 max-w-5xl flex-wrap items-center gap-x-6 gap-y-3 px-4 py-4">
          <Link to="/" className="text-lg font-bold">
            {t('app.name')}
          </Link>
          <div className="me-auto flex flex-wrap gap-x-6 gap-y-3">
            <TextLink to="/courses">{t('catalog.title')}</TextLink>
            {user?.roles.includes('student') && (
              <TextLink to="/my-courses">{t('myCourses.title')}</TextLink>
            )}
          </div>
          <AccountMenu />
        </div>
      </header>
      <main
        id={CONTENT_ID}
        tabIndex={-1}
        className="mx-auto max-w-5xl px-4 py-8 outline-none"
      >
        <AlreadyLoggedInNotice />
        <Outlet />
      </main>
      <ScrollRestoration />
    </div>
  );
}

/** Nobody should think that they are using the account they just typed. */
function AlreadyLoggedInNotice() {
  const { t } = useTranslation();
  const { data: user } = useSession();
  const state = useLocation().state as NoticeState | null;

  return (
    user &&
    state?.isAlreadyLoggedIn && (
      <div className="mb-6">
        <FormAlert>
          {t('account.alreadyLoggedIn')} <bdi>{user.email}</bdi>
        </FormAlert>
      </div>
    )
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
