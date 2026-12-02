import { useState } from 'react';
import { BottomSheet, Button, Input, Select, useToast } from './ui';
import { api } from '../api/client';
import { t } from '../i18n';

export default function ReportSheet({ open, onClose, tripId, subjectUserId, conversationId, defaultCategory = 'safety' }) {
  const [cat, setCat] = useState(defaultCategory); const [details, setDetails] = useState(''); const [busy, setBusy] = useState(false); const [err, setErr] = useState(null); const toast = useToast();
  const send = async () => {
    setBusy(true); setErr(null);
    try { const r = await api('/reports', { method: 'POST', body: { category: cat, details, trip_id: tripId, subject_user_id: subjectUserId, conversation_id: conversationId } }); toast(r.message); setDetails(''); onClose(); }
    catch (e) { setErr(e); } finally { setBusy(false); }
  };
  return (
    <BottomSheet open={open} onClose={onClose} title={t('Report a concern')}>
      <p className="mute">{t('Our safety team reads every report. In an emergency, call 199 first.')}</p>
      {err && <div className="alert" role="alert">{err.message}</div>}
      <Select id="rc" label={t('What is it about?')} value={cat} onChange={(e) => setCat(e.target.value)} options={[['safety', t('Safety')], ['behaviour', t('Behaviour')], ['trip_problem', t('A problem with a trip')], ['messaging', t('Messages')], ['other', t('Something else')]].map(([value, label]) => ({ value, label }))} />
      <Input id="rd" as="textarea" label={t('What happened?')} value={details} onChange={(e) => setDetails(e.target.value)} error={err?.fields?.details} />
      <Button size="lg" loading={busy} onClick={send} style={{ width: '100%' }}>{t('Send report')}</Button>
    </BottomSheet>
  );
}
