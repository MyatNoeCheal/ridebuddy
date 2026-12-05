import { useState, useEffect } from 'react';
import { Navigate, NavLink, Route, Routes, useNavigate, useParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { api, apiBlob, adminTokenStore, setUnauthorizedHandler } from '../api/client';
import { useAdminOverview, useAdminQueue, useAdminCase } from '../api/hooks';
import LanguageSwitcher from '../components/LanguageSwitcher';
import { t } from '../i18n';
import LanguageSwitcher from '../components/LanguageSwitcher';

const S = (p) => ({ ...p, admin: true });
function Login({ onIn }) {
  const [f, setF] = useState({ email: '', password: '', totp: '' }); const [setup, setSetup] = useState(null); const [err, setErr] = useState(''); const [needTotp, setNeed] = useState(false);
  const go = async (e) => { e.preventDefault(); setErr(''); try { const r = await api('/admin/login', S({ method: 'POST', body: f })); if (r.totp_setup_required) { setSetup(r); setNeed(true); } else { adminTokenStore.set(r.token); onIn(r.staff); } } catch (x) { if (x.extra?.totp_required) setNeed(true); setErr(x.message); } };
  return (<div className="adm"><div className="adm__main" style={{ maxWidth: 420, paddingTop: 80 }}><form className="card" onSubmit={go}>
    <div className="language-switcher-row"><LanguageSwitcher /></div>
    <h1 style={{ fontSize: '1.5rem' }}>{t('RideBuddy staff')}</h1>{err && <div className="alert" role="alert">{err}</div>}
    <div className="field"><label htmlFor="e">{t('Email')}</label><input id="e" type="email" value={f.email} onChange={(e) => setF({ ...f, email: e.target.value })} autoComplete="username" /></div>
    <div className="field"><label htmlFor="p">{t('Password')}</label><input id="p" type="password" value={f.password} onChange={(e) => setF({ ...f, password: e.target.value })} autoComplete="current-password" /></div>
    {setup && <div className="alert alert--info"><p>{t('First sign-in: add this key to Google Authenticator or Authy, then enter the 6-digit code.')}</p><code style={{ wordBreak: 'break-all' }}>{setup.secret}</code></div>}
    {needTotp && <div className="field"><label htmlFor="t">{t('Authenticator code')}</label><input id="t" inputMode="numeric" maxLength={6} value={f.totp} onChange={(e) => setF({ ...f, totp: e.target.value })} autoComplete="one-time-code" /></div>}
    <button className="btn btn--primary" style={{ width: '100%' }}>{needTotp ? t('Sign in') : t('Continue')}</button></form></div></div>);
}

const QUEUES = () => [['identity', t('Identity')], ['driver_docs', t('Driver documents')], ['student', t('Students')], ['guardian', t('Guardian links')], ['reports', t('Reports')], ['suspensions', t('Suspensions')]];

function Overview() {
  const { data } = useAdminOverview(); const nav = useNavigate(); if (!data) return <p>…</p>;
  return (<><h1>{t('Overview')}</h1>
    <div className="kpis">{QUEUES().map(([k, l]) => <div className="card stat" key={k} role="button" tabIndex={0} onClick={() => nav(`/admin/queue/${k}`)} onKeyDown={(e) => e.key === 'Enter' && nav(`/admin/queue/${k}`)} style={{ cursor: 'pointer' }}><span className="mute">{l}</span><b>{data.counts[k]}</b></div>)}</div>
    <h2 style={{ marginTop: 24 }}>{t('Oldest open cases')}</h2>
    <table><thead><tr><th>{t('Case')}</th><th>{t('Waiting')}</th></tr></thead><tbody>{data.oldest.map((o) => <tr className="click" key={o.id} onClick={() => nav(`/admin/case/verification/${o.id}`)}><td>{o.title}</td><td>{o.age_days} {t('days')}</td></tr>)}{!data.oldest.length && <tr><td colSpan="2">{t('Nothing waiting.')}</td></tr>}</tbody></table>
    <h2 style={{ marginTop: 24 }}>{t('Documents expiring within 30 days')}</h2>
    <table><thead><tr><th>{t('Person')}</th><th>{t('Document')}</th><th>{t('Expires')}</th></tr></thead><tbody>{data.expiring.map((e, i) => <tr key={i}><td>{e.full_name}</td><td>{e.layer.replace('_', ' ')}</td><td>{e.expires_at}</td></tr>)}{!data.expiring.length && <tr><td colSpan="3">{t('None.')}</td></tr>}</tbody></table>
    <h2 style={{ marginTop: 24 }}>{t('Last 7 days')}</h2>
    <table><thead><tr><th>{t('Date')}</th><th>{t('Submissions')}</th><th>{t('Reports')}</th></tr></thead><tbody>{data.trend.map((d) => <tr key={d.d}><td>{d.d}</td><td>{d.submissions}</td><td>{d.reports}</td></tr>)}</tbody></table></>);
}

function Queue() {
  const { type } = useParams(); const { data, error } = useAdminQueue(type); const nav = useNavigate();
  return (<><h1>{QUEUES().find(([k]) => k === type)?.[1]}</h1>{error && <div className="alert">{error.message}</div>}
    <table><thead><tr><th>{t('Case')}</th><th>{t('Status')}</th><th>{t('Waiting')}</th><th>{t('Assigned')}</th></tr></thead><tbody>
      {data?.items.map((i) => <tr className="click" key={`${i.kind}${i.id}`} onClick={() => nav(`/admin/case/${i.kind}/${i.id}`)}><td>{i.title}</td><td>{i.status}</td><td>{i.age_days} {t('days')}</td><td>{i.assigned_staff_id ?? '—'}</td></tr>)}
      {data && !data.items.length && <tr><td colSpan="4">{t('Queue is empty.')}</td></tr>}</tbody></table></>);
}

function DocViewer({ doc }) {
  const [url, setUrl] = useState(null); const [mime] = useState(doc.mime);
  const load = async () => setUrl(await apiBlob(`/admin/documents/${doc.id}`, true));   // authenticated fetch; every view is logged server-side
  return url ? (mime === 'application/pdf' ? <embed src={url} className="docview" style={{ width: '100%', height: 420 }} type="application/pdf" /> : <img className="docview" src={url} alt={t('Submitted document')} />) : <button className="btn btn--primary" onClick={load}>{t('View document (logged)')}</button>;
}

function Case() {
  const { kind, id } = useParams(); const { data, error } = useAdminCase(kind, id); const qc = useQueryClient(); const nav = useNavigate();
  const [note, setNote] = useState(''); const [reason, setReason] = useState(''); const [dob, setDob] = useState(''); const [msg, setMsg] = useState(''); const [msgs, setMsgs] = useState(null);
  if (error) return <div className="alert">{error.message}</div>; if (!data) return <p>…</p>;
  const c = data.case; const decide = async (decision) => { setMsg(''); try { await api(`/admin/cases/${kind}/${id}/decision`, S({ method: 'POST', body: { decision, note, reason_id: reason ? Number(reason) : undefined, confirmed_birth_date: dob || undefined } })); qc.invalidateQueries(); nav(-1); } catch (e) { setMsg(e.message); } };
  const rep = async (status) => { setMsg(''); try { await api(`/admin/reports/${id}/update`, S({ method: 'POST', body: { status, note } })); qc.invalidateQueries(); nav(-1); } catch (e) { setMsg(e.message); } };
  return (<><p><a href="#" onClick={(e) => { e.preventDefault(); nav(-1); }}>← {t('Back')}</a></p>
    <h1>{kind} #{id}</h1>
    <div className="row" style={{ alignItems: 'flex-start' }}>
      <div className="card" style={{ flex: '1 1 320px' }}><h3>{t('Details')}</h3>
        {data.user && <p><strong>{data.user.full_name}</strong> · {data.user.phone} {data.user.phone_verified ? '✓' : t('(phone not verified)')}</p>}
        <pre style={{ whiteSpace: 'pre-wrap', fontSize: '.85rem' }}>{JSON.stringify(Object.fromEntries(Object.entries(c).filter(([k]) => !k.endsWith('_id') || k === 'subject_user_id')), null, 1)}</pre></div>
      <div className="card" style={{ flex: '1 1 320px' }}><h3>{t('Automated flags')}</h3>{data.flags.length ? data.flags.map((f) => <div className="flag" key={f.code}>⚠ {f.text}</div>) : <p className="mute">{t('No warnings.')}</p>}
        <h3>{t('Documents')}</h3>{data.documents.map((d) => <DocViewer key={d.id} doc={d} />)}{!data.documents.length && <p className="mute">{t('None on file.')}</p>}</div></div>

    {kind === 'report' ? <div className="card" style={{ marginTop: 14 }}><h3>{t('Safety actions')}</h3>{msg && <div className="alert">{msg}</div>}
      <div className="field"><label htmlFor="n">{t('Note')}</label><textarea id="n" value={note} onChange={(e) => setNote(e.target.value)} /></div>
      <div className="row"><button className="btn btn--ghost" onClick={() => rep('in_review')}>{t('Mark in review')}</button><button className="btn btn--primary" onClick={() => rep('resolved')}>{t('Resolve')}</button><button className="btn btn--line" onClick={() => rep('dismissed')}>{t('Dismiss')}</button>
        {c.conversation_id && <button className="btn btn--line" onClick={async () => { try { setMsgs((await api(`/admin/reports/${id}/messages`, S({}))).messages); } catch (e) { setMsg(e.message); } }}>{t('Read reported conversation (logged)')}</button>}
        {c.subject_user_id && <button className="btn btn--danger" onClick={async () => { if (!note) return setMsg(t('Add a reason in Note first.')); try { await api('/admin/suspensions', S({ method: 'POST', body: { user_id: c.subject_user_id, reason: note } })); setMsg(t('Suspended.')); } catch (e) { setMsg(e.message); } }}>{t('Suspend subject')}</button>}</div>
      {msgs && <ul>{msgs.map((m) => <li key={m.id}><strong>{m.sender}</strong>: {m.body}</li>)}</ul>}</div>
      : <div className="card" style={{ marginTop: 14 }}><h3>{t('Decision')}</h3>{msg && <div className="alert">{msg}</div>}
        {c.layer === 'identity' && <div className="field"><label htmlFor="dob">{t('Birthdate shown on the ID (to confirm)')}</label><input id="dob" type="date" value={dob} onChange={(e) => setDob(e.target.value)} placeholder={c.typed_birth_date} /><span className="mute small">{t('Typed by applicant: {d}', { d: c.typed_birth_date ?? '—' })}</span></div>}
        <div className="field"><label htmlFor="r">{t('Rejection reason')}</label><select id="r" value={reason} onChange={(e) => setReason(e.target.value)}><option value="">{t('— choose —')}</option>{data.reasons.map((r) => <option key={r.id} value={r.id}>{r.layer}: {r.message_en}</option>)}</select></div>
        <div className="field"><label htmlFor="n2">{t('Note to applicant')}</label><textarea id="n2" value={note} onChange={(e) => setNote(e.target.value)} /></div>
        <div className="row"><button className="btn btn--primary" onClick={() => decide('approve')}>{t('Approve')}</button><button className="btn btn--danger" onClick={() => decide('reject')}>{t('Reject (reason required)')}</button><button className="btn btn--ghost" onClick={() => decide('needs_info')}>{t('Request more info')}</button>
          <button className="btn btn--line" onClick={async () => { await api(`/admin/cases/${kind}/${id}/assign`, S({ method: 'POST', body: {} })); qc.invalidateQueries(); }}>{t('Assign to me')}</button></div></div>}
    <h3 style={{ marginTop: 20 }}>{t('History')}</h3><ul>{data.history.map((h, i) => <li key={i}>{h.created_at} · {h.staff} · {h.action}</li>)}{!data.history.length && <li className="mute">{t('No actions yet.')}</li>}</ul></>);
}

function Audit() {
  const [rows, setRows] = useState([]); useEffect(() => { api('/admin/audit', S({})).then((d) => setRows(d.entries)).catch(() => {}); }, []);
  return (<><h1>{t('Audit log')}</h1><table><thead><tr><th>#</th><th>{t('Staff')}</th><th>{t('Action')}</th><th>{t('Target')}</th><th>{t('When')}</th></tr></thead><tbody>{rows.map((r) => <tr key={r.id}><td>{r.id}</td><td>{r.staff}</td><td>{r.action}</td><td>{r.target_type} #{r.target_id}</td><td>{r.created_at}</td></tr>)}</tbody></table></>);
}

export default function AdminApp() {
  const [staff, setStaff] = useState(null); const [ready, setReady] = useState(false);
  useEffect(() => { setUnauthorizedHandler(() => setStaff(null), 'admin'); if (!adminTokenStore.get()) return setReady(true); api('/admin/me', S({})).then((d) => setStaff(d.staff)).catch(() => {}).finally(() => setReady(true)); }, []);
  if (!ready) return null; if (!staff) return <Login onIn={setStaff} />;
  return (<div className="adm"><nav className="adm__bar" aria-label={t('Admin')}><strong style={{ marginRight: 12 }}>{t('RideBuddy Admin')}</strong>
    <NavLink to="/admin" end>{t('Overview')}</NavLink>{QUEUES().map(([k, l]) => <NavLink key={k} to={`/admin/queue/${k}`}>{l}</NavLink>)}<NavLink to="/admin/audit">{t('Audit')}</NavLink><span className="sp" />
    <LanguageSwitcher /><span>{staff.name} · {staff.role}</span><a href="#" onClick={async (e) => { e.preventDefault(); await api('/admin/logout', S({ method: 'POST' })).catch(() => {}); adminTokenStore.clear(); setStaff(null); }}>{t('Sign out')}</a></nav>
    <main className="adm__main"><Routes><Route index element={<Overview />} /><Route path="queue/:type" element={<Queue />} /><Route path="case/:kind/:id" element={<Case />} /><Route path="audit" element={<Audit />} /><Route path="*" element={<Navigate to="/admin" />} /></Routes></main></div>);
}
