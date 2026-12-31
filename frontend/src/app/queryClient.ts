import { MutationCache, QueryCache, QueryClient } from '@tanstack/react-query';

import { isTransient } from '@/api/ApiError';
import {
  dropDataWhenUserChanges,
  handleSessionError,
  isSession,
} from '@/features/auth/session';

const MAX_RETRIES = 2;

export function createQueryClient(): QueryClient {
  const client = new QueryClient({
    queryCache: new QueryCache({
      onError: (error, query) => {
        // Asking again about the user after a refusal would never end.
        if (!isSession(query)) {
          handleSessionError(client, error);
        }
      },
    }),
    mutationCache: new MutationCache({
      onError: (error) => {
        handleSessionError(client, error);
      },
    }),
    defaultOptions: {
      queries: {
        // By default, requests made offline wait for the connection: pages
        // would load forever, and changes would be sent later on their own.
        networkMode: 'always',
        refetchOnReconnect: true,
        retry: (failures, error) =>
          failures < MAX_RETRIES && isTransient(error),
      },
      mutations: { networkMode: 'always', retry: false },
    },
  });
  dropDataWhenUserChanges(client);

  return client;
}
