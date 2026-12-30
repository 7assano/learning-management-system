import type { RouteObject } from 'react-router';

import { AppLayout } from '@/app/AppLayout';
import { CrashPage, LayoutCrashPage } from '@/pages/CrashPage';
import { HomePage } from '@/pages/HomePage';
import { NotFoundPage } from '@/pages/NotFoundPage';

/**
 * Without an ErrorBoundary, React Router shows the error and its stack to the
 * user. The outer one is for the layout itself. The inner one keeps the header
 * when a page fails.
 */
export const routes: RouteObject[] = [
  {
    Component: AppLayout,
    ErrorBoundary: LayoutCrashPage,
    children: [
      {
        ErrorBoundary: CrashPage,
        children: [
          { index: true, Component: HomePage },
          { path: '*', Component: NotFoundPage },
        ],
      },
    ],
  },
];
