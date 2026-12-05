import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { getLocale, setLocale, t } from '../i18n';

describe('language selection', () => {
  let originalStorage;

  beforeEach(() => {
    originalStorage = Object.getOwnPropertyDescriptor(window, 'localStorage');
    const values = new Map();
    Object.defineProperty(window, 'localStorage', {
      configurable: true,
      value: {
        getItem: (key) => values.get(key) ?? null,
        setItem: (key, value) => values.set(key, String(value)),
        removeItem: (key) => values.delete(key),
      },
    });
  });

  afterEach(() => {
    setLocale('en');
    if (originalStorage) Object.defineProperty(window, 'localStorage', originalStorage);
    else delete window.localStorage;
  });

  it('switches to Burmese, interpolates values, and persists the selection', () => {
    setLocale('my');

    expect(getLocale()).toBe('my');
    expect(t('Log in')).toBe('ဝင်ရန်');
    expect(t('auth.otp.sent', { phone: '09 12345678' })).toContain('09 12345678');
    expect(window.localStorage.getItem('rb_locale')).toBe('my');
    expect(document.documentElement.lang).toBe('my');
  });
});
