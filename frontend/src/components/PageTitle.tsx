import { useTranslation } from 'react-i18next';

/** The browser tab title. Pages without one keep the title in index.html. */
export function PageTitle({ children }: { children: string }) {
  const { t } = useTranslation();

  return <title>{`${children} | ${t('app.name')}`}</title>;
}
