import { setupServer } from 'msw/node';

/** Stands in for Laravel. Each test adds the handlers it needs. */
export const server = setupServer();
