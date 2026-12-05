import { useEffect, useState } from 'react';
import { getLocale, setLocale, t } from '../i18n';

export default function LanguageSwitcher() {
  const [locale, setCurrentLocale] = useState(getLocale());
  useEffect(() => {
    const updateLocale = () => setCurrentLocale(getLocale());
    window.addEventListener('ridebuddy:locale-change', updateLocale);
    return () => window.removeEventListener('ridebuddy:locale-change', updateLocale);
  }, []);
  const nextLocale = locale === 'my' ? 'en' : 'my';
  return (
    <button
      type="button"
      className="language-switcher"
      aria-label={t(locale === 'my' ? 'Switch to English' : 'Switch to Burmese')}
      onClick={() => setLocale(nextLocale)}
    >
      {locale === 'my' ? 'English' : 'မြန်မာ'}
    </button>
  );
}
