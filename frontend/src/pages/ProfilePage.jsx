import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { useAuth } from '../auth/AuthContext';
import { useVerification, useVehicles, useEligibility, useMyHome, useParentLinks } from '../api/hooks';
import { api } from '../api/client';
import { Badge, BottomSheet, Button, Input, Skeleton, ErrorState, useToast } from '../components/ui';
import { t } from '../i18n';

const LABEL = () => ({ phone: t('Phone number'), identity: t('Identity (ID card)'), selfie: t('Selfie'), driving_licence: t('Driving licence'), insurance: t('Vehicle insurance'), police: t('Police check'), school_proof: t('School proof') });
const TONE = { approved: 'ok', pending: '', rejected: 'danger', needs_info: 'warn', expired: 'danger', invalidated: 'warn', not_started: 'warn' };
const WORD = () => ({ approved: t('Approved'), pending: t('In review'), rejected: t('Not approved'), needs_info: t('More info needed'), expired: t('Expired'), invalidated: t('Re-verify'), not_started: t('Not started') });

function UploadSheet({ layer, onClose }) {
  const qc = useQueryClient(); const toast = useToast(); const [f, setF] = useState({ value: '', birth_date: '', expires_at: '' }); const [file, setFile] = useState(null); const [err, setErr] = useState(null); const [busy, setBusy] = useState(false);
  const submit = async () => { setBusy(true); setErr(null); const fd = new FormData(); Object.entries(f).forEach(([k, v]) => v && fd.append(k, v)); if (file) fd.append('document', file); try { await api(`/verification/${layer}`, { method: 'POST', body: fd }); toast(t('Sent for review.')); qc.invalidateQueries({ queryKey: ['verification'] }); qc.invalidateQueries({ queryKey: ['eligibility'] }); onClose(); } catch (e) { setErr(e); } finally { setBusy(false); } };
  const fe = err?.fields ?? {};
  return (<BottomSheet open={!!layer} onClose={onClose} title={LABEL()[layer] ?? ''}>
    <p className="mute small">{t('Your document is only seen by our review team, and identity photos are deleted once approved.')}</p>
    {err && <div className="alert" role="alert">{err.message}</div>}
    {['identity', 'driving_licence'].includes(layer) && <Input id="v" label={layer === 'identity' ? t('ID number') : t('Licence number')} value={f.value} onChange={(e) => setF({ ...f, value: e.target.value })} error={fe.value} />}
    {layer === 'identity' && <Input id="b" type="date" label={t('Date of birth on your ID')} value={f.birth_date} onChange={(e) => setF({ ...f, birth_date: e.target.value })} error={fe.birth_date} />}
    {['driving_licence', 'insurance'].includes(layer) && <Input id="x" type="date" label={t('Expiry date')} value={f.expires_at} onChange={(e) => setF({ ...f, expires_at: e.target.value })} error={fe.expires_at} />}
    <Input id="d" type="file" accept="image/jpeg,image/png,application/pdf" capture={layer === 'selfie' ? 'user' : undefined} label={layer === 'selfie' ? t('Take a selfie') : t('Photo or PDF (max 5 MB)')} onChange={(e) => setFile(e.target.files[0])} error={fe.document} />
    <Button size="lg" loading={busy} style={{ width: '100%' }} onClick={submit}>{t('Submit for review')}</Button></BottomSheet>);
}

function VehicleSheet({ open, onClose }) {
  const qc = useQueryClient(); const toast = useToast(); const [f, setF] = useState({ make: '', model: '', colour: '', plate: '', capacity: 5 }); const [err, setErr] = useState(null);
  const fe = err?.fields ?? {};
  return (<BottomSheet open={open} onClose={onClose} title={t('Add a vehicle')}>
    {err && <div className="alert" role="alert">{err.message}</div>}
    {[['make', t('Make')], ['model', t('Model')], ['colour', t('Colour')], ['plate', t('Number plate')]].map(([k, l]) => <Input key={k} id={`v${k}`} label={l} value={f[k]} onChange={(e) => setF({ ...f, [k]: e.target.value })} error={fe[k]} />)}
    <Input id="vcap" type="number" min="2" max="12" label={t('Seats including driver')} value={f.capacity} onChange={(e) => setF({ ...f, capacity: Number(e.target.value) })} error={fe.capacity} />
    <Button size="lg" style={{ width: '100%' }} onClick={async () => { setErr(null); try { await api('/vehicles', { method: 'POST', body: f }); toast(t('Vehicle sent for review.')); qc.invalidateQueries({ queryKey: ['vehicles'] }); onClose(); } catch (e) { setErr(e); } }}>{t('Save vehicle')}</Button></BottomSheet>);
}

