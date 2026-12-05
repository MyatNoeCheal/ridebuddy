import { useEffect, useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { useTripState, useConfig } from '../api/hooks';
import { api } from '../api/client';
import MapView from '../components/MapView';
import ReportSheet from '../components/ReportSheet';
import { Button, GlassCard, LiveBadge, ProgressBar, BottomSheet, Input, useToast, Skeleton, ErrorState } from '../components/ui';
import { t } from '../i18n';

export function tripSummary(s) {
  if (!s) return '';
  if (s.status === 'completed') return t('Trip completed.');
  if (s.live) return t('Live location. About {n} minutes to school.', { n: s.eta_minutes ?? '?' });
  if (s.stale) return t('Location may be outdated. Last reliable position {n} minutes ago.', { n: Math.max(1, Math.round(s.age_seconds / 60)) });
  return t('Waiting for the first location.');
}

export default function TripPage() {
  const { id } = useParams(); const { data: s, error, refetch } = useTripState(id); const cfg = useConfig(); const qc = useQueryClient(); const toast = useToast();
  const [sheet, setSheet] = useState(null); const [drop, setDrop] = useState({ child: null, code: '' }); const [err, setErr] = useState('');
  const gps = useRef(0);
  // Driver device: demo simulator (if enabled) or real GPS, roughly every 5 seconds.
  useEffect(() => {
    if (!s || s.status !== 'live') return;
    let stop = false, watch;
    if (s.is_demo && cfg.data?.demo_gps) {
      let timer, errorShown = false;
      const tick = async () => {
        try {
          const result = await api(`/demo/trips/${id}/tick`, { method: 'POST' });
          if (stop) return;
          qc.invalidateQueries({ queryKey: ['trip', id] });
          if (result.step >= result.of) clearInterval(timer);
        } catch (e) {
          if (!stop && !errorShown) { errorShown = true; toast(e.message, 'error'); }
        }
      };
      tick();
      timer = setInterval(tick, 4000);
      return () => { stop = true; clearInterval(timer); };
    }
    if (!s.is_driver) return;
    if (navigator.geolocation) watch = navigator.geolocation.watchPosition((p) => { const now = Date.now(); if (now - gps.current < 5000 || stop) return; gps.current = now; api(`/trips/${id}/location`, { method: 'POST', body: { lat: p.coords.latitude, lng: p.coords.longitude, accuracy_m: Math.round(p.coords.accuracy) } }).catch(() => {}); }, () => toast(t('Turn on location so parents can follow the ride.'), 'error'), { enableHighAccuracy: true });
    return () => { stop = true; if (watch != null) navigator.geolocation.clearWatch(watch); };
  }, [s?.is_driver, s?.status, s?.is_demo, cfg.data?.demo_gps, id, qc, toast]);

  const checkin = async (child_id, event, code) => {
    setErr('');
    try { await api(`/trips/${id}/checkin`, { method: 'POST', body: { child_id, event, code } }); setSheet(null); setDrop({ child: null, code: '' }); qc.invalidateQueries({ queryKey: ['trip', id] }); }
    catch (e) { setErr(e.message); toast(e.message, 'error'); }
  };
  if (error) return <div className="shell"><ErrorState error={error} retry={refetch} /></div>;
  if (!s) return <div className="shell"><Skeleton h={80} /></div>;
  return (
    <>
      <MapView vehicle={s.position} live={s.live} school={s.school} route={s.route} demoRoute={s.demo_route} demoHouses={s.demo_houses} summary={tripSummary(s)} />
      <div className="maptop"><Link className="btn btn--sm" style={{ background: '#fff' }} to="/home">← {t('Back')}</Link>{s.status === 'live' && <GlassCard style={{ padding: '8px 14px' }}><LiveBadge stale={!s.live} /></GlassCard>}</div>
      <div className="mapfloat">
        <GlassCard>
          <div className="row row--between"><strong>{s.school.name}</strong><span className="small mute">{s.driver.name} · {s.driver.plate}</span></div>
          <p style={{ margin: '6px 0 10px' }} aria-live="polite">{tripSummary(s)}</p>
          {s.stale && <div className="alert" style={{ margin: '0 0 10px' }}>{t('We have not had a reliable GPS signal for a while. The grey car shows where it was last seen, not where it is now.')}</div>}
          <ProgressBar value={s.status === 'completed' ? 1 : s.progress} label={t('Journey progress')} />
          <div className="kids" style={{ marginTop: 10 }}>{s.children.map((c) => <span key={c.id} className={`badge ${c.state === 'dropped_off' ? 'badge--ok' : ''}`}>{c.name}: {({ waiting: t('waiting'), boarded: t('on board'), checkpoint: t('on the way'), dropped_off: t('dropped off'), absent: t('absent') })[c.state]}</span>)}</div>
        </GlassCard>
        {s.is_driver && s.status === 'live' && <GlassCard><strong>{t('Children')}</strong>
          <div className="stack" style={{ marginTop: 8 }}>{s.children.filter((c) => c.state !== 'absent' && c.state !== 'dropped_off').map((c) => (
            <div className="row row--between" key={c.id}><span>{c.name}</span>
              {c.state === 'waiting' ? <Button size="sm" onClick={() => checkin(c.id, 'boarded')}>{t('Picked up')}</Button> : <span className="row"><Button size="sm" variant="ghost" onClick={() => checkin(c.id, 'checkpoint')}>{t('Checkpoint')}</Button><Button size="sm" onClick={() => setDrop({ child: c, code: '' }) || setSheet('drop')}>{t('Drop off')}</Button></span>}</div>))}</div></GlassCard>}
        {!s.is_driver && s.status === 'live' && <div className="row" style={{ justifyContent: 'flex-end' }}><Button variant="line" style={{ background: '#fff' }} onClick={() => setSheet('report')}>{t('Report concern')}</Button></div>}
      </div>
      <BottomSheet open={sheet === 'drop'} onClose={() => setSheet(null)} title={t('Drop off {name}', { name: drop.child?.name })}>
        <p className="mute">{t('Ask the collecting adult to show the 6-digit code from their RideBuddy app.')}</p>
        {err && <div className="alert" role="alert">{err}</div>}
        <Input id="dc" label={t('Drop-off code')} inputMode="numeric" maxLength={6} value={drop.code} onChange={(e) => setDrop({ ...drop, code: e.target.value.replace(/\D/g, '') })} />
        <Button size="lg" style={{ width: '100%' }} disabled={drop.code.length !== 6} onClick={() => checkin(drop.child.id, 'dropped_off', drop.code)}>{t('Confirm drop-off')}</Button>
      </BottomSheet>
      <ReportSheet open={sheet === 'report'} onClose={() => setSheet(null)} tripId={Number(id)} defaultCategory="trip_problem" />
    </>
  );
}
