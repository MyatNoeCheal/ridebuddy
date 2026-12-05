import { useState } from 'react';
import { motion } from 'framer-motion';
import { Navigate, useNavigate } from 'react-router-dom';
import { authApi } from '../api/client';
import { useAuth } from '../auth/AuthContext';
import { Button, Input, Select, OTPInput } from '../components/ui';
import LanguageSwitcher from '../components/LanguageSwitcher';
import { t } from '../i18n';

const CHILD_DEVICE_COOKIE = 'rb_child_device';
function readChildDeviceSecret() {
  if (typeof document === 'undefined') return '';
  return document.cookie.split(';').map((cookie) => cookie.trim()).find((cookie) => cookie.startsWith(`${CHILD_DEVICE_COOKIE}=`))?.split('=').slice(1).join('=') ?? '';
}
function createChildDeviceSecret() {
  const bytes = new Uint8Array(32);
  window.crypto.getRandomValues(bytes);
  return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
}
function saveChildDeviceSecret(secret) {
  const secure = window.location.protocol === 'https:' ? '; Secure' : '';
  document.cookie = `${CHILD_DEVICE_COOKIE}=${secret}; Max-Age=31536000; Path=/; SameSite=Strict${secure}`;
}

export default function AuthPage() {
  const nav = useNavigate(); const { signIn, user, loading } = useAuth();
  const [mode, setMode] = useState('login');          // login | signup | otp | forgot | reset | child
  const [f, setF] = useState({ account_type: 'adult', full_name: '', phone: '', password: '', birth_date: '', code: '', new_password: '', accept_terms: false });
  const [showPassword, setShowPassword] = useState(false);
  const [busy, setBusy] = useState(false); const [err, setErr] = useState(''); const [fields, setFields] = useState({}); const [info, setInfo] = useState('');
  const up = (k) => (e) => setF({ ...f, [k]: e.target.value });
  if (loading) return null;
  if (user) return <Navigate to="/home" replace />;

  async function run(fn) {
    setBusy(true); setErr(''); setFields({}); setInfo('');
    try { await fn(); }
    catch (e) {
      setFields(e.fields ?? {}); setErr(e.message);
      if (e.code === 'phone_not_verified') setMode('otp');
    } finally { setBusy(false); }
  }
  const done = (d) => { signIn(d.token); nav('/home'); };

  const submit = (e) => { e.preventDefault(); run(async () => {
    if (mode === 'login') done(await authApi.login({ phone: f.phone, password: f.password }));
    else if (mode === 'signup') { await authApi.register(f); setMode('otp'); }
    else if (mode === 'otp') done(await authApi.verify({ phone: f.phone, code: f.code }));
    else if (mode === 'child') {
      const secret = createChildDeviceSecret();
      const result = await authApi.childLogin({ code: f.code, device_secret: secret });
      saveChildDeviceSecret(secret);
      done(result);
    }
    else if (mode === 'forgot') { await authApi.requestOtp({ phone: f.phone, purpose: 'reset' }); setMode('reset'); }
    else if (mode === 'reset') { await authApi.reset({ phone: f.phone, code: f.code, new_password: f.new_password }); setMode('login'); setInfo(t('auth.reset.done')); }
  }); };

  const continueOnDevice = () => run(async () => done(await authApi.childDevice({ device_secret: readChildDeviceSecret() })));
  const showTabs = mode === 'login' || mode === 'signup';
  return (
    <main className="auth">
      <section className="auth__story" aria-label="RideBuddy">
        <h1>{t('auth.story.a')}<em>{t('auth.story.b')}</em>{t('auth.story.c')}</h1>
        <p style={{ color: '#c3cde3', maxWidth: '40ch' }}>{t('auth.story.body')}</p>
      </section>
      <section className="auth__form">
        <form className="auth__box" onSubmit={submit} noValidate>
          <div className="auth__locale"><LanguageSwitcher /></div>
          {showTabs && <h2 className="auth__section-title">{t('auth.adult.heading')}</h2>}
          <div className="language-switcher-row"><LanguageSwitcher /></div>
          {showTabs && (
            <div className="tabs" role="tablist">
              <motion.span
                className="tabs__indicator"
                initial={false}
                animate={{ x: mode === 'login' ? '0%' : '100%' }}
                transition={{ type: 'spring', stiffness: 520, damping: 42 }}
                aria-hidden="true"
              />
              {['login', 'signup'].map((m) => (
                <button type="button" key={m} role="tab" aria-selected={mode === m} onClick={() => { setMode(m); setErr(''); setFields({}); }}>
                  <span>{t(`auth.${m}`)}</span>
                </button>
              ))}
            </div>
          )}
          {info && <div className="alert" style={{ background: '#e8f6ec', color: 'var(--ok)' }} role="status">{info}</div>}
          {err && <div className="alert" role="alert">{err}</div>}

          {mode === 'signup' && <>
            <Select id="type" label={t('auth.type')} value={f.account_type} onChange={up('account_type')}
              options={[{ value: 'adult', label: t('auth.type.adult') }, { value: 'student', label: t('auth.type.student') }]} />
            <Input id="name" label={t('auth.name')} value={f.full_name} onChange={up('full_name')} error={fields.full_name} autoComplete="name" />
            <Input id="birth" type="date" label={t('auth.birth')} value={f.birth_date} onChange={up('birth_date')} error={fields.birth_date} />
          </>}
          {['login', 'signup', 'forgot'].includes(mode) &&
            <Input id="phone" type="tel" label={t('auth.phone')} value={f.phone} onChange={up('phone')} error={fields.phone} autoComplete="tel" placeholder="09 …" />}
          {['login', 'signup'].includes(mode) &&
            <div className={`field${fields.password ? ' field--error' : ''}`}>
              <label htmlFor="pw">{t('auth.password')}</label>
              <div className="password-field">
                <input id="pw" type={showPassword ? 'text' : 'password'} value={f.password} onChange={up('password')} aria-invalid={!!fields.password}
                  aria-describedby={fields.password ? 'pw-err' : undefined} autoComplete={mode === 'login' ? 'current-password' : 'new-password'} />
                <button type="button" className="password-field__toggle" aria-label={t(showPassword ? 'Hide password' : 'Show password')} aria-pressed={showPassword}
                  title={t(showPassword ? 'Hide password' : 'Show password')} onClick={() => setShowPassword((visible) => !visible)}>
                  <svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M2.5 12s3.4-6.5 9.5-6.5 9.5 6.5 9.5 6.5-3.4 6.5-9.5 6.5S2.5 12 2.5 12Z" />
                    {showPassword ? <><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2" /><path d="m4 4 16 16" /></> : <><circle cx="12" cy="12" r="3" /></>}
                  </svg>
                </button>
              </div>
              {mode === 'signup' && <span className="mute small">{t('auth.password.hint')}</span>}
              {fields.password && <span id="pw-err" className="err" role="alert">{fields.password}</span>}
            </div>}

          {['otp', 'reset'].includes(mode) && <>
            <h2 style={{ fontSize: '1.5rem' }}>{mode === 'otp' ? t('auth.otp.title') : t('auth.reset.title')}</h2>
            <p style={{ color: 'var(--mute)' }}>{t('auth.otp.sent', { phone: f.phone })}</p>
            <OTPInput value={f.code} onChange={(v) => setF({ ...f, code: v })} />
            {fields.code && <p className="err" role="alert" style={{ color: 'var(--danger)' }}>{fields.code}</p>}
            {mode === 'reset' && <div style={{ marginTop: 16 }}><Input id="np" type="password" label={t('auth.reset.new')} value={f.new_password} onChange={up('new_password')} error={fields.new_password} autoComplete="new-password" /></div>}
          </>}
          {mode === 'child' && <>
            <h2 style={{ fontSize: '1.5rem' }}>{t('auth.child.title')}</h2>
            <p style={{ color: 'var(--mute)' }}>{t('auth.child.prompt')}</p>
            <OTPInput value={f.code} onChange={(v) => setF({ ...f, code: v })} />
            {fields.code && <p className="err" role="alert" style={{ color: 'var(--danger)' }}>{fields.code}</p>}
          </>}

          {mode === 'signup' && <label className="row" style={{ marginBottom: 12, alignItems: 'flex-start', flexWrap: 'nowrap' }}><input type="checkbox" checked={f.accept_terms} onChange={(e) => setF({ ...f, accept_terms: e.target.checked })} aria-describedby="terms-err" /><span className="small">{t('I accept the terms and privacy notice.')}</span></label>}
          {fields.accept_terms && <p id="terms-err" className="err" role="alert" style={{ color: 'var(--danger)' }}>{fields.accept_terms}</p>}
          {mode === 'signup' && f.account_type === 'student' && <p className="mute small">{t('Student accounts are for ages 18–20. If your child is under 18, a parent adds them from the parent account.')}</p>}
          <Button size="lg" loading={busy} style={{ width: '100%', marginTop: 8 }} type="submit">
            {{ login: t('auth.submit.login'), signup: t('auth.submit.signup'), otp: t('auth.otp.verify'), forgot: t('auth.reset.send'), reset: t('auth.reset.submit'), child: t('auth.child.submit') }[mode]}
          </Button>
          {mode === 'login' && <div className="auth__login-links">
            <button type="button" className="link" onClick={() => setMode('forgot')}>{t('auth.forgot')}</button>
            <button type="button" className="link auth__child-link" onClick={() => { setMode('child'); setErr(''); setFields({}); }}>{t('auth.child.entry')}</button>
          </div>}
          {mode === 'child' && readChildDeviceSecret() && <button type="button" className="link" disabled={busy} onClick={continueOnDevice}>{t('auth.child.continue')}</button>}
          {['forgot', 'reset', 'otp', 'child'].includes(mode) && <button type="button" className="link" onClick={() => setMode('login')}>{t('auth.back')}</button>}
        </form>
      </section>
    </main>
  );
}
