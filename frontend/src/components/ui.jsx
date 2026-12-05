import { useRef, useEffect, createContext, useContext, useState, useCallback } from 'react';
import { motion, AnimatePresence, useReducedMotion } from 'framer-motion';
import { createPortal } from 'react-dom';
import { t } from '../i18n';

export function Button({ variant = 'primary', size, loading, children, className = '', ...p }) {
  const cls = `btn btn--${variant}${size ? ` btn--${size}` : ''} ${className}`;
  return <button type="button" className={cls} disabled={loading || p.disabled} aria-busy={loading || undefined} {...p}>{loading ? t('Please wait…') : children}</button>;
}
export function Input({ label, error, hint, id, as = 'input', ...p }) {
  const El = as; const eid = `${id}-err`;
  return (
    <div className={`field${error ? ' field--error' : ''}`}>
      <label htmlFor={id}>{label}</label>
      <El id={id} aria-invalid={!!error} aria-describedby={error ? eid : undefined} {...p} />
      {hint && !error && <span className="mute small">{hint}</span>}
      {error && <span id={eid} className="err" role="alert">{error}</span>}
    </div>
  );
}
export function Select({ label, id, options, error, ...p }) {
  return (
    <div className={`field${error ? ' field--error' : ''}`}><label htmlFor={id}>{label}</label>
      <select id={id} {...p}>{options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select>
      {error && <span className="err" role="alert">{error}</span>}
    </div>
  );
}
export function OTPInput({ value, onChange, length = 6, label = t('Verification code') }) {
  const refs = useRef([]); const digits = value.padEnd(length, ' ').split('');
  const set = (i, ch) => { const a = digits.slice(); a[i] = ch || ' '; onChange(a.join('').replace(/ /g, '').slice(0, length)); };
  return (
    <div className="otp" role="group" aria-label={label}>
      {digits.map((d, i) => (
        <input key={i} ref={(el) => (refs.current[i] = el)} inputMode="numeric" autoComplete={i === 0 ? 'one-time-code' : 'off'} maxLength={1} value={d.trim()} aria-label={`${label} ${i + 1}`}
          onChange={(e) => { const c = e.target.value.replace(/\D/g, ''); set(i, c); if (c && refs.current[i + 1]) refs.current[i + 1].focus(); }}
          onKeyDown={(e) => { if (e.key === 'Backspace' && !digits[i].trim() && refs.current[i - 1]) refs.current[i - 1].focus(); }}
          onPaste={(e) => { e.preventDefault(); onChange(e.clipboardData.getData('text').replace(/\D/g, '').slice(0, length)); }} />
      ))}
    </div>
  );
}
export const Skeleton = ({ w = '100%', h = 20 }) => <div className="skeleton" style={{ width: w, height: h }} aria-hidden="true" />;
export const Badge = ({ tone, children }) => <span className={`badge${tone ? ` badge--${tone}` : ''}`}>{children}</span>;
export const LiveBadge = ({ stale }) => <span className={`live${stale ? ' live--stale' : ''}`} role="status">{stale ? t('Last known location') : t('Live')}</span>;
export const GlassCard = ({ children, className = '', ...p }) => <div className={`glass ${className}`} {...p}>{children}</div>;
export const ProgressBar = ({ value, label }) => (
  <div className="progress" role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.round(value * 100)}><span style={{ width: `${Math.round(value * 100)}%` }} /></div>
);
export function ProgressRing({ value, size = 56, label }) {
  const r = (size - 8) / 2, c = 2 * Math.PI * r;
  return (
    <svg width={size} height={size} role="img" aria-label={label ?? `${Math.round(value * 100)}%`}>
      <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="var(--blue-soft)" strokeWidth="6" />
      <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="var(--blue)" strokeWidth="6" strokeLinecap="round" strokeDasharray={c} strokeDashoffset={c * (1 - value)} transform={`rotate(-90 ${size / 2} ${size / 2})`} style={{ transition: 'stroke-dashoffset .8s' }} />
    </svg>
  );
}
export const PhotoFrame = ({ name, size = 44 }) => <span className="avatar" style={{ width: size, height: size }} aria-hidden="true">{(name || '?')[0]}</span>;
export function ChildChip({ child, selected, onSelect }) {
  return <button className="chip" aria-pressed={selected} onClick={() => onSelect(child.id)}><PhotoFrame name={child.full_name} size={36} />{child.full_name}</button>;
}
export const EmptyState = ({ title, children, action }) => <div className="empty"><h3>{title}</h3><p>{children}</p>{action}</div>;
export const ErrorState = ({ error, retry }) => (
  <div className="alert" role="alert">{error?.message ?? t('Something went wrong.')} {retry && <button className="link" onClick={retry}>{t('Try again')}</button>}</div>
);
export function UserCard({ name, subtitle, badges = [], action, online }) {
  return (
    <div className="li"><PhotoFrame name={name} />
      <div style={{ flex: 1, minWidth: 0 }}><strong>{name}</strong> {online && <span className="badge badge--ok">{t('Online now')}</span>}
        <div className="mute small">{subtitle}</div><div className="row" style={{ gap: 6, marginTop: 4 }}>{badges}</div></div>{action}</div>
  );
}
export function StatusTimeline({ items }) {
  return <ol className="steps" aria-label={t('Progress')}>{items.map((i, k) => <li key={k}><strong>{i.title}</strong>{i.sub && <div className="mute small">{i.sub}</div>}</li>)}</ol>;
}
export const ActionDock = ({ children, inline = false }) => <div className={`dock${inline ? ' dock--inline' : ''}`} role="group" aria-label={t('Quick actions')}>{children}</div>;

