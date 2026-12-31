import type { ComponentProps } from 'react';

import { buttonClass, type ButtonVariant } from '@/components/buttonClass';

interface ButtonProps extends ComponentProps<'button'> {
  variant?: ButtonVariant;
}

export function Button({
  type = 'button',
  variant = 'primary',
  className = '',
  ...props
}: ButtonProps) {
  return (
    <button
      type={type}
      className={`${buttonClass(variant)} disabled:opacity-60 aria-disabled:cursor-default aria-disabled:opacity-60 ${className}`}
      {...props}
    />
  );
}
