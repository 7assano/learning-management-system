import { useTranslation } from 'react-i18next';

import { PageTitle } from '@/components/PageTitle';
import { useSession } from '@/features/auth/session';

export function AccountPage() {
  const { t } = useTranslation();
  const { data: user } = useSession();

  return (
    <div className="flex flex-col gap-6">
      <PageTitle>{t('account.title')}</PageTitle>
      <h1 className="text-2xl font-bold">{t('account.title')}</h1>
      <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-[auto_1fr]">
        <dt className="text-slate-600">{t('fields.name')}</dt>
        <dd className="wrap-anywhere">
          <bdi>{user?.name}</bdi>
        </dd>
        <dt className="text-slate-600">{t('fields.email')}</dt>
        <dd className="wrap-anywhere">
          <bdi>{user?.email}</bdi>
        </dd>
      </dl>
    </div>
  );
}
