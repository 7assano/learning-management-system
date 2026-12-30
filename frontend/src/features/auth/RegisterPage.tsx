import { type ReactNode, useState } from 'react';
import { useForm } from 'react-hook-form';
import { useTranslation } from 'react-i18next';
import { useLocation } from 'react-router';

import { ApiError } from '@/api/ApiError';
import { TextField } from '@/components/TextField';
import { TextLink } from '@/components/TextLink';
import { register, type RegisterInput } from '@/features/auth/authApi';
import { AuthForm } from '@/features/auth/AuthForm';
import { type AuthState, returnHere } from '@/features/auth/authNavigation';
import { showFieldErrors } from '@/features/auth/formErrors';
import { useSignIn } from '@/features/auth/useSignIn';
import { errorMessage } from '@/locales/errorMessage';

// The same limits as UserRules and BcryptPassword in the backend.
const NAME_MAX = 255;
const PASSWORD_MIN = 8;
const PASSWORD_MAX_BYTES = 72;

/** Counts an emoji as one, as the backend does. */
const lengthOf = (text: string) => Array.from(text).length;

const bytesOf = (text: string) => new TextEncoder().encode(text).length;

export function RegisterPage() {
  const { t } = useTranslation();
  const location = useLocation();
  const [alert, setAlert] = useState<ReactNode>();
  const form = useForm<RegisterInput>({
    defaultValues: {
      name: '',
      email: '',
      password: '',
      password_confirmation: '',
    },
  });
  const { errors, isSubmitting } = form.formState;

  const signIn = useSignIn(register, (error) => {
    if (error instanceof ApiError && error.code === 'validation_failed') {
      const others = showFieldErrors(
        error,
        ['name', 'email', 'password'],
        form.setError,
      );
      setAlert(others.join(' '));
    } else if (error instanceof ApiError && error.outcomeUnknown) {
      const state: AuthState = {
        ...returnHere(location),
        email: form.getValues('email').trim(),
      };
      setAlert(
        <>
          {t('register.outcomeUnknown')}{' '}
          <TextLink to="/login" state={state}>
            {t('login.title')}
          </TextLink>
        </>,
      );
    } else {
      setAlert(errorMessage(error, t));
    }
  });

  return (
    <AuthForm
      title={t('register.title')}
      alert={alert}
      isSubmitting={isSubmitting}
      onSubmit={() => {
        setAlert(undefined);

        return form.handleSubmit(signIn)();
      }}
      footer={
        <p>
          {t('register.hasAccount')}{' '}
          <TextLink to="/login" state={returnHere(location)}>
            {t('login.title')}
          </TextLink>
        </p>
      }
    >
      <TextField
        label={t('fields.name')}
        autoComplete="name"
        error={errors.name?.message}
        {...form.register('name', {
          validate: (name) => {
            if (name.trim() === '') return t('validation.required');

            return (
              lengthOf(name.trim()) <= NAME_MAX ||
              t('validation.nameTooLong', { max: NAME_MAX })
            );
          },
        })}
      />
      <TextField
        label={t('fields.email')}
        type="email"
        dir="ltr"
        autoComplete="username"
        error={errors.email?.message}
        {...form.register('email', {
          validate: (email) => {
            if (email.trim() === '') return t('validation.required');

            // Loose on purpose: the server has the exact rule.
            return /^\S+@\S+$/.test(email.trim()) || t('validation.email');
          },
        })}
      />
      <TextField
        label={t('fields.password')}
        type="password"
        dir="ltr"
        autoComplete="new-password"
        error={errors.password?.message}
        {...form.register('password', {
          required: t('validation.required'),
          deps: 'password_confirmation',
          validate: (password) => {
            if (lengthOf(password) < PASSWORD_MIN) {
              return t('validation.passwordTooShort', { min: PASSWORD_MIN });
            }

            return (
              bytesOf(password) <= PASSWORD_MAX_BYTES ||
              t('validation.passwordTooLong')
            );
          },
        })}
      />
      <TextField
        label={t('fields.passwordConfirmation')}
        type="password"
        dir="ltr"
        autoComplete="new-password"
        error={errors.password_confirmation?.message}
        {...form.register('password_confirmation', {
          required: t('validation.required'),
          validate: (confirmation, { password }) =>
            confirmation === password || t('validation.passwordMismatch'),
        })}
      />
    </AuthForm>
  );
}
