import { useQueryClient } from '@tanstack/react-query';
import { useConsents } from '../api/hooks';
import { api } from '../api/client';
import { Button, Skeleton, useToast, ErrorState } from '../components/ui';
import { useQuery } from '@tanstack/react-query';
import { t } from '../i18n';

const COPY = () => ({ terms: [t('Terms and privacy notice'), t('Required to use RideBuddy.')], location: [t('Location sharing'), t('Lets you set a private home area and appear online to nearby parents. Others only see rough distances.')], messaging: [t('Messaging'), t('Lets you message verified adults. Messages are deleted automatically after 30 days.')], child_data: [t('Child data'), t('Lets you add your children so we can match schools and rides. We keep only what is needed.')] });

export default function PrivacyPage() {
  const { data, error, refetch } = useConsents(); const reqs = useQuery({ queryKey: ['requests'], queryFn: () => api('/privacy/requests') }); const qc = useQueryClient(); const toast = useToast();
  const set = async (body) => { try { await api('/privacy/consents', { method: 'POST', body }); qc.invalidateQueries({ queryKey: ['consents'] }); } catch (e) { toast(e.message, 'error'); } };
  const request = async (kind) => { try { await api('/privacy/requests', { method: 'POST', body: { kind } }); toast(kind === 'export' ? t('Your export is ready below.') : t('Deletion requested. You have 7 days to change your mind.')); qc.invalidateQueries({ queryKey: ['requests'] }); } catch (e) { toast(e.message, 'error'); } };
  const download = async (id) => { const tok = sessionStorage.getItem('rb_token'); const r = await fetch(`/api/privacy/export/${id}`, { headers: { 'X-Auth-Token': tok } }); const j = await r.json(); const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([JSON.stringify(j.data, null, 2)], { type: 'application/json' })); a.download = 'ridebuddy-export.json'; a.click(); };
  return (
    <div className="shell"><h1 className="headline">{t('Privacy & data')}</h1>
      {error && <ErrorState error={error} retry={refetch} />}{!data && !error && <Skeleton h={80} />}
      <div className="card list" style={{ padding: '4px 16px' }}>{data && Object.entries(COPY()).map(([k, [title, body]]) => (
        <label className="li" key={k}><div style={{ flex: 1 }}><strong>{title}</strong><div className="mute small">{body}</div></div><input type="checkbox" style={{ width: 24, height: 24 }} checked={data.consents[k]} disabled={k === 'terms'} onChange={(e) => set({ kind: k, granted: e.target.checked })} aria-label={title} /></label>))}</div>
      {data?.children.length > 0 && <><h2 style={{ fontSize: '1.3rem', marginTop: 26 }}>{t('Children’s location')}</h2><p className="mute small">{t('As a parent you decide whether each child’s trips may be tracked.')}</p>
        <div className="card list" style={{ padding: '4px 16px' }}>{data.children.map((c) => <label className="li" key={c.id}><strong style={{ flex: 1 }}>{c.full_name}</strong><input type="checkbox" style={{ width: 24, height: 24 }} checked={c.location} onChange={(e) => set({ kind: 'location', granted: e.target.checked, child_id: c.id })} aria-label={c.full_name} /></label>)}</div></>}
      <h2 style={{ fontSize: '1.3rem', marginTop: 26 }}>{t('Your data')}</h2>
      <div className="card"><p className="mute small">{t('Download a copy of everything we hold about you, or ask us to delete your account. Deleted accounts are anonymised after a 7-day grace period.')}</p>
        <div className="row"><Button variant="ghost" onClick={() => request('export')}>{t('Request my data')}</Button><Button variant="danger" onClick={() => confirm(t('Delete your account and personal data?')) && request('deletion')}>{t('Delete my account')}</Button></div>
        <ul className="small">{reqs.data?.requests.map((r) => <li key={r.id}>{r.kind} · {r.status} · {r.created_at} {r.kind === 'export' && r.status === 'done' && <button className="link" onClick={() => download(r.id)}>{t('Download')}</button>} {r.kind === 'deletion' && r.status === 'pending' && <button className="link" onClick={async () => { await api(`/privacy/requests/${r.id}`, { method: 'DELETE' }); qc.invalidateQueries({ queryKey: ['requests'] }); }}>{t('Cancel')}</button>}</li>)}</ul></div>
    </div>
  );
}
