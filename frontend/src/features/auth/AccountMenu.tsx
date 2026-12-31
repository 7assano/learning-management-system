import { useQueryClient } from '@tanstack/react-query';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useLocation, useNavigate } from 'react-router';

import { Button } from '@/components/Button';
import { focusContent } from '@/components/focusContent';
import { FormAlert } from '@/components/FormAlert';
import { TextLink } from '@/components/TextLink';
import { useFocusFallback } from '@/components/useFocusFallback';
import { logout } from '@/features/auth/authApi';
import { returnHere } from '@/features/auth/authNavigation';
import {
  changeUser,
  handleSessionError,
  useSession,
} from '@/features/auth/session';
import { errorMessage } from '@/locales/errorMessage';

/** The account links in the header. Empty until the session is known. */
export function AccountMenu() {
  const { t } = useTranslation();
  const { data: user, isFetched } = useSession();
  const location = useLocation();

  if (user) {
    return (
      <>
        {/* "auto" cuts a long name at its end, in any language. */}
        <TextLink to="/account" dir="auto" className="max-w-48 truncate">
          {user.name}
        </TextLink>
        <LogoutButton key={user.id} userId={user.id} />
      </>
    );
  }

  if (!isFetched) {
    return null;
  }

  return (
    <>
      <TextLink to="/login" state={returnHere(location)}>
        {t('login.title')}
      </TextLink>
      <TextLink to="/register" state={returnHere(location)}>
        {t('register.title')}
      </TextLink>
    </>
  );
}

function LogoutButton({ userId }: { userId: number }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const navigate = useNavigate();
  const [isSending, setIsSending] = useState(false);
  const [alert, setAlert] = useState<string>();
  const part = useRef<HTMLDivElement>(null);

  useFocusFallback(part);

  async function handleClick() {
    if (isSending) return;

    setIsSending(true);
    setAlert(undefined);

    try {
      await changeUser(client, async () => {
        await logout(userId);

        // Leaves first. On a protected page, a guest is sent to the login page.
        await navigate('/', { flushSync: true });

        return null;
      });

      // This button is gone, and the page may be the same as before.
      focusContent();
    } catch (error) {
      setAlert(errorMessage(error, t));
      handleSessionError(client, error);
    } finally {
      setIsSending(false);
    }
  }

  return (
    <div ref={part} className="contents">
      <Button aria-disabled={isSending} onClick={() => void handleClick()}>
        {t('actions.logout')}
      </Button>
      {alert && (
        <div className="w-full">
          <FormAlert>{alert}</FormAlert>
        </div>
      )}
    </div>
  );
}
