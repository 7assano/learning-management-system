import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import { Button } from '@/components/Button';
import { FormAlert } from '@/components/FormAlert';
import { PageTitle } from '@/components/PageTitle';

interface AuthFormProps {
  title: string;
  /** Says why the user is here. */
  intro?: string;
  alert?: ReactNode;
  isSubmitting: boolean;
  onSubmit: () => Promise<void>;
  /** The fields. */
  children: ReactNode;
  /** A link to the other form. */
  footer: ReactNode;
}

/** What the login and registration pages have in common. */
export function AuthForm({
  title,
  intro,
  alert,
  isSubmitting,
  onSubmit,
  children,
  footer,
}: AuthFormProps) {
  const { t } = useTranslation();

  return (
    <div className="mx-auto flex max-w-md flex-col gap-6">
      <PageTitle>{title}</PageTitle>
      <h1 className="text-2xl font-bold">{title}</h1>
      {intro && <p className="text-slate-600">{intro}</p>}
      {alert && <FormAlert>{alert}</FormAlert>}
      <form
        noValidate
        className="flex flex-col gap-4"
        onSubmit={(event) => {
          event.preventDefault();

          // The Enter key sends the form even when the button looks disabled.
          if (!isSubmitting) {
            void onSubmit();
          }
        }}
      >
        {children}
        <Button type="submit" aria-disabled={isSubmitting}>
          {isSubmitting ? t('states.sending') : title}
        </Button>
      </form>
      {footer}
    </div>
  );
}
