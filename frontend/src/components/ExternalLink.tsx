import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

interface ExternalLinkProps {
  /** Check it with safeUrl() first. */
  href: string;
  children: ReactNode;
}

/** A link to another site, which learns nothing about this page. */
export function ExternalLink({ href, children }: ExternalLinkProps) {
  const { t } = useTranslation();

  return (
    <a
      href={href}
      target="_blank"
      rel="noopener noreferrer"
      className="rounded text-blue-700 underline underline-offset-4 wrap-anywhere hover:text-blue-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700"
    >
      {children}
      <span className="sr-only"> {t('states.newWindow')}</span>
    </a>
  );
}
