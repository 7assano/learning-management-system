import {
  hashKey,
  type QueryClient,
  queryOptions,
  useQuery,
} from '@tanstack/react-query';

import { ApiError } from '@/api/ApiError';
import { setShownUser, shownUser } from '@/api/shownUser';
import { fetchUser, type User } from '@/features/auth/authApi';

const SESSION_KEY = ['me'] as const;

const sessionQuery = queryOptions({
  queryKey: SESSION_KEY,
  queryFn: ({ signal }) => fetchUser(signal),
  // Asked again when the user comes back to the tab, not on every page.
  staleTime: Infinity,
  refetchOnWindowFocus: 'always',
});

/**
 * `data` is the user, null for a guest, or undefined while nobody knows. Check
 * it before the error: a failed check in the background keeps the last user.
 */
export function useSession() {
  return useQuery(sessionQuery);
}

/** For answers that arrive late, when somebody else may be logged in. */
export function isLoggedInAs(client: QueryClient, userId: number): boolean {
  return client.getQueryData(sessionQuery.queryKey)?.id === userId;
}

/**
 * Runs a login, registration or logout and stores who is logged in after it.
 * An answer to an older question about the user must not arrive later and
 * replace the new user, so those requests are cancelled before and after.
 */
export async function changeUser(
  client: QueryClient,
  request: () => Promise<User | null>,
): Promise<void> {
  await client.cancelQueries({ queryKey: SESSION_KEY });
  const user = await request();
  await client.cancelQueries({ queryKey: SESSION_KEY });

  client.setQueryData(sessionQuery.queryKey, user);
}

export async function recheckSession(client: QueryClient): Promise<void> {
  await client.refetchQueries({ queryKey: SESSION_KEY });
}

/**
 * For errors of any request. The server decides whether the session is over,
 * because the error can belong to a request from before a new login. A refused
 * request can also mean that the user has lost a role.
 *
 * "user_changed" already says that the interface shows the wrong user. So that
 * user goes at once, before the server has told who it is now. The refused
 * request is never sent again.
 */
export function handleSessionError(client: QueryClient, error: unknown): void {
  if (error instanceof ApiError && error.code === 'user_changed') {
    // Not for a late refusal, when the interface shows somebody else by now.
    if (error.sentAs === shownUser()) {
      void client.resetQueries({ queryKey: SESSION_KEY });
    }

    return;
  }

  const isAboutUser =
    error instanceof ApiError &&
    ['unauthenticated', 'forbidden'].includes(error.code);

  if (isAboutUser && client.getQueryData(sessionQuery.queryKey)) {
    void recheckSession(client);
  }
}

/**
 * Drops the data of the previous user whenever the user changes, also when the
 * session ends or another tab logs in as someone else. Before that, it tells
 * the API client whom the interface shows now.
 */
export function dropDataWhenUserChanges(client: QueryClient): void {
  // Undefined until the first answer, when there is nothing to drop yet.
  let previous: number | 'guest' | 'wrong' | 'unknown' | undefined;

  setShownUser(undefined);

  client.getQueryCache().subscribe((event) => {
    if (event.type !== 'updated' || !isSession(event.query)) {
      return;
    }

    const user = client.getQueryData(sessionQuery.queryKey);

    if (event.action.type === 'error' && user === undefined) {
      if (previous === 'wrong') {
        dropOtherData(client);
      }

      // Public pages work without knowing the user, so they can have data.
      previous = 'unknown';
    } else if (user === undefined && shownUser() !== undefined) {
      // handleSessionError() found that it was the wrong user. The page loads
      // its data again after the answer about the new one.
      previous = 'wrong';
      setShownUser(undefined);
      void client.cancelQueries({ predicate: (query) => !isSession(query) });
      removeUnusedData(client);
    } else if (event.action.type === 'success') {
      const current = user?.id ?? 'guest';
      const hasChanged = previous !== undefined && previous !== current;
      previous = current;
      setShownUser(current);

      if (hasChanged) {
        dropOtherData(client);
      }
    }
  });
}

function removeUnusedData(client: QueryClient): void {
  client.removeQueries({
    predicate: (query) => !isSession(query) && query.getObserversCount() === 0,
  });
}

function dropOtherData(client: QueryClient): void {
  removeUnusedData(client);

  // The current page uses these, so they load again for the new user.
  void client.resetQueries({ predicate: (query) => !isSession(query) });
}

/** The question of who is logged in, among all other queries. */
export function isSession({ queryHash }: { queryHash: string }): boolean {
  return queryHash === hashKey(SESSION_KEY);
}
