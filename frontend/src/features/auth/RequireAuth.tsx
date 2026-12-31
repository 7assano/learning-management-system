import { Navigate, Outlet, useLocation } from 'react-router';

import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { type AuthState, returnHere } from '@/features/auth/authNavigation';
import { useSession } from '@/features/auth/session';

/** Shows its child routes to logged-in users only. */
export function RequireAuth() {
  const { data: user, error, refetch } = useSession();
  const location = useLocation();

  if (user) {
    return <Outlet />;
  }

  if (user === null) {
    const state: AuthState = { ...returnHere(location), isRequired: true };

    return <Navigate to="/login" replace state={state} />;
  }

  if (error) {
    return <ErrorState error={error} onRetry={() => void refetch()} />;
  }

  return <LoadingState />;
}
