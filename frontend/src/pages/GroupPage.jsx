import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { useAuth } from '../auth/AuthContext';
import { useGroups, useGroup, useVehicles, useConfig } from '../api/hooks';
import { api } from '../api/client';
import SchoolSearch from '../components/SchoolSearch';
import { Badge, Button, EmptyState, Input, Select, Skeleton, ErrorState, useToast, ChildChip } from '../components/ui';
import { t } from '../i18n';

const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'];
const dayName = (d) => ({ mon: t('Mon'), tue: t('Tue'), wed: t('Wed'), thu: t('Thu'), fri: t('Fri'), sat: t('Sat') })[d];
const mmk = (n) => `${Number(n).toLocaleString()} MMK`;

function GroupTripAction({ primary = false, icon, title, description, onClick, to }) {
  const content = <>
    <span className="group-trip-action__icon" aria-hidden="true">{icon}</span>
    <span className="group-trip-action__copy"><strong>{title}</strong><small>{description}</small></span>
    <svg className="group-trip-action__arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-7 7 7-7 7" /></svg>
  </>;
  const className = `group-trip-action${primary ? ' group-trip-action--primary' : ''}`;
  return to ? <Link className={className} to={to}>{content}</Link> : <button type="button" className={className} onClick={onClick}>{content}</button>;
}

export function GroupList() {
  const { data, isLoading, error, refetch } = useGroups(); const { isDriver } = useAuth();
  return (
    <div className="shell shell--wide">
      <h1 className="headline headline--page">{t('Your groups')}</h1>
      {isLoading && <Skeleton h={80} />}{error && <ErrorState error={error} retry={refetch} />}
      {data?.groups.length === 0 && <EmptyState title={t('No group yet')} action={<Link className="btn btn--primary" to="/find">{t('Find a ride')}</Link>}>{t('Join a group of verified families or, if you can drive, start one.')}</EmptyState>}
      <div className="card list group-list">{data?.groups.map((g) => (
        <Link key={g.id} to={`/group/${g.id}`} className="li group-list__item">
          <div className="group-list__details">
            <strong>{g.name}</strong>
            <div className="mute small">{g.school} · {t('leaves {t}', { t: g.departure_time })} · {mmk(g.cost_per_child_mmk)} {t('per child')}</div>
          </div>
          <Badge tone={g.status === 'active' ? 'ok' : 'warn'}>{g.my_status === 'active' ? g.status : g.my_status}</Badge>
        </Link>))}</div>
      {isDriver && <p style={{ marginTop: 20 }}><Link className="btn btn--dark" to="/group/new">{t('Start a group')}</Link></p>}
    </div>
  );
}

