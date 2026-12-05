import { useEffect, useState } from 'react';
import { Link, useNavigate, useOutletContext, useParams, useSearchParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import { useAuth } from '../auth/AuthContext';
import { useChildren } from '../api/hooks';
import { api } from '../api/client';
import SchoolSearch from '../components/SchoolSearch';
import { Badge, BottomSheet, Button, EmptyState, Input, OTPInput, Skeleton, ErrorState, useToast } from '../components/ui';
import { t } from '../i18n';

function AddChild({ open, onClose }) {
  const qc = useQueryClient(); const [f, setF] = useState({ full_name: '', birth_date: '', grade: '', phone: '', school: null }); const [err, setErr] = useState(null); const [loginCode, setLoginCode] = useState(null); const [busy, setBusy] = useState(false); const { refresh } = useAuth();
  const reduceMotion = useReducedMotion();
  const [wide, setWide] = useState(() => window.innerWidth >= 760);
  const fe = err?.fields ?? {};
  useEffect(() => {
    const update = () => setWide(window.innerWidth >= 760);
    window.addEventListener('resize', update);
    return () => window.removeEventListener('resize', update);
  }, []);
  useEffect(() => { if (!open) setLoginCode(null); }, [open]);
  useEffect(() => {
    if (!open || !wide) return;
    const closeOnEscape = (event) => { if (event.key === 'Escape') onClose(); };
    document.addEventListener('keydown', closeOnEscape);
    return () => document.removeEventListener('keydown', closeOnEscape);
  }, [open, wide, onClose]);
  const form = loginCode ? <section className="stack" aria-live="polite">
    <h3>{t('Child login code')}</h3>
    <p className="mute">{t('Give this one-time code to your child. It expires in 10 minutes and can only be used once.')}</p>
    <output aria-label={t('Six-digit child login code')} style={{ display: 'block', textAlign: 'center', fontSize: '2rem', fontWeight: 700, letterSpacing: '.3em', fontVariantNumeric: 'tabular-nums' }}>{loginCode}</output>
    <Button size="lg" style={{ width: '100%' }} onClick={onClose}>{t('Done')}</Button>
  </section> : <>
    {err && <div className="alert" role="alert">{err.message} {err.code === 'consent_required' && <Link to="/privacy">{t('Open Privacy')}</Link>}</div>}
    <Input id="cn" label={t('Full name')} value={f.full_name} onChange={(e) => setF({ ...f, full_name: e.target.value })} error={fe.full_name} />
    <Input id="cb" type="date" label={t('Date of birth')} value={f.birth_date} onChange={(e) => setF({ ...f, birth_date: e.target.value })} error={fe.birth_date} />
    <Input id="cp" type="tel" label={t('Child phone number (optional)')} value={f.phone} onChange={(e) => setF({ ...f, phone: e.target.value })} error={fe.phone} autoComplete="tel" />
    <SchoolSearch value={f.school} onChange={(s) => setF({ ...f, school: s })} error={fe.school_id} />
    <Input id="cg" label={t('Grade (optional)')} value={f.grade} onChange={(e) => setF({ ...f, grade: e.target.value })} />
    <Button size="lg" loading={busy} style={{ width: '100%' }} onClick={async () => { setBusy(true); setErr(null); try { const body = new FormData(); body.set('full_name', f.full_name); body.set('birth_date', f.birth_date); body.set('grade', f.grade); body.set('phone', f.phone); body.set('school_id', f.school?.id ?? ''); const result = await api('/children', { method: 'POST', body }); setLoginCode(result.otp); qc.invalidateQueries({ queryKey: ['children'] }); refresh(); } catch (e) { setErr(e); } finally { setBusy(false); } }}>{t('Add child')}</Button>
  </>;
  if (!wide) return <BottomSheet open={open} onClose={onClose} title={t('Add a child')}>{form}</BottomSheet>;
  return <AnimatePresence>
    {open && <motion.section key="add-child" className="children-overlay-view" aria-labelledby="children-add-title"
      initial={{ x: '100%' }} animate={{ x: 0 }} exit={{ x: '100%' }} transition={{ duration: reduceMotion ? 0 : .48, ease: [.8, 0, .2, 1] }}>
      <header className="children-add-view__header">
        <button className="iconbtn" type="button" aria-label={t('Back')} title={t('Back')} onClick={onClose}><span aria-hidden="true">←</span></button>
        <h2 id="children-add-title">{t('Add a child')}</h2>
      </header>
      {form}
    </motion.section>}
  </AnimatePresence>;
}

function ProofSheet({ child, onClose }) {
  const qc = useQueryClient(); const toast = useToast(); const { refresh } = useAuth(); const [mode, setMode] = useState(null); const [ref, setRef] = useState(''); const [code, setCode] = useState(''); const [sent, setSent] = useState(null); const [err, setErr] = useState(null); const [file, setFile] = useState(null);
  const done = () => { qc.invalidateQueries({ queryKey: ['children'] }); refresh(); onClose(); };
  const run = async (fn) => { setErr(null); try { await fn(); } catch (e) { setErr(e); } };
  return (<BottomSheet open={!!child} onClose={onClose} title={t('Prove you are {n}’s guardian', { n: child?.full_name })}>
    {err && <div className="alert" role="alert">{err.message}</div>}
    {!mode && <div className="stack"><Button size="lg" onClick={() => setMode('otp')}>{t('Text a code to the number my school has')}</Button><Button size="lg" variant="ghost" onClick={() => setMode('doc')}>{t('Upload a school ID or letter')}</Button></div>}
    {mode === 'otp' && <><Input id="sr" label={t('Student number from the school')} value={ref} onChange={(e) => setRef(e.target.value)} />
      {!sent ? <Button size="lg" style={{ width: '100%' }} onClick={() => run(async () => setSent(await api(`/children/${child.id}/guardian/school-otp/request`, { method: 'POST', body: { student_ref: ref } })))}>{t('Send code')}</Button>
        : <><p className="mute">{t('We sent a code to the school’s number ending {p}.', { p: sent.phone_hint })}</p><OTPInput value={code} onChange={setCode} /><div style={{ height: 12 }} /><Button size="lg" style={{ width: '100%' }} disabled={code.length !== 6} onClick={() => run(async () => { await api(`/children/${child.id}/guardian/school-otp/verify`, { method: 'POST', body: { student_ref: ref, code } }); toast(t('Linked!')); done(); })}>{t('Verify')}</Button></>}</>}
    {mode === 'doc' && <><Input id="gd" type="file" accept="image/jpeg,image/png,application/pdf" label={t('School ID or enrolment letter')} onChange={(e) => setFile(e.target.files[0])} />
      <Button size="lg" style={{ width: '100%' }} disabled={!file} onClick={() => run(async () => { const fd = new FormData(); fd.append('document', file); await api(`/children/${child.id}/guardian/document`, { method: 'POST', body: fd }); toast(t('Sent for review.')); done(); })}>{t('Submit for review')}</Button></>}
  </BottomSheet>);
}

function ChildRow({ c }) {
  return (
    <div className="card children-row">
      <Link to={`/children/${c.id}`} state={{ panelNavigation: true }} className="children-row__link" aria-label={t('View information for {name}', { name: c.full_name })} />
      <div className="children-row__summary">
        <span className="children-avatar" aria-hidden="true">👤</span>
        <div className="children-row__identity"><h3>{c.full_name}</h3></div>
        <Badge tone={c.verification_status === 'Verified' ? 'ok' : 'warn'}>{t(c.verification_status === 'Verified' ? 'Verified' : 'Pending')}</Badge>
      </div>
    </div>
  );
}

export function ChildDetailsPage() {
  const { id } = useParams(); const navigate = useNavigate(); const { nestedPanelNavigation = false } = useOutletContext() || {}; const { data, isLoading, error, refetch } = useChildren(); const [wide, setWide] = useState(() => window.innerWidth >= 760);
  const qc = useQueryClient(); const toast = useToast();
  const [proofOpen, setProofOpen] = useState(false); const [loginCode, setLoginCode] = useState(null); const [loginCodeError, setLoginCodeError] = useState(''); const [codeBusy, setCodeBusy] = useState(false); const [col, setCol] = useState({ full_name: '', phone: '', relationship: '' });
  useEffect(() => { const update = () => setWide(window.innerWidth >= 760); window.addEventListener('resize', update); return () => window.removeEventListener('resize', update); }, []);
  const issueLoginCode = async (childId) => {
    setCodeBusy(true); setLoginCodeError(''); setLoginCode(null);
    try { const result = await api(`/children/${childId}/login-code`, { method: 'POST' }); setLoginCode(result.otp); }
    catch (e) { setLoginCodeError(e.message); }
    finally { setCodeBusy(false); }
  };
  const back = () => navigate('/children', { replace: true, state: { mainTabBarNavigation: true, panelBackNavigation: true } });
  const backButton = <button className="iconbtn" type="button" aria-label={t('Back')} title={t('Back')} onClick={back}><span aria-hidden="true">←</span></button>;
  const child = data?.children.find((item) => String(item.id) === id);
  let content;
  if (isLoading) content = <div className="shell child-detail-page"><header className="child-detail-page__header">{backButton}</header><Skeleton h={120} /></div>;
  else if (error) content = <div className="shell child-detail-page"><header className="child-detail-page__header">{backButton}</header><ErrorState error={error} retry={refetch} /></div>;
  else if (!child) content = <div className="shell child-detail-page"><header className="child-detail-page__header">{backButton}</header><EmptyState title={t('Child not found')} action={<Link className="btn btn--primary" to="/children" state={{ mainTabBarNavigation: true }}>{t('Back to My children')}</Link>} /></div>;
  else {
    const status = child.status === 'approved' ? t('Linked') : child.status === 'rejected' ? t('Not approved') : t('Waiting for proof');
    const tone = child.status === 'approved' ? 'ok' : child.status === 'rejected' ? 'danger' : 'warn';
    content = (
      <div className="shell child-detail-page">
      <header className="child-detail-page__header">{backButton}<h1 className="headline">{child.full_name}</h1></header>
      <section className="card child-detail-card" aria-label={t('Child information')}>
        <div className="children-row__summary">
          <span className="children-avatar" aria-hidden="true">👤</span>
          <div className="children-row__identity">
            <h2>{child.full_name}</h2>
            <Badge tone={tone}>{status}</Badge>
          </div>
        </div>
        <dl className="child-detail-list">
          <div><dt>{t('School')}</dt><dd>{child.school_name || t('School not selected')}</dd></div>
          {child.phone && <div><dt>{t('Phone number')}</dt><dd>{child.phone}</dd></div>}
          <div><dt>{t('Grade')}</dt><dd>{child.grade || t('Not provided')}</dd></div>
          <div><dt>{t('Account')}</dt><dd>{child.has_account ? t('Login created') : t('No login yet')}</dd></div>
        </dl>
        {child.decision_note && <p className="alert" role="note">{child.decision_note}</p>}
      </section>
      <section className="stack child-detail-actions" aria-label={t('Child actions')}>
        {child.status !== 'approved' && child.proof_method !== 'adult_student_link' && <Button variant="ghost" onClick={() => setProofOpen(true)}>{t('Prove guardianship')}</Button>}
        {child.is_minor && <Button size="sm" variant="line" loading={codeBusy} onClick={() => issueLoginCode(child.id)}>{child.has_account ? t('Generate a new child login code') : t('Give {n} a login', { n: child.full_name })}</Button>}
        {loginCodeError && <p className="err" role="alert">{loginCodeError}</p>}
        {loginCode && <div className="card stack" role="status">
          <strong>{t('Child login code')}</strong>
          <output aria-label={t('Six-digit child login code')} style={{ display: 'block', textAlign: 'center', fontSize: '2rem', fontWeight: 700, letterSpacing: '.3em', fontVariantNumeric: 'tabular-nums' }}>{loginCode}</output>
          <p className="mute">{t('Give this one-time code to your child. It expires in 10 minutes and can only be used once.')}</p>
        </div>}
        {child.status === 'approved' && <details className="child-detail-actions__collectors">
          <summary>{t('Authorised collectors')}</summary>
          <Collectors id={child.id} />
          <div className="row">
            <Input id={`cn${child.id}`} label={t('Name')} value={col.full_name} onChange={(e) => setCol({ ...col, full_name: e.target.value })} />
            <Input id={`cp${child.id}`} label={t('Phone')} value={col.phone} onChange={(e) => setCol({ ...col, phone: e.target.value })} />
          </div>
          <Button size="sm" onClick={async () => { try { await api(`/children/${child.id}/collectors`, { method: 'POST', body: col }); setCol({ full_name: '', phone: '', relationship: '' }); qc.invalidateQueries({ queryKey: ['collectors', child.id] }); } catch (e) { toast(e.message, 'error'); } }}>{t('Add collector')}</Button>
        </details>}
      </section>
      <ProofSheet child={proofOpen ? child : null} onClose={() => setProofOpen(false)} />
      </div>
    );
  }
  return wide || nestedPanelNavigation ? content : <BottomSheet open onClose={back} title={t('Child information')}>{content}</BottomSheet>;
}

function Collectors({ id }) {
  const q = useQuery({ queryKey: ['collectors', id], queryFn: () => api(`/children/${id}/collectors`) }); const qc = useQueryClient();
  return <ul className="small">{q.data?.collectors.map((x) => <li key={x.id}>{x.full_name} (…{x.phone_end}) <button className="link" onClick={async () => { await api(`/children/${id}/collectors/${x.id}`, { method: 'DELETE' }); qc.invalidateQueries({ queryKey: ['collectors', id] }); }}>{t('Remove')}</button></li>)}</ul>;
}

export default function ChildrenPage() {
  const { data, isLoading, error, refetch } = useChildren(); const [add, setAdd] = useState(false); const [sp] = useSearchParams(); const respond = sp.get('respond'); const qc = useQueryClient(); const { refresh } = useAuth();
  return (
    <div className="shell children-page">
      <h1 className="headline">{t('My children')}</h1>
      <section className="children-list" aria-label={t('My children')}>
      {respond && <div className="alert alert--info" style={{ marginTop: 14 }}>{t('A student asked to link you as their parent.')} <div className="row" style={{ marginTop: 8 }}><Button size="sm" onClick={async () => { await api(`/guardianships/${respond}/respond`, { method: 'POST', body: { accept: true } }); qc.invalidateQueries({ queryKey: ['children'] }); refresh(); }}>{t('Accept')}</Button><Button size="sm" variant="ghost" onClick={() => api(`/guardianships/${respond}/respond`, { method: 'POST', body: { accept: false } })}>{t('Decline')}</Button></div></div>}
      {isLoading && <Skeleton h={80} />}{error && <ErrorState error={error} retry={refetch} />}
      {data?.children.length === 0 && <EmptyState title={t('No children yet')}>{t('Add your child and prove you are their guardian. This keeps every ride safe.')}</EmptyState>}
      <div className="stack children-list__items">{data?.children.map((c) => <ChildRow key={c.id} c={c} />)}</div>
      <button className="children-add" type="button" onClick={() => setAdd(true)}><span aria-hidden="true">+</span>{t('Add Child')}</button>
      </section>
      <AddChild open={add} onClose={() => setAdd(false)} />
    </div>
  );
}
