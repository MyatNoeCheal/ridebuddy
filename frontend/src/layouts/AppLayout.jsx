import { NavLink, Outlet, Link, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext';
import NotificationBell from '../components/NotificationBell';
import { t } from '../i18n';
import { useEffect, useState } from 'react';
import { api } from '../api/client';

export default function AppLayout() {
  const { user, signOut } = useAuth(); const nav = useNavigate(); const [menu, setMenu] = useState(false);
  const isParent = user?.account_type === 'adult';
  useEffect(() => { if (!user?.is_adult) return; const h = () => api('/presence/heartbeat', { method: 'POST' }).catch(() => {}); h(); const i = setInterval(h, 60_000); return () => clearInterval(i); }, [user?.is_adult]);   // presence ~60 s (only sent if opted in)
  const links = [['/home', t('Home')], ...(isParent ? [['/find', t('Find a Ride')]] : []), ...(user?.is_adult ? [['/chat', t('Chat')]] : []), ...(isParent ? [['/group', t('Group')]] : [])];
  return (
    <div className="app">
      <a href="#main" className="sr-only">{t('Skip to content')}</a>
      <header className="topbar">
        <Link to="/home" className="brand">Ride<b>Buddy</b></Link>
        <div className="row" style={{ gap: 10, position: 'relative' }}>
          <NotificationBell />
          <button className="iconbtn" aria-label={t('Profile menu')} aria-expanded={menu} onClick={() => setMenu(!menu)}><span aria-hidden="true">👤</span></button>
          {menu && <div className="glass menu" role="menu" onClick={() => setMenu(false)}>
            <strong style={{ padding: 8, display: 'block' }}>{user?.full_name}</strong>
            <Link to="/profile" role="menuitem">{t('Profile & verification')}</Link>
            {isParent && <Link to="/children" role="menuitem">{t('My children')}</Link>}
            <Link to="/privacy" role="menuitem">{t('Privacy & data')}</Link>
            <button className="item" role="menuitem" onClick={async () => { await signOut(); nav('/'); }}>{t('Log out')}</button></div>}
        </div>
      </header>
      <nav className="pill pill--bottom" aria-label={t('Main')} style={{ margin: '0 auto' }}>
        {links.map(([to, label]) => <NavLink key={to} to={to} end={to === '/home'}>{label}</NavLink>)}
      </nav>
      <main id="main"><Outlet /></main>
    </div>
  );
}
