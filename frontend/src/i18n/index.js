// Gettext-style: the English sentence is the key for both catalogs.
import { useSyncExternalStore } from 'react';
import en from './en.js';
import my from './my.js';
const catalogs = { en, my };
const storageKey = 'ridebuddy.language';
const readStoredLocale = () => typeof window !== 'undefined' && window.localStorage.getItem(storageKey) === 'my' ? 'my' : 'en';
let locale = readStoredLocale();
if (typeof document !== 'undefined') document.documentElement.lang = locale;
const listeners = new Set();
const subscribe = (listener) => { listeners.add(listener); return () => listeners.delete(listener); };
export const setLocale = (next) => {
  if (!catalogs[next] || locale === next) return;
  locale = next;
  if (typeof window !== 'undefined') window.localStorage.setItem(storageKey, locale);
  if (typeof document !== 'undefined') document.documentElement.lang = locale;
  listeners.forEach((listener) => listener());
};
export const registerLocale = (language, dictionary) => { catalogs[language] = dictionary; };
export const useLocale = () => useSyncExternalStore(subscribe, () => locale, () => 'en');
export function t(key, vars = {}) {
  const s = (catalogs[locale] ?? {})[key] ?? en[key] ?? key;
  return s.replace(/\{(\w+)\}/g, (_, k) => vars[k] ?? '');
}
