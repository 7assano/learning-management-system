import { QueryClient } from '@tanstack/react-query';

import { isTransient } from '@/api/ApiError';

const MAX_RETRIES = 2;

export function createQueryClient(): QueryClient {
  return new QueryClient({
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
}
