import { useState, useEffect } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { useAuth } from '../auth/AuthContext';
import { useHome } from '../api/hooks';
import { api } from '../api/client';
import { Button, EmptyState, Skeleton, ErrorState, LiveBadge, GlassCard, BottomSheet, useToast, Badge } from '../components/ui';
import ReportSheet from '../components/ReportSheet';
import { ActionDock } from '../components/ui';
import { t } from '../i18n';

function Headline({ home }) {
  const name = home.child.name; const tr = home.trip; const kid = tr?.children?.[0];
  if (kid?.state === 'dropped_off' || (tr && tr.status === 'completed')) return <h1 className="headline">{t('{name} arrived at school', { name })} <span className="blue">✓</span></h1>;
  if (tr?.status === 'live') {
    if (tr.live && tr.eta_minutes) return <h1 className="headline">{t('{name} is', { name })} <span className="blue">{t('{n} min', { n: tr.eta_minutes })}</span> {t('from school')}</h1>;
    if (tr.stale) return <h1 className="headline">{t('We last saw the car', {})} <span className="coral">{Math.max(1, Math.round(tr.age_seconds / 60))} {t('min ago')}</span></h1>;
    return <h1 className="headline">{t('The ride has started.')} <span className="blue">{t('Waiting for a location…')}</span></h1>;
  }
  if (!home.group) return <h1 className="headline">{t('Find a ride for')} <span className="blue">{name}</span></h1>;
  if (home.next_run) return <h1 className="headline">{t('{name}’s next ride is', { name })} <span className="blue">{new Date(home.next_run + 'T00:00').toLocaleDateString(undefined, { weekday: 'long' })}</span></h1>;
  return <h1 className="headline">{t('No ride scheduled for {name}', { name })}</h1>;
}
function QuickActionIcon({ name }) {
  const common = { viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': true, focusable: false };
  if (name === 'pin') return <svg {...common}><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z" /><circle cx="12" cy="10" r="2.5" /></svg>;
  if (name === 'check') return <svg {...common}><path d="m5 12 4 4L19 6" /></svg>;
  if (name === 'flag') return <svg {...common}><path d="M5 21V4m0 1c5-4 9 4 14 0v11c-5 4-9-4-14 0" /></svg>;
  if (name === 'sos') return <svg {...common}><circle cx="12" cy="12" r="9" /><circle cx="12" cy="12" r="3" /><path d="m5.6 5.6 4.3 4.3m4.2 4.2 4.3 4.3m0-12.8-4.3 4.3m-4.2 4.2-4.3 4.3" /></svg>;
  return null;
}
const reassure = (home) => {
  const tr = home.trip; const s = tr?.children?.[0]?.state;
  if (s === 'dropped_off') return t('Dropped off safely with the correct code.');
  if (tr?.status === 'live' && s === 'boarded') return t('Picked up by {d}. Everything is on track.', { d: tr.driver.name });
  if (tr?.status === 'live') return t('The driver is on the way to the pickup point.');
  if (home.driver) return t('{d} is driving next in a {v}. Verified adult, approved vehicle.', { d: home.driver.name, v: home.driver.vehicle });
  return t('Join a group of verified parents near you.');
};

export default function HomePage() {
  const { user, kids, activeChildId } = useAuth(); const student = user.account_type === 'student';
  const home = useHome(activeChildId, student); const nav = useNavigate(); const toast = useToast(); const qc = useQueryClient();
  const [sheet, setSheet] = useState(null); const [code, setCode] = useState(null); const [link, setLink] = useState(null); const [busy, setBusy] = useState(false);
  const h = home.data; const tr = h?.trip; const live = tr?.status === 'live';
  const liveMapLabel = student ? t('Show on map') : t('Follow children');
  const reportCollapseStep = student && live ? 4 : live || (!student && h?.group) ? 2 : 1;
  useEffect(() => { if (!code) return; const i = setInterval(() => fetchCode(true), 240_000); return () => clearInterval(i); }, [code?.code, tr?.trip_id]);   // rotate before the 10-min expiry
  async function fetchCode(quiet) { try { setCode(await api(`/trips/${tr.trip_id}/dropoff-code?child_id=${activeChildId}`)); } catch (e) { if (!quiet) toast(e.message, 'error'); } }
  const followCar = () => nav(`/trip/${tr.trip_id}`, { state: { mainTabBarNavigation: true } });
  const act = async (fn, ok) => { setBusy(true); try { await fn(); if (ok) toast(ok); qc.invalidateQueries({ queryKey: ['home'] }); setSheet(null); } catch (e) { toast(e.message, 'error'); } finally { setBusy(false); } };

  if (!student && !kids.length) return <div className="shell"><EmptyState title={t('Add your first child')} action={<Link className="btn btn--primary" to="/children">{t('Add a child')}</Link>}>{t('Once your child is linked to their school, their journey appears here.')}</EmptyState></div>;
  return (
    <div className="shell">
      <div className="home-action-strip">
        {live && <Button className="home-action-strip__follow home-action-strip__step-1" aria-label={liveMapLabel} onClick={followCar}><QuickActionIcon name="pin" /><span className="home-action-strip__label home-action-strip__label--step-1">{liveMapLabel}</span></Button>}
        {!student && h?.group && !live && <Button className="home-action-strip__follow home-action-strip__step-1" aria-label={t('Check in')} onClick={() => setSheet('checkin')}><QuickActionIcon name="check" /><span className="home-action-strip__label home-action-strip__label--step-1">{t('Check in')}</span></Button>}
        {student && live && <Button variant="ghost" className="home-action-strip__step-2" aria-label={t('I’m on board')} onClick={() => act(() => api(`/trips/${tr.trip_id}/safety`, { method: 'POST', body: { action: 'self_on_board' } }), t('Your family has been told you are on board.'))}><JourneyIcon name="car" /><span className="home-action-strip__label home-action-strip__label--step-2">{t('I’m on board')}</span></Button>}
        {student && live && <Button variant="ghost" className="home-action-strip__step-3" aria-label={t('I arrived')} onClick={() => act(() => api(`/trips/${tr.trip_id}/safety`, { method: 'POST', body: { action: 'self_arrived' } }), t('Your family has been told you arrived.'))}><QuickActionIcon name="check" /><span className="home-action-strip__label home-action-strip__label--step-3">{t('I arrived')}</span></Button>}
        <ActionDock inline>
          <Button variant="danger" className={`home-action-strip__danger home-action-strip__step-${reportCollapseStep}`} onClick={() => setSheet('report')} aria-label={t('Report')}><QuickActionIcon name="flag" /><span className={`home-action-strip__label home-action-strip__label--step-${reportCollapseStep}`}>{t('Report')}</span></Button>
          <Button variant="danger" className="home-action-strip__danger-solid" onClick={() => setSheet('sos')} aria-label={t('SOS emergency')}><QuickActionIcon name="sos" /><span className="home-action-strip__label">SOS</span></Button>
        </ActionDock>
      </div>
      {home.isLoading && <><Skeleton h={48} /><div style={{ height: 12 }} /><Skeleton w="70%" /></>}
      {home.error && <ErrorState error={home.error} retry={home.refetch} />}
      {h && <>
        {live && <LiveBadge stale={tr.stale || !tr.live} />}
        <Headline home={h} />
        <p className="mute" style={{ fontSize: '1.1rem', maxWidth: '48ch' }}>{reassure(h)}</p>
        {!student && h.driver && <div className="row"><Button size="lg" onClick={() => nav(`/chat?to=${h.driver.id}`)}>{t('Message driver')}</Button>{live && <Button size="lg" variant="ghost" onClick={async () => { setSheet('share'); try { setLink(await api(`/trips/${tr.trip_id}/share`, { method: 'POST', body: { child_id: activeChildId, hours: 4 } })); } catch (e) { toast(e.message, 'error'); } }}>{t('Share trip')}</Button>}</div>}

        <Journey h={h} />
        <div className="grid2" style={{ marginTop: 14 }}>
          {h.driver ? <div className="card"><div className="row row--between"><h3>{t('Your driver')}</h3><Badge tone={h.driver.verified ? 'ok' : 'warn'}>{h.driver.verified ? t('Verified') : t('Checking')}</Badge></div>
            <strong>{h.driver.name}</strong><div className="mute small">{h.driver.vehicle} · {h.driver.plate}</div></div>
            : <div className="card"><h3>{t('No driver yet')}</h3><Link to="/find">{t('Find a ride')}</Link></div>}
          {!student && <div className="card"><h3>{t('Drop-off code')}</h3>
            {live ? (code ? <><div className="code" aria-label={code.code.split('').join(' ')}>{code.code}</div><div className="mute small">{t('Show this to the adult collecting {n}. It changes automatically.', { n: h.child.name })}</div></>
              : <><p className="mute small">{t('Needed to confirm the drop-off. Only you can see it.')}</p><Button variant="ghost" onClick={() => fetchCode()}>{t('Show code')}</Button></>)
              : <p className="mute small">{t('Available during a live trip.')}</p>}</div>}
        </div>
        {h.group && <p className="small"><Link to={`/group/${h.group.id}`}>{h.group.name}</Link> · {t('leaves at {t}', { t: h.group.departure_time })}</p>}
      </>}

      <BottomSheet open={sheet === 'checkin'} onClose={() => setSheet(null)} title={t('Today’s ride for {name}', { name: h?.child.name })}>
        <p className="mute">{t('Let the driver know before the cut-off.')}</p>
        <div className="stack">{[['confirmed', t('Yes, coming today')], ['late', t('Running late')], ['absent', t('Not coming today')]].map(([s, l]) =>
          <Button key={s} size="lg" variant={s === 'confirmed' ? 'primary' : 'ghost'} loading={busy} onClick={() => act(() => api(`/groups/${h.group.id}/daily`, { method: 'POST', body: { child_id: activeChildId, status: s } }), t('Thanks, the driver knows.'))}>{l}</Button>)}</div>
      </BottomSheet>
      <BottomSheet open={sheet === 'sos'} onClose={() => setSheet(null)} title={t('Send an SOS?')}>
        <p>{tr?.status === 'live' ? t('This alerts everyone in the group and our safety team right away.') : t('There is no live trip. For an emergency call 199. You can also report a concern.')}</p>
        {tr?.status === 'live' ? <Button size="lg" className="sos" loading={busy} style={{ width: '100%' }} onClick={() => act(() => api(`/trips/${tr.trip_id}/safety`, { method: 'POST', body: { action: 'sos' } }), t('SOS sent. Help is being alerted.'))}>{t('Yes, send SOS')}</Button> : <Button size="lg" onClick={() => setSheet('report')} style={{ width: '100%' }}>{t('Report a concern instead')}</Button>}
      </BottomSheet>
      <BottomSheet open={sheet === 'share'} onClose={() => setSheet(null)} title={t('Share this trip')}>
        <p className="mute">{t('Anyone with this link can follow this trip for 4 hours. They see the car and arrival time, nothing else.')}</p>
        {link ? <><input readOnly value={link.url} aria-label={t('Share link')} style={{ width: '100%', minHeight: 48, borderRadius: 14, border: '1.5px solid var(--line)', padding: '0 14px', font: 'inherit' }} onFocus={(e) => e.target.select()} />
          <div className="row" style={{ marginTop: 12 }}><Button onClick={() => { navigator.clipboard?.writeText(link.url); toast(t('Link copied')); }}>{t('Copy link')}</Button>
            <Button variant="danger" onClick={() => act(() => api(`/share-links/${link.id}`, { method: 'DELETE' }), t('Link turned off')).then(() => setLink(null))}>{t('Turn off link')}</Button></div></> : <Skeleton />}
      </BottomSheet>
      <ReportSheet open={sheet === 'report'} onClose={() => setSheet(null)} tripId={live ? tr.trip_id : undefined} subjectUserId={undefined} />
    </div>
  );
}

function Journey({ h }) {
  const tr = h.trip; const arrived = tr?.status === 'completed' || tr?.children?.[0]?.state === 'dropped_off'; const p = arrived ? 1 : (tr?.progress ?? 0);
  const label = arrived ? t('Arrived at school') : tr?.status === 'live' ? t('{n}% of the way to school', { n: Math.round(p * 100) }) : t('Not started');
  const status = arrived ? t('Arrived · 100% complete') : tr?.status === 'live' ? t('{n}% complete', { n: Math.round(p * 100) }) : t('Not started');
  return (
    <section className="journey" aria-label={t('Journey')}>
      <div className="journey-head"><strong>{h.school?.name ?? t('School')}</strong><span className={`journey-status ${arrived ? 'journey-status--arrived' : tr?.status === 'live' ? 'journey-status--live' : 'journey-status--idle'}`}>{status}</span></div>
      <div className="journey-track" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.round(p * 100)} aria-label={label}>
        <span className="journey-track__fill" style={{ width: `${p * 100}%` }} />
        {[0, 50, 100].map((point) => <span key={point} className={`journey-milestone${p * 100 >= point ? ' journey-milestone--reached' : ''}`} style={{ left: `${point}%` }} aria-hidden="true" />)}
        <span className="journey-car" style={{ left: `${p * 100}%` }} aria-hidden="true"><JourneyIcon name="car" /></span>
      </div>
      <div className="journey-stops"><span><JourneyIcon name="home" />{t('Home')}</span><span><JourneyIcon name="pickup" />{t('Pickup')}</span><span><JourneyIcon name="school" />{t('School')}</span></div>
    </section>
  );
}

function JourneyIcon({ name }) {
  const common = { viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': true, focusable: false };
  if (name === 'home') return <svg {...common}><path d="m3 10 9-7 9 7" /><path d="M5 9v11h14V9M9 20v-6h6v6" /></svg>;
  if (name === 'school') return <svg {...common}><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-5h6v5M8 9h1m6 0h1m-8 4h1m6 0h1" /></svg>;
  if (name === 'pickup') return <svg {...common}><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z" /><circle cx="12" cy="10" r="2.5" /></svg>;
  return <svg {...common}><path d="m5 11 1.7-5.1A2 2 0 0 1 8.6 4.5h6.8a2 2 0 0 1 1.9 1.4L19 11" /><path d="M3 11h18v7H3zM6 18v2m12-2v2M6 14h.01M18 14h.01" /><circle cx="7" cy="18" r="2" /><circle cx="17" cy="18" r="2" /></svg>;
}
