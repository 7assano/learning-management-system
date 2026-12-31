import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';

import ar from '@/locales/ar.json';

declare module 'i18next' {
  interface CustomTypeOptions {
    resources: { translation: typeof ar };
  }
}

// The same language as <html lang> in index.html.
void i18n.use(initReactI18next).init({
  lng: 'ar',
  fallbackLng: 'ar',
  resources: { ar: { translation: ar } },
  // React already escapes text.
  interpolation: { escapeValue: false },
});

export default i18n;
