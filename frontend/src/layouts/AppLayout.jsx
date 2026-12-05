import { Outlet, Link, useLocation, useNavigate } from 'react-router-dom';
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import { createPortal } from 'react-dom';
import { useAuth } from '../auth/AuthContext';
import MapView from '../components/MapView';
import NotificationBell from '../components/NotificationBell';
import AppTabBar from '../components/AppTabBar';
import LanguageSwitcher from '../components/LanguageSwitcher';
import { t, useLocale } from '../i18n';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import LanguageSwitcher from '../components/LanguageSwitcher';
import { t } from '../i18n';
import { useEffect, useRef, useState } from 'react';
import { api } from '../api/client';

function MobilePanelSheet({ locationKey, onClose, reduceMotion, nested, children }) {
  const transition = reduceMotion ? { duration: 0 } : { duration: .48, ease: [.8, 0, .2, 1] };
  return createPortal(<>
    <motion.div className="scrim" initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} transition={transition} onClick={onClose} />
    <motion.div className="panel-navigation-view panel-navigation-view--sheet" initial={{ y: '100%' }} animate={{ y: 0 }} exit={{ y: '100%' }} transition={transition}>
      <header className="panel-navigation-view__header"><button className="iconbtn" type="button" aria-label={t('Back')} title={t('Back')} onClick={onClose}><span aria-hidden="true">←</span></button></header>
      <div className="panel-navigation-view__content">
        <AnimatePresence mode="wait" initial={false}>
          <motion.div key={locationKey} className="panel-navigation-view__page" initial={nested ? { x: '100%' } : false} animate={{ x: 0 }} exit={{ x: '-12%', opacity: .8 }} transition={transition}>
            {children}
          </motion.div>
        </AnimatePresence>
      </div>
    </motion.div>
  </>, document.body);
}

