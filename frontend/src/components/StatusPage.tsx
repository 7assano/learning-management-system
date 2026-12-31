import type { ReactNode } from 'react';

import { PageTitle } from '@/components/PageTitle';

interface StatusPageProps {
  title: string;
  description: string;
  /** What the user can do next. */
  children?: ReactNode;
}

/** A whole page that only says what happened, such as "not found". */
export function StatusPage({ title, description, children }: StatusPageProps) {
  return (
    <div className="flex flex-col items-center gap-4 py-16 text-center">
      <PageTitle>{title}</PageTitle>
      <h1 className="text-2xl font-bold">{title}</h1>
      <p className="text-slate-600">{description}</p>
      {children}
    </div>
  );
}
