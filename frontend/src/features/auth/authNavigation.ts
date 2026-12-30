import type { Location } from 'react-router';

/**
 * Kept in the history entry instead of the URL, so a link from another site
 * cannot choose where the user goes after logging in.
 */
export interface AuthState {
  /** Where to go after logging in. */
  from?: string;
  /** The user was sent here from a page that needs an account. */
  isRequired?: boolean;
  /** Fills in the login form. */
  email?: string;
}

/** Set when somebody was already logged in, maybe with another account. */
export interface NoticeState {
  isAlreadyLoggedIn?: boolean;
}

export function authState({ state }: Location): AuthState {
  return (state ?? {}) as AuthState;
}

/** The state for links to the login and registration pages. */
export function returnHere(location: Location): AuthState {
  if (['/login', '/register'].includes(location.pathname)) {
    return { from: authState(location).from };
  }

  // The router takes a path that starts with "//" for another site.
  const pathname = location.pathname.replace(/^\/+/, '/');

  return { from: pathname + location.search + location.hash };
}
