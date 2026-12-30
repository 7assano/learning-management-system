import type { ReactNode } from 'react';

/**
 * A problem with a whole action. Remove it when the user tries again: screen
 * readers only read an alert that appears.
 */
export function FormAlert({ children }: { children: ReactNode }) {
  return (
    <div
      role="alert"
      className="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-900"
    >
      {children}
    </div>
  );
}
