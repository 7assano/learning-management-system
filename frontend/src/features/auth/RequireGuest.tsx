import { useState } from 'react';
import { Navigate, Outlet, useLocation } from 'react-router';

import { LoadingState } from '@/components/LoadingState';
import { authState, type NoticeState } from '@/features/auth/authNavigation';
import type { GuestContext } from '@/features/auth/guestContext';
import { useSession } from '@/features/auth/session';

/**
 * Shows its child routes to guests only. It is also what sends the user on
 * after logging in.
 */
export function RequireGuest() {
  const { data: user, isFetched } = useSession();
  const location = useLocation();
  const [isAlreadyLoggedIn, setIsAlreadyLoggedIn] = useState(false);

  if (user) {
    const state: NoticeState = { isAlreadyLoggedIn };

    return (
      <Navigate to={authState(location).from ?? '/'} replace state={state} />
    );
  }

  // Later checks must not remove a form that the user is filling in.
  if (!isFetched) {
    return <LoadingState />;
  }

  const context: GuestContext = { setIsAlreadyLoggedIn };

  return <Outlet context={context} />;
}
