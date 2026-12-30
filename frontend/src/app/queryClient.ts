import { MutationCache, QueryCache, QueryClient } from '@tanstack/react-query';

import { isTransient } from '@/api/ApiError';
import {
  dropDataWhenUserChanges,
  handleSessionError,
} from '@/features/auth/session';

const MAX_RETRIES = 2;

export function createQueryClient(): QueryClient {
  const onError = (error: unknown) => {
    handleSessionError(client, error);
  };

  const client = new QueryClient({
    queryCache: new QueryCache({ onError }),
    mutationCache: new MutationCache({ onError }),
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
