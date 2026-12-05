// Gettext-style: the English sentence IS the key.
import en from './en.js';
import my from './my.js';
const catalogs = { en, my };
const storageKey = 'rb_locale';
const getStorage = () => typeof window === 'undefined' ? null : window.localStorage;
const savedLocale = getStorage()?.getItem(storageKey);
let locale = catalogs[savedLocale] ? savedLocale : 'en';
if (typeof document !== 'undefined') document.documentElement.lang = locale;
export const getLocale = () => locale;
export const setLocale = (l) => {
  if (!catalogs[l] || l === locale) return;
  locale = l;
  getStorage()?.setItem(storageKey, l);
  if (typeof document !== 'undefined') document.documentElement.lang = l;
  if (typeof window !== 'undefined') window.dispatchEvent(new window.Event('ridebuddy:locale-change'));
};
export const registerLocale = (l, dict) => { catalogs[l] = dict; };
export function t(key, vars = {}) {
  const s = (catalogs[locale] ?? {})[key] ?? en[key] ?? key;
  return s.replace(/\{(\w+)\}/g, (_, k) => vars[k] ?? '');
}
