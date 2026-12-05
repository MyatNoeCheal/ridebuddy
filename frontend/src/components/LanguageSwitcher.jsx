import { setLocale, t, useLocale } from '../i18n';

export default function LanguageSwitcher({ className = '' }) {
  const locale = useLocale();
  const nextLocale = locale === 'en' ? 'my' : 'en';
  return (
    <button
      type="button"
      className={`language-switch${className ? ` ${className}` : ''}`}
      aria-label={t(locale === 'en' ? 'Switch to Burmese' : 'Switch to English')}
      onClick={() => setLocale(nextLocale)}
    >
      {locale === 'en' ? 'မြန်မာ' : 'English'}
    </button>
  );
}