export default function AppLayout() {
  const { user, signOut } = useAuth(); const nav = useNavigate(); const location = useLocation(); const { pathname } = location;
  const locale = useLocale();
  const isMainTabPath = ['/home', '/find', '/chat', '/group', '/children'].includes(pathname);
  const [menu, setMenu] = useState(false); const [panelWidth, setPanelWidth] = useState(() => pathname.startsWith('/children') ? 380 : 600); const [windowWidth, setWindowWidth] = useState(() => window.innerWidth); const [panelNavigation, setPanelNavigation] = useState(() => Boolean(location.state?.panelNavigation || pathname.startsWith('/children/') || (window.innerWidth <= 759 && !isMainTabPath && !pathname.startsWith('/trip/')))); const [allowPanelExit, setAllowPanelExit] = useState(false); const [minimized, setMinimized] = useState(false); const [sheetSnap, setSheetSnap] = useState('peek'); const [sheetDragHeight, setSheetDragHeight] = useState(null); const sheetDrag = useRef(null); const previousLocation = useRef(location.key); const previousMobileSheet = useRef(false);
  const reduceMotion = useReducedMotion();
  const isTrip = pathname.startsWith('/trip/');
  const isChildren = pathname.startsWith('/children');
  const isChildDetail = pathname.startsWith('/children/');
  const sheetSnapRef = useRef(sheetSnap);
  sheetSnapRef.current = sheetSnap;
  const nestedPanelNavigation = windowWidth <= 759 && location.key !== previousLocation.current && previousMobileSheet.current && !location.state?.mainTabBarNavigation;
  const mobileChildSheet = isChildDetail && windowWidth <= 759 && !nestedPanelNavigation;
  const showPanelNavigation = !mobileChildSheet && !location.state?.mainTabBarNavigation && (location.key !== previousLocation.current || panelNavigation);
  const showPanelTransitions = !location.state?.mainTabBarNavigation || location.state?.panelBackNavigation || allowPanelExit;
  const isParent = user?.account_type === 'adult';
  const accountActionsInPanel = !isTrip && !minimized && windowWidth > 759 && panelWidth + 148 > windowWidth;
  useLayoutEffect(() => {
    if (previousLocation.current !== location.key) {
      previousLocation.current = location.key;
      setPanelNavigation(!location.state?.mainTabBarNavigation);
    }
    previousMobileSheet.current = windowWidth <= 759 && !isTrip && !location.state?.mainTabBarNavigation && (showPanelNavigation || mobileChildSheet);
  }, [location.key, location.state, windowWidth, isTrip, showPanelNavigation, mobileChildSheet]);
  const resizePanel = (event) => setPanelWidth(Math.max(300, Math.min(window.innerWidth - 40, event.clientX - 20)));
  const handlePanelBack = () => { setAllowPanelExit(true); nav(-1); };
  const adjustPanelWidth = (event) => {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    event.preventDefault();
    setPanelWidth((width) => Math.max(300, Math.min(window.innerWidth - 40, width + (event.key === 'ArrowRight' ? 24 : -24))));
  };
  const startSheetDrag = (event) => {
    const panel = event.currentTarget.closest('.app__panel');
    const height = panel.getBoundingClientRect().height;
    sheetDrag.current = { y: event.clientY, height };
    panel.style.setProperty('--app-sheet-drag-height', `${height}px`);
    setSheetDragHeight(height);
    event.preventDefault();
    event.currentTarget.setPointerCapture(event.pointerId);
  };
  const moveSheetDrag = (event) => {
    if (sheetDrag.current === null) return;
    const height = Math.max(96, Math.min(window.innerHeight, sheetDrag.current.height - (event.clientY - sheetDrag.current.y)));
    event.currentTarget.closest('.app__panel').style.setProperty('--app-sheet-drag-height', `${height}px`);
  };
  const finishSheetDrag = (event) => {
    if (sheetDrag.current === null) return;
    const distance = event.clientY - sheetDrag.current.y;
    if (Math.abs(distance) <= 12) setSheetSnap((snap) => snap === 'peek' ? 'partial' : snap === 'full' ? 'peek' : 'full');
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
  useEffect(() => { if (isChildren && sheetSnapRef.current === 'peek') setSheetSnap('full'); }, [isChildren]);
  useEffect(() => { const updateWidth = () => setWindowWidth(window.innerWidth); window.addEventListener('resize', updateWidth); return () => window.removeEventListener('resize', updateWidth); }, []);
  useEffect(() => { if (!user?.is_adult) return; const h = () => api('/presence/heartbeat', { method: 'POST' }).catch(() => {}); h(); const i = setInterval(h, 60_000); return () => clearInterval(i); }, [user?.is_adult]);   // presence ~60 s (only sent if opted in)
  const links = useMemo(() => [['/home', t('Home')], ...(isParent ? [['/find', t('Find a Ride')]] : []), ...(user?.is_adult ? [['/chat', t('Chat')]] : []), ...(isParent ? [['/group', t('Group')], ['/children', t('My children')]] : [])], [isParent, user?.is_adult, locale]);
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
      <motion.button className="iconbtn" type="button" aria-label={t('Profile menu')} aria-expanded={menu} onClick={() => setMenu(!menu)}
        whileTap={reduceMotion ? undefined : { scale: .88 }} transition={reduceMotion ? { duration: 0 } : { type: 'spring', stiffness: 500, damping: 22 }}>
        <motion.span aria-hidden="true" animate={reduceMotion ? undefined : { rotate: menu ? 12 : 0, scale: menu ? 1.08 : 1 }} transition={{ type: 'spring', stiffness: 360, damping: 20 }}>👤</motion.span>
      </motion.button>
      <AnimatePresence initial={false}>
      {menu && <motion.div className="glass menu" role="menu" onClick={() => setMenu(false)}
        initial={reduceMotion ? { opacity: 0 } : { opacity: 0, y: -10 }}
        animate={{ opacity: 1, y: 0 }}
        exit={reduceMotion ? { opacity: 0 } : { opacity: 0, y: -8 }}
        transition={{ duration: reduceMotion ? 0 : .18, ease: 'easeOut' }}>
      <button className="iconbtn" aria-label={t('Profile menu')} aria-expanded={menu} onClick={() => setMenu(!menu)}><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4" /><path d="M4.5 21a7.5 7.5 0 0 1 15 0" /></svg></button>
      {menu && <div className="glass menu" role="menu" onClick={() => setMenu(false)}>
        <strong style={{ padding: 8, display: 'block' }}>{user?.full_name}</strong>
        <Link to="/profile" role="menuitem">{t('Profile & verification')}</Link>
        {isParent && <Link to="/children" role="menuitem">{t('My children')}</Link>}
        <Link to="/privacy" role="menuitem">{t('Privacy & data')}</Link>
        <LanguageSwitcher className="language-switch--menu" />
        <button className="item" role="menuitem" onClick={async () => { await signOut(); nav('/'); }}>{t('Log out')}</button>
      </motion.div>}
      </AnimatePresence>
    </div>
  </>;
  const pageOutlet = <Outlet context={{ nestedPanelNavigation }} />;
  return (
    <div className={`app${isTrip ? '' : ' app--map-shell'}`}>
      {!isTrip && <MapView className="app__map" />}
      {!isTrip && !accountActionsInPanel && <div className="app__account-actions">{accountActions}</div>}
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
        <header className={`topbar${accountActionsInPanel ? ' topbar--account-actions' : ''}`} onClick={() => { if (sheetSnap === 'peek') setSheetSnap('partial'); }}>
          <span className="brand">Ride<b>Buddy</b></span>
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
                  ? windowWidth <= 759
                    ? <MobilePanelSheet key="mobile-panel-sheet" locationKey={location.key} onClose={handlePanelBack} reduceMotion={reduceMotion} nested={nestedPanelNavigation}><Outlet context={{ nestedPanelNavigation }} /></MobilePanelSheet>
                    : <motion.div key={location.key} className="panel-navigation-view" initial={{ x: '100%' }} animate={{ x: 0 }} exit={{ x: '100%' }} transition={{ duration: reduceMotion ? 0 : .48, ease: [.8, 0, .2, 1] }}>
                        {!isChildDetail && <header className="panel-navigation-view__header"><button className="iconbtn" type="button" aria-label={t('Back')} title={t('Back')} onClick={handlePanelBack}><span aria-hidden="true">←</span></button></header>}
                        <div className="panel-navigation-view__content"><Outlet context={{ nestedPanelNavigation }} /></div>
                      </motion.div>
                  : <div key={location.key}>{pageOutlet}</div>}
              </AnimatePresence>
            : <div key={location.key}>{pageOutlet}</div>}
        </main>
      </div>
    </div>
  );
}
