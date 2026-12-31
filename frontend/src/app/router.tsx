import type { RouteObject } from 'react-router';

import { AppLayout } from '@/app/AppLayout';
import { CrashPage, LayoutCrashPage } from '@/pages/CrashPage';
import { AccountPage } from '@/features/auth/AccountPage';
import { LoginPage } from '@/features/auth/LoginPage';
import { RegisterPage } from '@/features/auth/RegisterPage';
import { RequireAuth } from '@/features/auth/RequireAuth';
import { RequireGuest } from '@/features/auth/RequireGuest';
import { CatalogPage } from '@/features/courses/CatalogPage';
import { CoursePage } from '@/features/courses/CoursePage';
import { LazyLessonPage } from '@/features/courses/LazyLessonPage';
import { MyCoursesPage } from '@/features/courses/MyCoursesPage';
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
          { path: 'courses', Component: CatalogPage },
          { path: 'courses/:slug', Component: CoursePage },
          { path: 'courses/:slug/lessons/:id', Component: LazyLessonPage },
          {
            Component: RequireGuest,
            children: [
              { path: 'login', Component: LoginPage },
              { path: 'register', Component: RegisterPage },
            ],
          },
          {
            Component: RequireAuth,
            children: [
              { path: 'account', Component: AccountPage },
              { path: 'my-courses', Component: MyCoursesPage },
            ],
          },
          { path: '*', Component: NotFoundPage },
        ],
      },
    ],
  },
];
