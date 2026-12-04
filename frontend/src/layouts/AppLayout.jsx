import { Outlet, Link, useLocation, useNavigate } from 'react-router-dom';
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import { useAuth } from '../auth/AuthContext';
import MapView from '../components/MapView';
import NotificationBell from '../components/NotificationBell';
import AppTabBar from '../components/AppTabBar';
import { t } from '../i18n';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { api } from '../api/client';

export default function AppLayout() {
  const { user, signOut } = useAuth(); const nav = useNavigate(); const location = useLocation(); const { pathname } = location; const [menu, setMenu] = useState(false); const [panelWidth, setPanelWidth] = useState(() => pathname.startsWith('/children') ? 380 : 600); const [windowWidth, setWindowWidth] = useState(() => window.innerWidth); const [panelNavigation, setPanelNavigation] = useState(() => Boolean(location.state?.panelNavigation || pathname.startsWith('/children/'))); const [allowPanelExit, setAllowPanelExit] = useState(false); const [minimized, setMinimized] = useState(false); const [sheetSnap, setSheetSnap] = useState('peek'); const [sheetDragHeight, setSheetDragHeight] = useState(null); const sheetDrag = useRef(null); const previousLocation = useRef(location.key);
  const reduceMotion = useReducedMotion();
  const isTrip = pathname.startsWith('/trip/');
  const isChildren = pathname.startsWith('/children');
  const isChildDetail = pathname.startsWith('/children/');
  const showPanelNavigation = !location.state?.mainTabBarNavigation && (location.key !== previousLocation.current || panelNavigation);
  const showPanelTransitions = !location.state?.mainTabBarNavigation || location.state?.panelBackNavigation || allowPanelExit;
  const isParent = user?.account_type === 'adult';
  const accountActionsInPanel = !isTrip && !minimized && (windowWidth <= 759 ? sheetSnap !== 'peek' : panelWidth + 148 > windowWidth);
  useLayoutEffect(() => {
    if (previousLocation.current === location.key) return;
    previousLocation.current = location.key;
    setPanelNavigation(!location.state?.mainTabBarNavigation);
  }, [location.key, location.state]);
  const resizePanel = (event) => setPanelWidth(Math.max(300, Math.min(window.innerWidth - 40, event.clientX - 20)));
  const handlePanelBack = () => { setAllowPanelExit(true); nav(-1); };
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
  useEffect(() => { if (isChildren) setSheetSnap('full'); }, [isChildren]);
  useEffect(() => { const updateWidth = () => setWindowWidth(window.innerWidth); window.addEventListener('resize', updateWidth); return () => window.removeEventListener('resize', updateWidth); }, []);
  useEffect(() => { if (!user?.is_adult) return; const h = () => api('/presence/heartbeat', { method: 'POST' }).catch(() => {}); h(); const i = setInterval(h, 60_000); return () => clearInterval(i); }, [user?.is_adult]);   // presence ~60 s (only sent if opted in)
  const links = [['/home', t('Home')], ...(isParent ? [['/find', t('Find a Ride')]] : []), ...(user?.is_adult ? [['/chat', t('Chat')]] : []), ...(isParent ? [['/group', t('Group')], ['/children', t('My children')]] : [])];
  const accountActions = <>
    <NotificationBell />
    <div style={{ position: 'relative' }}>
      <button className="iconbtn" aria-label={t('Profile menu')} aria-expanded={menu} onClick={() => setMenu(!menu)}><span aria-hidden="true">👤</span></button>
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
      {!isTrip && <MapView className="app__map" />}
      {!isTrip && !accountActionsInPanel && <div className="app__account-actions">{accountActions}</div>}
      <div className={isTrip ? undefined : `app__panel${minimized ? ' app__panel--minimized' : ''}${sheetDragHeight === null ? '' : ' app__panel--sheet-dragging'} app__panel--sheet-${sheetSnap}`} style={isTrip ? undefined : { '--app-panel-width': `${panelWidth}px`, ...(sheetDragHeight === null ? {} : { '--app-sheet-drag-height': `${sheetDragHeight}px` }) }}>
        <a href="#main" className="sr-only">{t('Skip to content')}</a>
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
        <header className={`topbar${accountActionsInPanel ? ' topbar--account-actions' : ''}`}>
          <Link to="/home" className="brand">Ride<b>Buddy</b></Link>
          <AppTabBar links={links} />
          <div className="row" style={{ gap: 10, position: 'relative' }}>
            {(isTrip || accountActionsInPanel) && accountActions}
            {!isTrip && <button className="iconbtn app__minimize" type="button" aria-label={t('Minimize panel')} title={t('Minimize panel')} onClick={() => setMinimized(true)}><span aria-hidden="true">−</span></button>}
          </div>
        </header>
        <main id="main" className={isTrip ? undefined : 'app__content'}>
          {showPanelTransitions
            ? <AnimatePresence mode="wait" onExitComplete={() => setAllowPanelExit(false)}>
                {showPanelNavigation
                  ? <motion.div key={location.key} className="panel-navigation-view" initial={{ x: '100%' }} animate={{ x: 0 }} exit={{ x: '100%' }} transition={{ duration: reduceMotion ? 0 : .28, ease: 'easeOut' }}>
                      {!isChildDetail && <header className="panel-navigation-view__header"><button className="iconbtn" type="button" aria-label={t('Back')} title={t('Back')} onClick={handlePanelBack}><span aria-hidden="true">←</span></button></header>}
                      <div className="panel-navigation-view__content"><Outlet /></div>
                    </motion.div>
                  : <div key={location.key}><Outlet /></div>}
              </AnimatePresence>
            : <div key={location.key}><Outlet /></div>}
        </main>
      </div>
    </div>
  );
}
