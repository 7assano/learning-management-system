import { useOutletContext } from 'react-router';

/** What RequireGuest gives to the pages inside it. */
export interface GuestContext {
  /** Whether the server said that somebody was logged in before this form. */
  setIsAlreadyLoggedIn: (isAlreadyLoggedIn: boolean) => void;
}

export function useGuestContext(): GuestContext {
  return useOutletContext<GuestContext>();
}
