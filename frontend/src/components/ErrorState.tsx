import { useTranslation } from 'react-i18next';

import { canTryAgain } from '@/api/ApiError';
import { focusContent } from '@/components/focusContent';
import { Button } from '@/components/Button';
import { errorMessage } from '@/locales/errorMessage';

interface ErrorStateProps {
  error: unknown;
  /** The button appears only for errors that trying again can solve. */
  onRetry?: () => void;
}

/** An error in part of a page. Use StatusPage when it replaces the whole page. */
export function ErrorState({ error, onRetry }: ErrorStateProps) {
  const { t } = useTranslation();

  return (
    <div
      role="alert"
      className="flex flex-col items-center gap-4 p-6 text-center"
    >
      <p>{errorMessage(error, t)}</p>
      {onRetry && canTryAgain(error) && (
        <Button
          onClick={() => {
            // This button is about to disappear, and focus with it.
            focusContent();
            onRetry();
          }}
        >
          {t('actions.retry')}
        </Button>
      )}
    </div>
  );
}
