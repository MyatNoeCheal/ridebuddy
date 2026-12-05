import { useParams } from 'react-router-dom';
import { useSharedTrip } from '../api/hooks';
import MapView from '../components/MapView';
import { GlassCard, LiveBadge, ProgressBar, Skeleton } from '../components/ui';
import { tripSummary } from './TripPage';
import { t } from '../i18n';
import LanguageSwitcher from '../components/LanguageSwitcher';

/** Public, read-only. No login, no contact details, no account info. */
export default function SharePage() {
  const { token } = useParams(); const { data: s, error } = useSharedTrip(token);
  if (error) return <><LanguageSwitcher className="language-switch--floating" /><div className="shell"><div className="card"><h1 style={{ fontSize: '1.8rem' }}>{t('This link is no longer active')}</h1><p className="mute">{t('It may have expired or been turned off by the person who shared it.')}</p></div></div></>;
  if (!s) return <><LanguageSwitcher className="language-switch--floating" /><div className="shell"><Skeleton h={80} /></div></>;
  return (<>
    <LanguageSwitcher className="language-switch--floating" />
    <MapView vehicle={s.position} live={s.live} school={s.school} summary={tripSummary(s)} />
    <div className="language-switcher-floating"><LanguageSwitcher /></div>
    <div className="mapfloat"><GlassCard>
      <div className="row row--between"><strong>{t('{n}’s ride to {s}', { n: s.children[0]?.name, s: s.school.name })}</strong>{s.status === 'live' && <LiveBadge stale={!s.live} />}</div>
      <p style={{ margin: '6px 0 10px' }} aria-live="polite">{tripSummary(s)}</p>
      <ProgressBar value={s.status === 'completed' ? 1 : s.progress} label={t('Journey progress')} />
      <p className="mute small" style={{ marginTop: 10 }}>{s.driver.name} · {s.driver.vehicle} · {s.driver.plate}. {t('Read-only link, expires automatically.')}</p>
    </GlassCard></div></>);
}
