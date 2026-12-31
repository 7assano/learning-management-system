import { Link, type LinkProps } from 'react-router';

import { buttonClass } from '@/components/buttonClass';

/** A link for the main thing to do next. */
export function ButtonLink({ className = '', ...props }: LinkProps) {
  return (
    <Link
      className={`inline-block ${buttonClass('primary')} ${className}`}
      {...props}
    />
  );
}
