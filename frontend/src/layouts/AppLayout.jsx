import { NavLink, Outlet, Link, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext';
import MapView from '../components/MapView';
import NotificationBell from '../components/NotificationBell';
import LanguageSwitcher from '../components/LanguageSwitcher';
import { t } from '../i18n';
import { useEffect, useRef, useState } from 'react';
import { api } from '../api/client';

export default function AppLayout() {
  const { user, signOut } = useAuth(); const nav = useNavigate(); const { pathname } = useLocation(); const [menu, setMenu] = useState(false); const [panelWidth, setPanelWidth] = useState(600); const [minimized, setMinimized] = useState(false); const [sheetSnap, setSheetSnap] = useState('peek'); const [sheetDragHeight, setSheetDragHeight] = useState(null); const [pickHome, setPickHome] = useState(false); const [pickedHome, setPickedHome] = useState(null); const sheetDrag = useRef(null);
  const isTrip = pathname.startsWith('/trip/');
  const isParent = user?.account_type === 'adult';
  const resizePanel = (event) => setPanelWidth(Math.max(300, Math.min(window.innerWidth - 40, event.clientX - 20)));
  const adjustPanelWidth = (event) => {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    event.preventDefault();
    setPanelWidth((width) => Math.max(300, Math.min(window.innerWidth - 40, width + (event.key === 'ArrowRight' ? 24 : -24))));
  };
  const startSheetDrag = (event) => {
    const height = event.currentTarget.closest('.app__panel').getBoundingClientRect().height;
    sheetDrag.current = { y: event.clientY, height };
    setSheetDragHeight(height);
    event.preventDefault();
    event.currentTarget.setPointerCapture(event.pointerId);
  };
  const moveSheetDrag = (event) => {
    if (sheetDrag.current === null) return;
    const height = Math.max(96, Math.min(window.innerHeight, sheetDrag.current.height - (event.clientY - sheetDrag.current.y)));
    setSheetDragHeight(height);
  };
  const finishSheetDrag = (event) => {
    if (sheetDrag.current === null) return;
    const distance = event.clientY - sheetDrag.current.y;
    if (Math.abs(distance) <= 12) setSheetSnap((snap) => snap === 'full' ? 'peek' : 'full');
    else {
      const height = Math.max(96, Math.min(window.innerHeight, sheetDrag.current.height - distance));
      const presets = [
        { snap: 'peek', height: 96 },
        { snap: 'partial', height: window.innerHeight * .75 },
        { snap: 'full', height: window.innerHeight },
      ];
      const nearest = presets.reduce((best, preset) => Math.abs(preset.height - height) < Math.abs(best.height - height) ? preset : best);
      setSheetSnap(nearest.snap);
    }
    sheetDrag.current = null;
    setSheetDragHeight(null);
  };
  useEffect(() => { if (!user?.is_adult) return; const h = () => api('/presence/heartbeat', { method: 'POST' }).catch(() => {}); h(); const i = setInterval(h, 60_000); return () => clearInterval(i); }, [user?.is_adult]);   // presence ~60 s (only sent if opted in)
  useEffect(() => {
    const onMode = (event) => { const enabled = Boolean(event.detail); setPickHome(enabled); if (!enabled) setPickedHome(null); };
    window.addEventListener('ridebuddy:home-map-mode', onMode);
    return () => window.removeEventListener('ridebuddy:home-map-mode', onMode);
  }, []);
  const handleHomeMapPick = (point) => {
    setPickedHome(point);
    window.dispatchEvent(new CustomEvent('ridebuddy:home-map-picked', { detail: point }));
  };
  const links = [['/home', t('Home')], ...(isParent ? [['/find', t('Find a Ride')]] : []), ...(user?.is_adult ? [['/chat', t('Chat')]] : []), ...(isParent ? [['/group', t('Group')]] : [])];
  const accountActions = <>
    <LanguageSwitcher />
    <NotificationBell />
    <div style={{ position: 'relative' }}>
      <button className="iconbtn" aria-label={t('Profile menu')} aria-expanded={menu} onClick={() => setMenu(!menu)}><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4" /><path d="M4.5 21a7.5 7.5 0 0 1 15 0" /></svg></button>
      {menu && <div className="glass menu" role="menu" onClick={() => setMenu(false)}>
        <strong style={{ padding: 8, display: 'block' }}>{user?.full_name}</strong>
        <Link to="/profile" role="menuitem">{t('Profile & verification')}</Link>
        {isParent && <Link to="/children" role="menuitem">{t('My children')}</Link>}
        <Link to="/privacy" role="menuitem">{t('Privacy & data')}</Link>
        <button className="item" role="menuitem" onClick={async () => { await signOut(); nav('/'); }}>{t('Log out')}</button>
      </div>}
    </div>
  </>;
  return (
    <div className={`app${isTrip ? '' : ' app--map-shell'}`}>
      {!isTrip && <MapView className="app__map" interactive pickHome={pickHome} home={pickedHome} onPickHome={handleHomeMapPick} />}
      <a href="#main" className="sr-only">{t('Skip to content')}</a>
      <header className="topbar app__header">
        <Link to="/home" className="brand">Ride<b>Buddy</b></Link>
        <nav className="pill pill--bottom" aria-label={t('Main')}>
          {links.map(([to, label]) => <NavLink key={to} to={to} end={to === '/home'}>{label}</NavLink>)}
        </nav>
        <div className="app__header-actions">{accountActions}</div>
      </header>
      <div className={isTrip ? undefined : `app__panel${minimized ? ' app__panel--minimized' : ''}${sheetDragHeight === null ? '' : ' app__panel--sheet-dragging'} app__panel--sheet-${sheetSnap}`} style={isTrip ? undefined : { '--app-panel-width': `${panelWidth}px`, ...(sheetDragHeight === null ? {} : { '--app-sheet-drag-height': `${sheetDragHeight}px` }) }}>
        {!isTrip && <button className="app__grip" type="button" aria-label={t(sheetSnap === 'full' ? 'Collapse sheet' : 'Expand sheet')} aria-expanded={sheetSnap === 'full'}
          onClick={(event) => { if (event.detail === 0) setSheetSnap((snap) => snap === 'full' ? 'peek' : 'full'); }}
          onPointerDown={startSheetDrag} onPointerMove={moveSheetDrag} onPointerUp={finishSheetDrag}
          onPointerCancel={() => { sheetDrag.current = null; setSheetDragHeight(null); }}>
          <span aria-hidden="true" />
        </button>}
        {!isTrip && <button className="app__restore" type="button" aria-label={t('Restore panel')} title={t('Restore panel')} onClick={() => setMinimized(false)}>+</button>}
        {!isTrip && <div className="app__resize" role="separator" aria-orientation="vertical" aria-label={t('Resize panel')}
          aria-valuemin={300} aria-valuemax={Math.max(300, window.innerWidth - 40)} aria-valuenow={panelWidth} tabIndex={0} title={t('Drag to resize')}
          onKeyDown={adjustPanelWidth}
          onPointerDown={(event) => { event.preventDefault(); event.currentTarget.setPointerCapture(event.pointerId); resizePanel(event); }}
          onPointerMove={(event) => { if (event.currentTarget.hasPointerCapture(event.pointerId)) resizePanel(event); }}>
          <span className="app__resize-grip" aria-hidden="true" />
        </div>}
        {!isTrip && <button className="iconbtn app__minimize" type="button" aria-label={t('Minimize panel')} title={t('Minimize panel')} onClick={() => setMinimized(true)}>−</button>}
        <main id="main" className={isTrip ? undefined : 'app__content'}><Outlet /></main>
      </div>
    </div>
  );
}