export function BottomSheet({ open, onClose, title, children }) {
  const [panel, setPanel] = useState(() => window.innerWidth >= 760);
  useEffect(() => { if (!open) return; const k = (e) => e.key === 'Escape' && onClose(); document.addEventListener('keydown', k); return () => document.removeEventListener('keydown', k); }, [open, onClose]);
  useEffect(() => {
    const update = () => setPanel(window.innerWidth >= 760);
    window.addEventListener('resize', update);
    return () => window.removeEventListener('resize', update);
  }, []);
  const enterExit = panel
    ? { initial: { x: '100%' }, animate: { x: 0 }, exit: { x: '100%' }, transition: { duration: .48, ease: [.8, 0, .2, 1] } }
    : { initial: { y: '100%' }, animate: { y: 0 }, exit: { y: '100%' }, transition: { type: 'spring', damping: 30, stiffness: 320 } };
  const overlay = (
    <AnimatePresence>
      {open && <>
        <motion.div className={`scrim${panel ? ' scrim--panel' : ''}`} initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} onClick={onClose} />
        <motion.div className={`sheet${panel ? ' sheet--panel' : ''}`} role="dialog" aria-modal="true" aria-label={title} {...enterExit}>
          {panel
            ? <header className="sheet__panel-header"><button className="iconbtn" type="button" aria-label={t('Back')} title={t('Back')} onClick={onClose}><span aria-hidden="true">←</span></button><h2>{title}</h2></header>
            : <><div className="sheet__grip" /><h2 style={{ fontSize: '1.4rem' }}>{title}</h2></>}
          {panel ? <div className="sheet__panel-content">{children}</div> : children}
        </motion.div>
      </>}
    </AnimatePresence>
  );
  return panel ? overlay : createPortal(overlay, document.body);
}

const ToastCtx = createContext(() => {});
export const useToast = () => useContext(ToastCtx);
export function ToastProvider({ children }) {
  const [items, setItems] = useState([]);
  const reduceMotion = useReducedMotion();
  const push = useCallback((msg, tone) => { const id = Math.random(); setItems((s) => [...s, { id, msg, tone }]); setTimeout(() => setItems((s) => s.filter((x) => x.id !== id)), 4500); }, []);
  return (<ToastCtx.Provider value={push}>{children}
    <div className="toasts" aria-live="polite"><AnimatePresence initial={false}>
      {items.map((i) => <motion.div key={i.id} layout className={`toast${i.tone === 'error' ? ' toast--error' : ''}`} role="status"
        initial={reduceMotion ? { opacity: 0 } : { opacity: 0, y: -14, scale: .96 }}
        animate={{ opacity: 1, y: 0, scale: 1 }}
        exit={reduceMotion ? { opacity: 0 } : { opacity: 0, y: -8, scale: .98 }}
        transition={{ duration: reduceMotion ? 0 : .2, ease: 'easeOut' }}>
        {i.msg}
      </motion.div>)}
    </AnimatePresence></div></ToastCtx.Provider>);
}