export function GroupNew() {
  const { kids, activeChildId } = useAuth(); const veh = useVehicles(); const nav = useNavigate(); const qc = useQueryClient();
  const [f, setF] = useState({ name: '', school: null, vehicle_id: '', monthly_cost_mmk: 120000, departure_time: '07:15', school_days: ['mon', 'tue', 'wed', 'thu', 'fri'], min_commitment_months: 1, child_id: activeChildId });
  const [err, setErr] = useState(null); const [busy, setBusy] = useState(false); const approved = veh.data?.vehicles.filter((v) => v.status === 'approved') ?? [];
  const submit = async () => { setBusy(true); setErr(null); try { const r = await api('/groups', { method: 'POST', body: { ...f, school_id: f.school?.id, vehicle_id: Number(f.vehicle_id || approved[0]?.id), monthly_cost_mmk: Number(f.monthly_cost_mmk), child_id: Number(f.child_id) } }); qc.invalidateQueries({ queryKey: ['groups'] }); nav(`/group/${r.id}`); } catch (e) { setErr(e); } finally { setBusy(false); } };
  const fe = err?.fields ?? {};
  return (
    <div className="shell"><h1 className="headline headline--page">{t('Start a group')}</h1>
      {err && <div className="alert" role="alert">{err.message}{err.extra?.reasons && <ul>{err.extra.reasons.map((r) => <li key={r.code}>{r.message}</li>)}</ul>}</div>}
      <Input id="gn" label={t('Group name')} value={f.name} onChange={(e) => setF({ ...f, name: e.target.value })} error={fe.name} />
      <SchoolSearch value={f.school} onChange={(s) => setF({ ...f, school: s })} error={fe.school_id} />
      <Select id="gc" label={t('Which child rides with you?')} value={f.child_id ?? ''} onChange={(e) => setF({ ...f, child_id: e.target.value })} error={fe.child_id} options={kids.map((k) => ({ value: k.id, label: k.full_name }))} />
      <Select id="gv" label={t('Vehicle')} value={f.vehicle_id} onChange={(e) => setF({ ...f, vehicle_id: e.target.value })} error={fe.vehicle_id} options={approved.map((v) => ({ value: v.id, label: `${v.make} ${v.model} Ã‚· ${v.plate_display} (${v.capacity} seats)` }))} />
      <Input id="gm" type="number" label={t('Total monthly cost (MMK)')} hint={t('Split equally per child, not per family.')} value={f.monthly_cost_mmk} onChange={(e) => setF({ ...f, monthly_cost_mmk: e.target.value })} error={fe.monthly_cost_mmk} />
      <Input id="gt" type="time" label={t('Departure time')} value={f.departure_time} onChange={(e) => setF({ ...f, departure_time: e.target.value })} error={fe.departure_time} />
      <fieldset style={{ border: 0, padding: 0, margin: '0 0 16px' }}><legend style={{ fontWeight: 600, marginBottom: 6 }}>{t('School days')}</legend><div className="row">{DAYS.map((d) => <label key={d} className="chip" style={{ padding: '0 16px' }}><input type="checkbox" checked={f.school_days.includes(d)} onChange={(e) => setF({ ...f, school_days: e.target.checked ? [...f.school_days, d] : f.school_days.filter((x) => x !== d) })} /> {dayName(d)}</label>)}</div>{fe.school_days && <span className="err">{fe.school_days}</span>}</fieldset>
      <Input id="gmc" type="number" min="1" max="12" label={t('Minimum commitment (months)')} value={f.min_commitment_months} onChange={(e) => setF({ ...f, min_commitment_months: Number(e.target.value) })} error={fe.min_commitment_months} />
      <Button size="lg" loading={busy} onClick={submit} style={{ width: '100%' }}>{t('Create group')}</Button>
    </div>
  );
}

