/** The ID of a user, "guest", or undefined while nobody knows. */
export type ShownUser = number | 'guest' | undefined;

let shown: ShownUser;

/**
 * Whom the interface shows as logged in. All tabs share one session, so the
 * server can know somebody else by now. It compares this with the session and
 * then refuses the request with "user_changed".
 */
export function shownUser(): ShownUser {
  return shown;
}

/** Only for the session, which knows who is logged in. */
export function setShownUser(user: ShownUser): void {
  shown = user;
}
