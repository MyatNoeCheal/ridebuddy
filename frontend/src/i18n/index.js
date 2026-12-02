// Gettext-style: the English sentence IS the key. Add a `my.js` catalog (same keys, Burmese values) and call setLocale('my').
import en from './en.js';
const catalogs = { en };
let locale = 'en';
export const setLocale = (l) => { if (catalogs[l]) locale = l; };
export const registerLocale = (l, dict) => { catalogs[l] = dict; };
export function t(key, vars = {}) {
  const s = (catalogs[locale] ?? {})[key] ?? en[key] ?? key;
  return s.replace(/\{(\w+)\}/g, (_, k) => vars[k] ?? '');
}