export default function ProfilePage() {
  const { user } = useAuth(); const ver = useVerification(); const veh = useVehicles(); const el = useEligibility(); const home = useMyHome(); const links = useParentLinks();
  const [layer, setLayer] = useState(null); const [vSheet, setVSheet] = useState(false); const qc = useQueryClient(); const toast = useToast(); const [plink, setPlink] = useState('');
  const parent = user.account_type === 'adult';
  const setHome = () => navigator.geolocation?.getCurrentPosition(async (p) => { try { await api('/me/home', { method: 'PUT', body: { lat: p.coords.latitude, lng: p.coords.longitude } }); toast(t('Home location saved. Others only see a rough distance.')); qc.invalidateQueries({ queryKey: ['my-home'] }); } catch (e) { toast(e.message, 'error'); } }, () => toast(t('Allow location access to set your pickup area.'), 'error'));
  return (
    <div className="shell"><h1 className="headline">{t('Profile & verification')}</h1>
      {parent && el.data && <div className={`alert ${el.data.eligible ? 'alert--ok' : 'alert--info'}`}>{el.data.eligible ? t('You are verified to drive.') : <><strong>{t('To drive you still need:')}</strong><ul>{el.data.reasons.map((r) => <li key={r.code}>{r.message}</li>)}</ul></>}</div>}
      <h2 style={{ fontSize: '1.3rem' }}>{t('Verification')}</h2>
      {ver.isLoading && <Skeleton h={60} />}{ver.error && <ErrorState error={ver.error} />}
      <div className="card list" style={{ padding: '4px 16px' }}>{ver.data?.layers.map((l) => (
        <div className="li" key={l.layer}><div style={{ flex: 1 }}><strong>{LABEL()[l.layer]}</strong>{l.driver_only && <span className="mute small"> · {t('to drive')}</span>}
          {(l.reason || l.note) && <div className="small" style={{ color: 'var(--danger)' }}>{l.reason} {l.note}</div>}{l.expires_at && l.status === 'approved' && <div className="mute small">{t('Valid until {d}', { d: l.expires_at })}</div>}</div>
          <Badge tone={TONE[l.status]}>{WORD()[l.status]}</Badge>
          {l.layer !== 'phone' && ['not_started', 'rejected', 'needs_info', 'expired', 'invalidated', 'approved'].includes(l.status) && <Button size="sm" variant="ghost" onClick={() => setLayer(l.layer)}>{l.status === 'approved' ? t('Renew') : t('Upload')}</Button>}</div>))}</div>
      {parent && <><div className="row row--between" style={{ marginTop: 26 }}><h2 style={{ fontSize: '1.3rem', margin: 0 }}>{t('Vehicles')}</h2><Button size="sm" variant="ghost" onClick={() => setVSheet(true)}>{t('Add vehicle')}</Button></div>
        <div className="card list">{veh.data?.vehicles.length === 0 && <p className="mute">{t('Only needed if you want to drive.')}</p>}{veh.data?.vehicles.map((v) => <div className="li" key={v.id}><div style={{ flex: 1 }}><strong>{v.make} {v.model}</strong><div className="mute small">{v.plate_display} · {v.capacity} {t('seats')}</div>{v.decision_note && <div className="small" style={{ color: 'var(--danger)' }}>{v.decision_note}</div>}</div><Badge tone={TONE[v.status]}>{WORD()[v.status] ?? v.status}</Badge></div>)}</div></>}
      <h2 style={{ fontSize: '1.3rem', marginTop: 26 }}>{t('Location & presence')}</h2>
      <div className="card"><p className="mute small">{t('Your home location is private. Other families only see a rough distance like “about 2 km”.')}</p>
        <div className="row"><Button variant="ghost" onClick={setHome}>{home.data?.lat ? t('Update home location') : t('Use my current location')}</Button>
          <label className="row"><input type="checkbox" checked={!!home.data?.presence} onChange={async (e) => { try { await api('/me/presence', { method: 'PUT', body: { opt_in: e.target.checked } }); qc.invalidateQueries({ queryKey: ['my-home'] }); } catch (x) { toast(x.message, 'error'); } }} /> {t('Show me as “online now” to nearby parents')}</label></div></div>
      {!parent && <><h2 style={{ fontSize: '1.3rem', marginTop: 26 }}>{t('Link a parent (optional)')}</h2>
        <div className="card"><p className="mute small">{t('You decide what your parent can see.')}</p>
          {links.data?.links.map((l) => <div className="row row--between" key={l.id}><span>{l.parent_name} <Badge>{l.status}</Badge></span>{l.status === 'approved' && <label className="row"><input type="checkbox" checked={!!Number(l.share)} onChange={async (e) => { await api(`/me/parent-links/${l.id}`, { method: 'PATCH', body: { share: e.target.checked } }); qc.invalidateQueries({ queryKey: ['parent-links'] }); }} /> {t('Let them see my rides')}</label>}</div>)}
          <Input id="pl" type="tel" label={t('Parent’s phone number')} value={plink} onChange={(e) => setPlink(e.target.value)} /><Button onClick={async () => { try { const r = await api('/me/parent-link', { method: 'POST', body: { parent_phone: plink } }); toast(r.note); setPlink(''); qc.invalidateQueries({ queryKey: ['parent-links'] }); } catch (e) { toast(e.message, 'error'); } }}>{t('Send request')}</Button></div></>}
      <UploadSheet layer={layer} onClose={() => setLayer(null)} /><VehicleSheet open={vSheet} onClose={() => setVSheet(false)} />
    </div>
  );
}