export function GroupDetail() {
  const { id } = useParams(); const { data, error, refetch } = useGroup(id); const { kids, user } = useAuth(); const cfg = useConfig(); const veh = useVehicles(); const nav = useNavigate(); const qc = useQueryClient(); const toast = useToast();
  const [agree, setAgree] = useState(false); const [child, setChild] = useState('');
  const reload = () => qc.invalidateQueries({ queryKey: ['group', id] });
  const go = async (fn, ok) => { try { const r = await fn(); if (ok) toast(ok); reload(); return r; } catch (e) { toast(e.message, 'error'); } };
  if (error) return <div className="shell"><ErrorState error={error} retry={refetch} /></div>; if (!data) return <div className="shell"><Skeleton h={100} /></div>;
  const g = data.group; const today = data.rota.find((r) => r.date === new Date().toISOString().slice(0, 10));
  return (
    <div className="shell shell--wide">
      <p><Link to="/group">Ã¢â€ Â {t('Groups')}</Link></p>
      <div className="row row--between"><h1 className="headline headline--page" style={{ margin: 0 }}>{g.name}</h1><Badge tone={g.status === 'active' ? 'ok' : 'warn'}>{g.status === 'forming' ? t('Forming') : g.status === 'active' ? t('Active') : t('Closed')}</Badge></div>
      <p className="mute">{g.school} Ã‚· {t('leaves {t}', { t: g.departure_time })} Ã‚· {g.school_days.map(dayName).join(', ')}</p>

      <div className="cols" style={{ marginTop: 18 }}><div>
      <div className="card"><h3>{t('Monthly cost')}</h3>
        <div className="headline" style={{ fontSize: '2rem', margin: 0 }}><span className="blue">{mmk(g.cost_per_child_mmk)}</span> <span className="mute" style={{ fontSize: '1rem' }}>{t('per child')}</span></div>
        <p className="mute small">{t('{total} in total, shared equally by {n} children. {s} seats left. Minimum {m} month(s).', { total: mmk(g.monthly_cost_mmk), n: g.children, s: g.seats_free, m: g.min_commitment_months })}</p></div>

      {data.my_status === 'invited' && <div className="card" style={{ marginTop: 14 }}><h3>{t('Group agreement')}</h3>
        <ul className="small"><li>{t('Costs are split equally per child at {c} per month.', { c: mmk(g.cost_per_child_mmk) })}</li><li>{t('Every driver is a verified adult with an approved vehicle.')}</li><li>{t('Drop-offs need a code from the collecting adult.')}</li><li>{t('Please confirm each day before the cut-off ({c}).', { c: data.cutoff_time })}</li></ul>
        <Select id="ac" label={t('Which child?')} value={child} onChange={(e) => setChild(e.target.value)} options={[{ value: '', label: t('ChooseÃ¢â‚¬Â¦') }, ...kids.map((k) => ({ value: k.id, label: k.full_name }))]} />
        <label className="row" style={{ marginBottom: 12 }}><input type="checkbox" checked={agree} onChange={(e) => setAgree(e.target.checked)} /> {t('I have read and accept the agreement')}</label>
        <Button size="lg" disabled={!agree || !child} onClick={() => go(() => api(`/groups/${id}/agreement`, { method: 'POST', body: { child_id: Number(child), agree: true } }), t('Welcome to the group!'))}>{t('Accept and join')}</Button></div>}
      {data.my_status === 'requested' && <div className="alert alert--info" style={{ marginTop: 14 }}>{t('Your request is waiting for the driver to approve it.')}</div>}

      {data.my_status === 'active' && <>
        <h2 style={{ fontSize: '1.3rem', marginTop: 26 }}>{t('Today')}</h2>
        <div className="card">{data.today.map((d) => <div className="row row--between" key={d.child_id}><span>{d.name}</span><Badge tone={d.status === 'confirmed' ? 'ok' : d.status === 'unanswered' ? 'warn' : ''}>{({ confirmed: t('Confirmed'), unanswered: t('Not answered'), late: t('Late'), absent: t('Absent') })[d.status]}</Badge></div>)}
          <p className="mute small" style={{ marginBottom: 0 }}>{t('Cut-off today: {c}. Use Check in on Home to answer.', { c: data.cutoff_time })}</p></div>
        <div className="group-trip-actions">
          {data.is_driver && today?.mine && <GroupTripAction primary title={t('Start today’s trip')} description={t('Begin today’s scheduled school run.')} icon={<svg viewBox="0 0 24 24"><path d="M8 5.5v13l11-6.5z" /></svg>} onClick={async () => { const r = await go(() => api(`/groups/${id}/trips/start`, { method: 'POST', body: {} })); if (r) nav(`/trip/${r.trip_id}`); }} />}
          {data.is_driver && cfg.data?.demo_gps && <GroupTripAction title={t('Start demo trip (simulated GPS)')} description={t('Test the trip flow with a sample route.')} icon={<svg viewBox="0 0 24 24"><path d="M12 21s7-6.1 7-12a7 7 0 1 0-14 0c0 5.9 7 12 7 12Z" /><circle cx="12" cy="9" r="2.3" /></svg>} onClick={async () => { const r = await go(() => api(`/groups/${id}/trips/start`, { method: 'POST', body: { demo: true } })); if (r) nav(`/trip/${r.trip_id}`); }} />}
          {data.is_driver && <GroupTripAction to={`/routes?group=${id}`} title={t('Plan combined route with another group')} description={t('Create a shared route to pick up multiple groups.')} icon={<svg viewBox="0 0 24 24"><path d="M7 18a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm10-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM9.5 13l5-3" /><path d="M6 9a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" /><path d="m8.5 7.5 2 1.2" /></svg>} />}
        </div>
      </>}

      <h2 style={{ fontSize: '1.3rem', marginTop: 26 }}>{t('Drivers')}</h2>
      <div className="card list">{data.drivers.map((d) => <div className="li" key={d.user_id}><span className="avatar">{d.name[0]}</span><div><strong>{d.name}</strong><div className="mute small">{d.vehicle} Ã‚· {d.plate}</div></div><Badge tone="ok">{t('Verified')}</Badge></div>)}</div>
      {data.my_status === 'active' && !data.is_driver && veh.data?.vehicles.some((v) => v.status === 'approved') && <p><Button variant="ghost" onClick={() => go(() => api(`/groups/${id}/drivers`, { method: 'POST', body: { vehicle_id: veh.data.vehicles.find((v) => v.status === 'approved').id } }), t('You are now a driver in this group.'))}>{t('I can drive too')}</Button></p>}

      </div><div>
      <div className="row row--between"><h2 style={{ fontSize: '1.3rem', margin: 0 }}>{t('Driver rota')}</h2>{data.is_driver && <Button size="sm" variant="ghost" onClick={() => go(() => api(`/groups/${id}/rota/generate`, { method: 'POST', body: { days: 14 } }), t('Rota updated'))}>{t('Plan next 2 weeks')}</Button>}</div>
      {data.rota.length === 0 && <p className="mute">{t('No runs planned yet.')}</p>}
      <div className="card list">{data.rota.map((r) => (
        <div className="li" key={r.id}><div style={{ flex: 1 }}><strong>{new Date(r.date + 'T00:00').toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' })}</strong> <span className="mute">{r.driver}</span> {r.status === 'swapped' && <Badge tone="warn">{t('Swapped')}</Badge>}{r.status === 'cancelled' && <Badge tone="danger">{t('No driver')}</Badge>}</div>
          {data.is_driver && !r.mine && r.status !== 'cancelled' && <Button size="sm" variant="ghost" onClick={() => go(() => api(`/groups/${id}/rota/${r.id}/volunteer`, { method: 'POST' }), t('You will drive.'))}>{t('IÃ¢â‚¬â„¢ll drive')}</Button>}
          {(r.mine || g.is_creator) && r.status !== 'cancelled' && r.status !== 'done' && <Button size="sm" variant="line" onClick={() => go(() => api(`/groups/${id}/rota/${r.id}/cannot-drive`, { method: 'POST' }), t('The next driver has been asked.'))}>{t('CanÃ¢â‚¬â„¢t drive')}</Button>}</div>))}</div>

      <h2 style={{ fontSize: '1.3rem', marginTop: 26 }}>{t('Families')}</h2>
      <div className="card list">{data.members.map((m, i) => <div className="li" key={i}><span className="avatar">{m.child[0]}</span><div style={{ flex: 1 }}><strong>{m.child}</strong><div className="mute small">{m.parent}{m.is_me ? ` (${t('you')})` : ''}</div></div>
        <Badge tone={m.status === 'active' ? 'ok' : 'warn'}>{({ active: t('Active'), invited: t('Invited'), requested: t('Requested') })[m.status]}</Badge>
        {m.status === 'requested' && data.is_driver && <Button size="sm" onClick={() => go(() => api(`/groups/${id}/members/${m.child_id}/approve`, { method: 'POST' }), t('Approved'))}>{t('Approve')}</Button>}</div>)}</div>
      </div></div>
      <div className="row" style={{ marginTop: 24 }}>
        {g.is_creator ? <Button variant="danger" onClick={() => confirm(t('Close this group for everyone?')) && go(() => api(`/groups/${id}/close`, { method: 'POST' })).then(() => nav('/group'))}>{t('Close group')}</Button>
          : data.my_status && <Button variant="line" onClick={() => confirm(t('Leave this group?')) && go(() => api(`/groups/${id}/leave`, { method: 'POST' })).then(() => nav('/group'))}>{t('Leave group')}</Button>}</div>
    </div>
  );
}
