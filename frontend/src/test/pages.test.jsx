// Renders every main screen against the real API (run the PHP server + seeded DB first). See README → Testing.
import { describe, it, expect, beforeAll, vi } from 'vitest';
import { fireEvent, render, screen, waitFor, cleanup } from '@testing-library/react';
import { MemoryRouter, useLocation } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import App from '../App';
import { AuthProvider } from '../auth/AuthContext';
import { ToastProvider } from '../components/ui';
import { authApi, tokenStore } from '../api/client';
import { setLocale } from '../i18n';

async function login(phone) {
  const r = await fetch('/api/auth/login', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ phone, password: 'Demo#2026pass' }) });
  tokenStore.set((await r.json()).data.token);
}
function CurrentPath() { return <output data-testid="current-path">{useLocation().pathname}</output>; }
function mount(path) {
  const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(<QueryClientProvider client={qc}><MemoryRouter initialEntries={[path]}><CurrentPath /><ToastProvider><AuthProvider><App /></AuthProvider></ToastProvider></MemoryRouter></QueryClientProvider>);
}
const seen = async (re) => waitFor(() => expect(screen.getAllByText(re).length).toBeGreaterThan(0), { timeout: 8000 });

describe('public pages', () => {
  it('landing renders the headline and sections', async () => { mount('/'); await seen(/relax about/i); expect(screen.getByText(/Built around safety/i)).toBeTruthy(); expect(screen.getByText(/40,000 MMK/)).toBeTruthy(); cleanup(); });
  it('login page distinguishes parent sign-in from child login', async () => {
    sessionStorage.clear();
    setLocale('en');
    mount('/login');
    await seen(/calmer/i);
    expect(screen.getByRole('heading', { name: 'Adult' })).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Child login' }).className).toContain('auth__child-link');
    cleanup();
  });
  it('switches the login form language and remembers the choice', async () => {
    sessionStorage.clear();
    localStorage.removeItem('ridebuddy.language');
    setLocale('en');
    mount('/login');
    fireEvent.click(screen.getByRole('button', { name: 'Switch to Burmese' }));
    expect(screen.getByRole('heading', { name: 'လူကြီး' })).toBeTruthy();
    expect(screen.getByLabelText('ဖုန်းနံပါတ်')).toBeTruthy();
    expect(localStorage.getItem('ridebuddy.language')).toBe('my');
    fireEvent.click(screen.getByRole('button', { name: 'အင်္ဂလိပ်ဘာသာသို့ ပြောင်းမည်' }));
    expect(screen.getByRole('heading', { name: 'Adult' })).toBeTruthy();
    cleanup();
    localStorage.removeItem('ridebuddy.language');
    setLocale('en');
  });
  it('redirects to home after a successful login', async () => {
    sessionStorage.clear();
    vi.spyOn(authApi, 'login').mockResolvedValue({ token: 'test-token' });
    vi.spyOn(authApi, 'me').mockResolvedValue({ user: { account_type: 'adult', full_name: 'Demo Parent' }, children: [] });
    try {
      mount('/login');
      fireEvent.change(screen.getByLabelText('Phone number'), { target: { value: '09770000001' } });
      fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'Demo#2026pass' } });
      fireEvent.click(screen.getByRole('button', { name: 'Log in' }));
      await waitFor(() => expect(screen.getByTestId('current-path').textContent).toBe('/home'));
    } finally {
      cleanup();
      tokenStore.clear();
      vi.restoreAllMocks();
    }
  });
  it('child login uses a one-time code and saves a device secret', async () => {
    sessionStorage.clear();
    const childLogin = vi.spyOn(authApi, 'childLogin').mockResolvedValue({ token: 'child-token' });
    vi.spyOn(authApi, 'me').mockResolvedValue({ user: { account_type: 'student', full_name: 'Demo Child' } });
    try {
      mount('/login');
      fireEvent.click(await screen.findByRole('button', { name: 'Child login' }));
      for (const [index, digit] of '012345'.split('').entries()) {
        fireEvent.change(screen.getByLabelText(`Verification code ${index + 1}`), { target: { value: digit } });
      }
      fireEvent.click(screen.getByRole('button', { name: 'Log in with code' }));
      await waitFor(() => expect(childLogin).toHaveBeenCalledOnce());
      const [body] = childLogin.mock.calls[0];
      expect(body.code).toBe('012345');
      expect(body.device_secret).toMatch(/^[a-f0-9]{64}$/);
      expect(document.cookie).toContain('rb_child_device=');
      await waitFor(() => expect(screen.getByTestId('current-path').textContent).toBe('/home'));
    } finally {
      cleanup();
      document.cookie = 'rb_child_device=; Max-Age=0; Path=/';
      tokenStore.clear();
      vi.restoreAllMocks();
    }
  });
  it('private route redirects to login when signed out', async () => { sessionStorage.clear(); mount('/home'); await seen(/calmer/i); cleanup(); });
  it('share link with bad token shows friendly message', async () => { mount('/s/' + 'a'.repeat(64)); await seen(/no longer active/i); cleanup(); });
});
describe('parent app (signed in as the demo driver-parent)', () => {
  beforeAll(async () => { await login('09770000001'); });
  it('home shows the selected child and journey', async () => { mount('/home'); await seen(/Maung/); await seen(/Home/); expect(screen.getByText('SOS')).toBeTruthy(); cleanup(); });
  it('find a ride', async () => { mount('/find'); await seen(/Verified families nearby/i); await seen(/U Z\./); cleanup(); });
  it('chat list', async () => { mount('/chat'); await seen(/U Z\./); cleanup(); });
  it('group list + detail shows cost per child', async () => { mount('/group'); await seen(/Bahan Morning Run/); cleanup(); mount('/group/1'); await seen(/60,000 MMK/); await seen(/Driver rota/i); cleanup(); });
  it('profile shows verification list and eligibility', async () => { mount('/profile'); await seen(/Driving licence/i); await seen(/You are verified to drive/i); cleanup(); });
  it('children page is accessible from the panel tabs', async () => {
    mount('/home');
    const childrenTab = await screen.findByRole('link', { name: 'My children' });
    fireEvent.click(childrenTab);
    expect(screen.getByRole('heading', { name: 'My children' })).toBeTruthy();
    await seen(/Maung Maung/);
    expect(screen.queryByText('Yangon Sunrise International School')).toBeNull();
    fireEvent.click(screen.getByRole('link', { name: /view information for maung maung/i }));
    await seen(/Maung Maung/);
    expect(screen.getByText('Yangon Sunrise International School')).toBeTruthy();
    expect(screen.getByTestId('current-path').textContent).toBe('/children/1');
    await waitFor(() => expect(document.querySelector('.panel-navigation-view')).not.toBeNull());
    fireEvent.click(screen.getByRole('button', { name: 'Back' }));
    await waitFor(() => expect(screen.getByTestId('current-path').textContent).toBe('/children'));
    cleanup();
  });
  it('tab navigation returns to the standard page view', async () => {
    mount('/home');
    await seen(/Maung/);
    fireEvent.click(screen.getByRole('button', { name: 'Profile menu' }));
    fireEvent.click(screen.getByRole('link', { name: 'Profile & verification' }));
    await waitFor(() => expect(document.querySelector('.panel-navigation-view')).not.toBeNull());
    fireEvent.click(screen.getByRole('link', { name: 'Home' }));
    await waitFor(() => expect(screen.getByTestId('current-path').textContent).toBe('/home'));
    await waitFor(() => expect(document.querySelector('.panel-navigation-view')).toBeNull());
    cleanup();
  });
  it('privacy page', async () => { mount('/privacy'); await seen(/Location sharing/i); cleanup(); });
});
describe('admin app', () => {
  it('shows staff login', async () => { mount('/admin'); await seen(/RideBuddy staff/i); cleanup(); });
});
