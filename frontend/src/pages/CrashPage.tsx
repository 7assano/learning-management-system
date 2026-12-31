import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import { Button } from '@/components/Button';
import { CONTENT_ID, focusContent } from '@/components/focusContent';
import { StatusPage } from '@/components/StatusPage';

/** Shown when a page fails to render. Never show the error itself here. */
export function CrashPage() {
  const { t } = useTranslation();

  // The page that failed took the focus with it.
  useEffect(focusContent, []);

  return (
    <StatusPage title={t('crash.title')} description={t('crash.description')}>
      <Button
        onClick={() => {
          window.location.reload();
        }}
      >
        {t('actions.reload')}
      </Button>
    </StatusPage>
  );
}

/** For a failure of the layout, which normally provides <main>. */
export function LayoutCrashPage() {
  return (
    <main
      id={CONTENT_ID}
      tabIndex={-1}
      className="min-h-dvh bg-slate-50 px-4 text-slate-900 outline-none"
    >
      <CrashPage />
    </main>
  );
}
