import { Navigate, Route, Routes } from 'react-router-dom';
import { lazy, Suspense, useEffect, useState } from 'react';
import { useAuth } from './auth/AuthContext';
import AppLayout from './layouts/AppLayout';
import AuthPage from './pages/AuthPage';
import HomePage from './pages/HomePage';
import FindRidePage from './pages/FindRidePage';
import ChatPage from './pages/ChatPage';
import { GroupList, GroupNew, GroupDetail } from './pages/GroupPage';
import ProfilePage from './pages/ProfilePage';
import ChildrenPage, { ChildDetailsPage } from './pages/ChildrenPage';
import PrivacyPage from './pages/PrivacyPage';
import { t, useLocale } from './i18n';
import RoutePage from './pages/RoutePage';
const LandingPage = lazy(() => import('./pages/LandingPage'));
const TripPage = lazy(() => import('./pages/TripPage'));
const SharePage = lazy(() => import('./pages/SharePage'));
const AdminApp = lazy(() => import('./admin/AdminApp'));

// Route guards are UX only – the backend authorizes every request independently.
function Private({ children, parentOnly }) {
  const { user, loading } = useAuth();
  if (loading) return null;
  if (!user) return <Navigate to="/login" replace />;
  if (parentOnly && user.account_type !== 'adult') return <Navigate to="/home" replace />;
  return children;
}
export default function App() {
  const locale = useLocale();
  useEffect(() => { document.title = t('RideBuddy – school runs your family can relax about'); }, [locale]);
  const [, setLocaleRevision] = useState(0);
  useEffect(() => {
    const updateLocale = () => setLocaleRevision((revision) => revision + 1);
    window.addEventListener('ridebuddy:locale-change', updateLocale);
    return () => window.removeEventListener('ridebuddy:locale-change', updateLocale);
  }, []);
  return (
    <Suspense fallback={null}><Routes>
      <Route path="/" element={<LandingPage />} />
      <Route path="/login" element={<AuthPage />} />
      <Route path="/s/:token" element={<SharePage />} />
      <Route path="/admin/*" element={<AdminApp />} />
      <Route element={<Private><AppLayout /></Private>}>
        <Route path="/home" element={<HomePage />} />
        <Route path="/find" element={<Private parentOnly><FindRidePage /></Private>} />
        <Route path="/chat" element={<ChatPage />} /><Route path="/chat/:id" element={<ChatPage />} />
        <Route path="/group" element={<Private parentOnly><GroupList /></Private>} />
        <Route path="/group/new" element={<Private parentOnly><GroupNew /></Private>} />
        <Route path="/group/:id" element={<Private parentOnly><GroupDetail /></Private>} />
        <Route path="/profile" element={<ProfilePage />} />
        <Route path="/children" element={<Private parentOnly><ChildrenPage /></Private>} />
        <Route path="/children/:id" element={<Private parentOnly><ChildDetailsPage /></Private>} />
        <Route path="/routes" element={<Private parentOnly><RoutePage /></Private>} />
        <Route path="/privacy" element={<PrivacyPage />} />
        <Route path="/trip/:id" element={<TripPage />} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes></Suspense>
  );
}