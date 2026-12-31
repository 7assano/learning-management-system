import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { useTranslation } from 'react-i18next';
import { useLocation } from 'react-router';

import { ApiError } from '@/api/ApiError';
import { TextField } from '@/components/TextField';
import { TextLink } from '@/components/TextLink';
import { login, type LoginInput } from '@/features/auth/authApi';
import { AuthForm } from '@/features/auth/AuthForm';
import { authState, returnHere } from '@/features/auth/authNavigation';
import { showFieldErrors } from '@/features/auth/formErrors';
import { useSignIn } from '@/features/auth/useSignIn';
import { errorMessage } from '@/locales/errorMessage';

export function LoginPage() {
  const { t } = useTranslation();
  const location = useLocation();
  const { isRequired, email = '' } = authState(location);
  const [alert, setAlert] = useState<string>();
  const form = useForm<LoginInput>({ defaultValues: { email, password: '' } });
  const { errors, isSubmitting } = form.formState;

  const signIn = useSignIn(login, (error) => {
    if (!(error instanceof ApiError)) {
      setAlert(errorMessage(error, t));
    } else if (error.code === 'validation_failed') {
      const others = showFieldErrors(
        error,
        ['email', 'password'],
        form.setError,
      );
      setAlert(others.join(' '));
    } else if (error.code === 'invalid_credentials') {
      setAlert(errorMessage(error, t));
      form.resetField('password');
      form.setFocus('password');
    } else {
      // Sending a login twice is safe, unlike other changes.
      setAlert(
        error.outcomeUnknown
          ? t('login.outcomeUnknown')
          : errorMessage(error, t),
      );
    }
  });

  return (
    <AuthForm
      title={t('login.title')}
      intro={isRequired ? t('errors.unauthenticated') : undefined}
      alert={alert}
      isSubmitting={isSubmitting}
      onSubmit={() => {
        setAlert(undefined);

        return form.handleSubmit(signIn)();
      }}
      footer={
        <p>
          {t('login.noAccount')}{' '}
          <TextLink to="/register" state={returnHere(location)}>
            {t('register.title')}
          </TextLink>
        </p>
      }
    >
      {/* The server decides what a valid email is. Refusing one here could
          lock out an account that exists. */}
      <TextField
        label={t('fields.email')}
        type="email"
        dir="ltr"
        autoComplete="username"
        error={errors.email?.message}
        {...form.register('email', { required: t('validation.required') })}
      />
      <TextField
        label={t('fields.password')}
        type="password"
        dir="ltr"
        autoComplete="current-password"
        error={errors.password?.message}
        {...form.register('password', { required: t('validation.required') })}
      />
    </AuthForm>
  );
}
