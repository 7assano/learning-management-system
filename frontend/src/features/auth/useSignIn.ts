import { useQueryClient } from '@tanstack/react-query';

import { ApiError } from '@/api/ApiError';
import type { User } from '@/features/auth/authApi';
import { useGuestContext } from '@/features/auth/guestContext';
import { changeUser, recheckSession } from '@/features/auth/session';

/**
 * Sends the login or registration form. RequireGuest then sees the user and
 * leaves the page.
 */
export function useSignIn<T>(
  request: (input: T) => Promise<User>,
  onError: (error: unknown) => void,
): (input: T) => Promise<void> {
  const client = useQueryClient();
  const { setIsAlreadyLoggedIn } = useGuestContext();

  return async (input) => {
    setIsAlreadyLoggedIn(false);

    try {
      await changeUser(client, () => request(input));
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        setIsAlreadyLoggedIn(true);
        await recheckSession(client);
      }

      onError(error);
    }
  };
}
