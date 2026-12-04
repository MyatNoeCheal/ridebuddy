import { useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { api } from '../api/client';
import RouteMap from '../components/RouteMap';
import { Badge, Button, Input, Select, Skeleton, ErrorState } from '../components/ui';
import { t } from '../i18n';

const mins = (m) => `${m} ${t('min')}`;

/** Two groups at the same school share ONE trip: best pickup order + a traffic-aware shortest route. */
function SharedTrip({ gid }) {
  const [info, setInfo] = useState(null); const [err, setErr] = useState(null); const [partner, setPartner] = useState(''); const [time, setTime] = useState('');
  const [plan, setPlan] = useState(null); const [busy, setBusy] = useState(false); const [showShortest, setShowShortest] = useState(true);
  useEffect(() => { if (!gid) return; api(`/routes/partners?group_id=${gid}`).then((d) => { setInfo(d); setTime(d.group.departure_time); if (d.partners[0]) setPartner(String(d.partners[0].id)); }).catch(setErr); }, [gid]);
  const run = async () => { setBusy(true); setErr(null); try { setPlan(await api('/routes/plan', { method: 'POST', body: { group_ids: [Number(gid), Number(partner)].filter(Boolean), departure_time: time } })); } catch (e) { setErr(e); } finally { setBusy(false); } };
  return (
    <div>
      <p className="lede">{t('Share one vehicle with another group going to the same school. We choose the pickup order and the fastest roads, avoiding traffic and closures.')}</p>
      {err && <div className="alert" role="alert">{err.message}</div>}
      {!info && !err && <Skeleton h={60} />}
      {info && <div className="card" style={{ marginBottom: 24 }}>
        <div className="row" style={{ alignItems: 'flex-end' }}>
          <div style={{ flex: '1 1 220px' }}><div className="eyebrow">{t('Your group')}</div><strong>{info.group.name}</strong></div>
          <div style={{ flex: '1 1 260px' }}>{info.partners.length ? <Select id="pg" label={t('Combine with')} value={partner} onChange={(e) => setPartner(e.target.value)} options={info.partners.map((p) => ({ value: p.id, label: `${p.name} · ${p.departure_time} · ${p.children} ${t('children')}` }))} /> : <p className="mute">{t('No other group at this school yet.')}</p>}</div>
          <div style={{ flex: '0 1 160px' }}><Input id="dt" type="time" label={t('Departure')} value={time} onChange={(e) => setTime(e.target.value)} /></div>
          <div style={{ marginBottom: 16 }}><Button size="lg" loading={busy} disabled={!partner} onClick={run}>{t('Plan route')}</Button></div></div></div>}

      {plan && <div className="cols" style={{ marginTop: 8 }}>
        <div>
          <RouteMap stops={plan.stops} network={plan.network} lines={[...(showShortest ? [{ path: plan.shortest_distance.path, color: '#475467', weight: 4, dash: '10 8' }] : []), { path: plan.recommended.path, color: '#2563eb', weight: 8 }]} />
          <div className="row small" style={{ marginTop: 10, gap: 18 }}>
            <span><b style={{ color: '#2563eb' }}>━━</b> {t('Recommended route')}</span>
            <label className="row" style={{ gap: 6 }}><input type="checkbox" checked={showShortest} onChange={(e) => setShowShortest(e.target.checked)} /><span><b style={{ color: '#475467' }}>╌╌</b> {t('Shortest by distance')}</span></label>
            <span><b style={{ color: '#12b76a' }}>━</b> {t('free')} <b style={{ color: '#f79009' }}>━</b> {t('slow')} <b style={{ color: '#d92d20' }}>━</b> {t('heavy')} <b style={{ color: '#111' }}>┅</b> {t('closed')}</span></div>
          <p className="mute small">{plan.disclaimer}</p>
        </div>
        <aside className="stack">
          <div className="card infocard" style={{ background: 'var(--ink)', color: '#fff', border: 0 }}>
            <div className="eyebrow" style={{ color: '#8fa0c4' }}>{plan.band_label} · {plan.departure_time}</div>
            <div className="headline" style={{ fontSize: '2.4rem', margin: 0 }}><span style={{ color: '#7fa6ff' }}>{mins(plan.recommended.minutes)}</span> <span style={{ fontSize: '1rem', color: '#b9c5de' }}>{plan.recommended.distance_km} km</span></div>
            {plan.saved_minutes > 0 ? <p style={{ margin: 0, color: '#d6e3ff' }}>{t('Saves {n} minutes compared with the shortest road distance.', { n: plan.saved_minutes })}</p> : <p style={{ margin: 0, color: '#d6e3ff' }}>{t('Traffic is light, so the shortest route is also the fastest.')}</p>}</div>
          <div className="card infocard"><div className="eyebrow">{t('Shortest by distance')}</div>
            <div className="kv"><span>{t('Distance')}</span><strong>{plan.shortest_distance.distance_km} km</strong></div>
            <div className="kv"><span>{t('Time in current traffic')}</span><strong>{mins(plan.shortest_distance.minutes)}</strong></div>
            {plan.shortest_distance.uses_closed_road && <div className="alert" style={{ margin: 0 }}>{t('This route uses a closed road (counted as a 30-minute detour).')}</div>}
            {plan.avoided.length > 0 && <><div className="eyebrow" style={{ marginTop: 6 }}>{t('Avoided by the recommended route')}</div>
              {plan.avoided.map((a) => <div key={a.id} className="row" style={{ gap: 8 }}><Badge tone="danger">{a.blocked ? t('Closed') : `${a.factor}× ${t('slower')}`}</Badge><span className="small">{a.name}{a.note ? ` · ${a.note}` : ''}</span></div>)}</>}</div>
          <div className="card infocard"><div className="eyebrow">{t('Pickup order')}</div>
            <ol className="steps" style={{ padding: 0, margin: 0 }}>{plan.stops.map((s) => <li key={s.seq}><strong>{s.kind === 'start' ? t('Start: ') : ''}{s.name}</strong><div className="mute small">{s.kind === 'school' ? t('Drop everyone at school') : s.label}{s.groups.length ? ` · ${s.groups.join(', ')}` : ''}</div></li>)}</ol>
            <p className="mute small" style={{ margin: 0 }}>{t('Other families appear only as the nearest road junction, never their home address.')}</p></div>
        </aside></div>}
    </div>
  );
}


/** Each group drives its OWN vehicle. The system plans all groups at the school together so they do not all take the same road. */
function SchoolTraffic({ gid }) {
  const [time, setTime] = useState(''); const [plan, setPlan] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false); const [view, setView] = useState('load_after');
  const load = async (tm) => { setBusy(true); setErr(null); try { setPlan(await api(`/routes/group?group_id=${gid}${tm ? `&departure_time=${tm}` : ''}`)); } catch (e) { setErr(e); } finally { setBusy(false); } };
  useEffect(() => { load(''); }, [gid]);
  useEffect(() => { if (plan && !time) setTime(plan.departure_time); }, [plan]);
  return (
    <div>
      <p className="lede">{t('Many groups go to the same school at the same time. If they all take the same “fastest” road it jams. We plan every group together and send each one along a less crowded road.')}</p>
      {err && <div className="alert" role="alert">{err.message}</div>}
      {!plan && !err && <Skeleton h={80} />}
      {plan && <>
        <div className="card" style={{ marginBottom: 24 }}><div className="row" style={{ alignItems: 'flex-end' }}>
          <div style={{ flex: '1 1 220px' }}><div className="eyebrow">{t('Your group')}</div><strong>{plan.group.name}</strong></div>
          <div style={{ flex: '0 1 160px' }}><Input id="st" type="time" label={t('Your departure')} value={time} onChange={(e) => setTime(e.target.value)} /></div>
          <div style={{ marginBottom: 16 }}><Button size="lg" loading={busy} onClick={() => load(time)}>{t('Update')}</Button></div></div></div>
        <div className="cols">
          <div>
            <div className="row" style={{ marginBottom: 10 }}>
              {[['load_before', t('If every group took its usual road')], ['load_after', t('With coordinated routes')], ['traffic', t('Road traffic only')]].map(([k, l]) => <button key={k} className="chip" aria-pressed={view === k} onClick={() => setView(k)}>{l}</button>)}</div>
            <RouteMap stops={plan.stops} network={plan.network} colorBy={view} lines={[...(view === 'load_before' ? [{ path: plan.usual.path, color: '#475467', weight: 4, dash: '10 8' }] : []), { path: plan.coordinated.path, color: '#2563eb', weight: 6 }]} />
            <div className="row small" style={{ marginTop: 10, gap: 18 }}><span><b style={{ color: '#2563eb' }}>━━</b> {t('Your route')}</span><span><b style={{ color: '#12b76a' }}>━</b> {t('quiet')} <b style={{ color: '#f79009' }}>━</b> {t('busy')} <b style={{ color: '#d92d20' }}>━</b> {t('full')} <b style={{ color: '#98a2b3' }}>━</b> {t('unused')} <b style={{ color: '#111' }}>┅</b> {t('closed')}</span></div>
            <p className="mute small">{t('Colours show how many groups’ vehicles use each road in your time window, compared with what it can hold. Hover a road for details.')} {plan.disclaimer}</p>
          </div>
          <aside className="stack">
            <div className="card infocard" style={{ background: 'var(--ink)', color: '#fff', border: 0 }}>
              <div className="eyebrow" style={{ color: '#8fa0c4' }}>{plan.band_label} · {plan.departure_time}</div>
              <div className="headline" style={{ fontSize: '2.4rem', margin: 0 }}><span style={{ color: '#7fa6ff' }}>{mins(plan.coordinated.minutes)}</span> <span style={{ fontSize: '1rem', color: '#b9c5de' }}>{plan.coordinated.distance_km} km</span></div>
              <p style={{ margin: 0, color: '#d6e3ff' }}>{plan.saved_minutes > 0 ? t('{n} min faster than if every group took its usual road ({u} min).', { n: plan.saved_minutes, u: plan.usual.minutes }) : t('Your usual road is fine: {u} min.', { u: plan.usual.minutes })}</p>
              <p style={{ margin: 0, color: '#9fb0d2' }} className="small">{t('{n} other groups leave within 15 minutes of you.', { n: plan.others_in_window })}</p></div>
            <div className="card infocard"><div className="eyebrow">{t('School-wide')}</div>
              <div className="kv"><span>{t('Groups at this school')}</span><strong>{plan.school.groups}</strong></div>
              <div className="kv"><span>{t('Average trip')}</span><strong>{plan.school.avg_usual_minutes} → {plan.school.avg_coordinated_minutes} {t('min')}</strong></div>
              <div className="kv"><span>{t('Fullest road')}</span><strong>{Math.round(plan.school.worst_road_fill_before * 100)}% → {Math.round(plan.school.worst_road_fill_after * 100)}%</strong></div></div>
            <div className="card infocard"><div className="eyebrow">{t('Busiest roads near you')}</div>
              {plan.busiest.map((r) => <div key={r.id}><div className="row row--between small"><span>{r.name}</span><strong>{r.groups_before} → {r.groups_after} / {r.capacity}</strong></div>
                <div style={{ height: 6, borderRadius: 3, background: 'var(--blue-soft)', overflow: 'hidden', marginTop: 4 }}><div style={{ height: '100%', width: `${Math.min(100, (r.groups_after / r.capacity) * 100)}%`, background: r.groups_after > r.capacity ? '#d92d20' : r.groups_after >= r.capacity * 0.67 ? '#f79009' : '#12b76a' }} /></div></div>)}
              <p className="mute small" style={{ margin: 0 }}>{t('Groups on the road before → after planning, out of what the road can hold. Other groups are only counted, never identified.')}</p></div>
            <div className="card infocard"><div className="eyebrow">{t('Your pickup order')}</div>
              <ol className="steps" style={{ padding: 0, margin: 0 }}>{plan.stops.map((s) => <li key={s.seq}><strong>{s.kind === 'start' ? t('Start: ') : ''}{s.name}</strong><div className="mute small">{s.kind === 'school' ? t('Drop everyone at school') : s.label}</div></li>)}</ol>
              <div className="mute small">{t('Roads: ')}{plan.coordinated.roads.join(' → ')}</div></div>
          </aside></div></>}
    </div>
  );
}

export default function RoutePage() {
  const [sp] = useSearchParams(); const gid = sp.get('group'); const [tab, setTab] = useState('school');
  if (!gid) return <div className="shell"><ErrorState error={{ message: t('Open this page from a group you drive for.') }} /></div>;
  return (
    <div className="shell shell--wide">
      <p><Link to={`/group/${gid}`}>← {t('Back to group')}</Link></p>
      <div className="eyebrow">{t('Routes')}</div>
      <h1 className="headline headline--page">{t('Avoid traffic to school')}</h1>
      <div className="row" style={{ marginBottom: 18 }} role="tablist">
        {[['school', t('My route (all groups at the school)')], ['shared', t('Share one vehicle with another group')]].map(([k, l]) => <button key={k} role="tab" className="chip" aria-selected={tab === k} aria-pressed={tab === k} onClick={() => setTab(k)}>{l}</button>)}</div>
      {tab === 'school' ? <SchoolTraffic gid={gid} /> : <SharedTrip gid={gid} />}
    </div>
  );
}