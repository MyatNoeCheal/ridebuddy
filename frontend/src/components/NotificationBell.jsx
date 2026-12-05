import { useState, useRef, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import { useNotifications } from '../api/hooks';
import { api } from '../api/client';
import { t } from '../i18n';

export default function NotificationBell() {
  const { data } = useNotifications(); const qc = useQueryClient(); const nav = useNavigate();
  const [open, setOpen] = useState(false); const ref = useRef(null);
  const reduceMotion = useReducedMotion();
  useEffect(() => { const h = (e) => { if (ref.current && !ref.current.contains(e.target)) setOpen(false); }; document.addEventListener('mousedown', h); return () => document.removeEventListener('mousedown', h); }, []);
  const go = async (n) => { setOpen(false); if (!n.is_read) { await api(`/notifications/${n.id}/read`, { method: 'POST' }).catch(() => {}); qc.invalidateQueries({ queryKey: ['notifications'] }); } if (n.link) nav(n.link); };
  const unread = data?.unread ?? 0;
  return (
    <div style={{ position: 'relative' }} ref={ref}>
      <motion.button className="iconbtn" type="button" aria-label={unread ? t('Notifications, {n} unread', { n: unread }) : t('Notifications')} aria-expanded={open} onClick={() => setOpen(!open)}
        whileTap={reduceMotion ? undefined : { scale: .88 }} transition={reduceMotion ? { duration: 0 } : { type: 'spring', stiffness: 500, damping: 22 }}>
        <motion.span aria-hidden="true" animate={reduceMotion ? undefined : { rotate: open ? [0, -14, 14, -10, 10, 0] : 0 }} transition={{ duration: .4, ease: 'easeInOut' }}>🔔</motion.span>
        {unread > 0 && <span className="dot" aria-hidden="true">{unread > 9 ? '9+' : unread}</span>}
      </motion.button>
      <AnimatePresence initial={false}>
        {open && (
        <motion.div className="glass menu" role="menu" initial={reduceMotion ? { opacity: 0 } : { opacity: 0, y: -10 }}
          animate={{ opacity: 1, y: 0 }} exit={reduceMotion ? { opacity: 0 } : { opacity: 0, y: -8 }}
          transition={{ duration: reduceMotion ? 0 : .18, ease: 'easeOut' }}>
      <button className="iconbtn" aria-label={unread ? t('Notifications, {n} unread', { n: unread }) : t('Notifications')} aria-expanded={open} onClick={() => setOpen(!open)}>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" /><path d="M10 21h4" /></svg>{unread > 0 && <span className="dot" aria-hidden="true">{unread > 9 ? '9+' : unread}</span>}
      </button>
      {open && (
        <div className="glass menu" role="menu">
          <div className="row row--between" style={{ padding: '4px 8px' }}><strong>{t('Notifications')}</strong>
            {unread > 0 && <button className="link" onClick={async () => { await api('/notifications/read-all', { method: 'POST' }); qc.invalidateQueries({ queryKey: ['notifications'] }); }}>{t('Mark all read')}</button>}</div>
          {!data?.items?.length && <p className="mute" style={{ padding: 12 }}>{t('Nothing yet. We will tell you when something happens.')}</p>}
          {data?.items?.map((n) => <button key={n.id} role="menuitem" className={`item${n.is_read ? '' : ' unread'}`} onClick={() => go(n)}>{n.message}<div className="mute small">{new Date(n.created_at.replace(' ', 'T') + 'Z').toLocaleString()}</div></button>)}
        </motion.div>
        )}
      </AnimatePresence>
    </div>
  );
}
