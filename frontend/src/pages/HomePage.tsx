import { useTranslation } from 'react-i18next';

import { TextLink } from '@/components/TextLink';

export function HomePage() {
  const { t } = useTranslation();

  return (
    <div className="flex flex-col items-center gap-3 py-16 text-center">
      <h1 className="text-3xl font-bold">{t('app.name')}</h1>
      <p className="text-slate-600">{t('home.description')}</p>
      <TextLink to="/courses">{t('home.browse')}</TextLink>
    </div>
  );
}
