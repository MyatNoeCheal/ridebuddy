import { memo } from 'react';
import { NavLink } from 'react-router-dom';
import { motion, useReducedMotion } from 'framer-motion';
import { t } from '../i18n';

function TabIcon({ to }) {
  const common = { viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': true, focusable: false };
  if (to === '/home') return <svg {...common}><path d="m3 10 9-7 9 7" /><path d="M5 9v11h14V9M9 20v-6h6v6" /></svg>;
  if (to === '/find') return <svg {...common}><circle cx="10.5" cy="10.5" r="6.5" /><path d="m16 16 5 5M8 10h5m-2.5-2.5v5" /></svg>;
  if (to === '/chat') return <svg {...common}><path d="M20 11.5a7.5 7.5 0 0 1-7.5 7.5H6l-3 2v-6.5A7.5 7.5 0 1 1 20 11.5Z" /><path d="M8 11h.01M12 11h.01M16 11h.01" /></svg>;
  if (to === '/group') return <svg {...common}><circle cx="9" cy="8" r="3" /><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 5.5a3 3 0 0 1 0 5.8M18 14a5 5 0 0 1 3 4.5V20" /></svg>;
  return <svg {...common}><circle cx="9" cy="7" r="3" /><path d="M3 20v-1a6 6 0 0 1 12 0v1M16 11a3 3 0 1 0 0-6M18 14a5 5 0 0 1 3 4.5V20" /></svg>;
}

function AppTabBar({ links }) {
  const reduceMotion = useReducedMotion();

  return (
    <nav className="app-tabs" aria-label={t('Main')}>
      {links.map(([to, label]) => <NavLink key={to} to={to} end={to === '/home'} state={{ mainTabBarNavigation: true }} aria-label={label} title={label}>
        {({ isActive }) => <>
          <span className={`app-tabs__icon${isActive ? ' app-tabs__icon--active' : ''}`}>
            {isActive && <motion.span layoutId="app-tabs-active-indicator" className="app-tabs__indicator" aria-hidden="true" transition={reduceMotion ? { duration: 0 } : { type: 'spring', stiffness: 500, damping: 40 }} />}
            <TabIcon to={to} />
          </span><span className="app-tabs__label">{label}</span>
        </>}
      </NavLink>)}
    </nav>
  );
}

export default memo(AppTabBar);
