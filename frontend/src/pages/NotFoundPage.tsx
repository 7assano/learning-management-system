import { useTranslation } from 'react-i18next';

import { StatusPage } from '@/components/StatusPage';
import { TextLink } from '@/components/TextLink';

export function NotFoundPage() {
  const { t } = useTranslation();

  return (
    <StatusPage
      title={t('notFound.title')}
      description={t('notFound.description')}
    >
      <TextLink to="/">{t('actions.goHome')}</TextLink>
    </StatusPage>
  );
}
