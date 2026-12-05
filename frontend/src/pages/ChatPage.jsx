import { useState, useEffect, useRef } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { useConversations, useMessages } from '../api/hooks';
import { api } from '../api/client';
import { Button, EmptyState, Input, Skeleton, ErrorState, Badge, PhotoFrame, useToast } from '../components/ui';
import ReportSheet from '../components/ReportSheet';
import { t } from '../i18n';

function ConsentHint({ e }) { return e?.code === 'consent_required' ? <div className="alert">{e.message} <Link to="/privacy">{t('Open Privacy')}</Link></div> : e ? <div className="alert" role="alert">{e.message}</div> : null; }

function NewRequest({ to }) {
  const [msg, setMsg] = useState(''); const [err, setErr] = useState(null); const nav = useNavigate(); const qc = useQueryClient(); const toast = useToast();
  const send = async () => { try { const r = await api('/conversations', { method: 'POST', body: { to_user_id: Number(to), message: msg } }); qc.invalidateQueries({ queryKey: ['conversations'] }); toast(t('Request sent.')); nav(`/chat/${r.id}`, { replace: true }); } catch (e) { if (e.code === 'exists') nav(`/chat/${e.extra.conversation_id}`, { replace: true }); else setErr(e); } };
  return (<div className="card"><h2 style={{ fontSize: '1.4rem' }}>{t('Say hello')}</h2><p className="mute">{t('Send a short message request. They choose whether to reply. Phone numbers can be shared once you are in the same active group.')}</p>
    <ConsentHint e={err} /><Input id="m" as="textarea" label={t('Your message')} maxLength={200} value={msg} onChange={(e) => setMsg(e.target.value)} error={err?.fields?.message} hint={`${msg.length}/200`} />
    <Button size="lg" disabled={!msg.trim()} onClick={send}>{t('Send request')}</Button></div>);
}

function Thread({ id }) {
  const { data, error } = useMessages(id); const qc = useQueryClient(); const [body, setBody] = useState(''); const [err, setErr] = useState(null); const [rep, setRep] = useState(false); const end = useRef(null); const toast = useToast();
  useEffect(() => { end.current?.scrollIntoView({ block: 'end' }); }, [data?.messages?.length]);
  const refresh = () => qc.invalidateQueries({ queryKey: ['messages', id] });
  const send = async (e) => { e.preventDefault(); setErr(null); try { await api(`/conversations/${id}/messages`, { method: 'POST', body: { body } }); setBody(''); refresh(); } catch (x) { setErr(x); } };
  if (error) return <ErrorState error={error} />; if (!data) return <Skeleton h={120} />;
  return (<div className="chat-thread">
    <div className="row row--between chat-thread__header"><h2 style={{ fontSize: '1.4rem' }}><PhotoFrame name={data.other.name} size={32} /> {data.other.name}</h2>
      <div className="row"><Button size="sm" variant="line" onClick={() => setRep(true)}>{t('Report')}</Button><Button size="sm" variant="danger" onClick={async () => { if (confirm(t('Block this person? They will not be able to message you.'))) { await api('/blocks', { method: 'POST', body: { user_id: data.other.id } }); toast(t('Blocked')); refresh(); qc.invalidateQueries({ queryKey: ['conversations'] }); } }}>{t('Block')}</Button></div></div>
    <div className="bubbles chat-thread__messages" aria-live="polite">{data.messages.map((m) => <div key={m.id} className={`bubble${m.mine ? ' bubble--me' : ''}`}>{m.body}</div>)}<div ref={end} /></div>
    {data.incoming_request && <div className="card chat-thread__notice"><p>{t('{n} would like to message you.', { n: data.other.name })}</p><div className="row"><Button onClick={async () => { await api(`/conversations/${id}/respond`, { method: 'POST', body: { accept: true } }); refresh(); qc.invalidateQueries({ queryKey: ['conversations'] }); }}>{t('Accept')}</Button><Button variant="ghost" onClick={async () => { await api(`/conversations/${id}/respond`, { method: 'POST', body: { accept: false } }); qc.invalidateQueries({ queryKey: ['conversations'] }); }}>{t('Decline')}</Button></div></div>}
    {data.status === 'request' && !data.incoming_request && <p className="mute chat-thread__notice">{t('Waiting for them to accept your request.')}</p>}
    {data.status === 'blocked' && <p className="mute chat-thread__notice">{t('This conversation is blocked.')}</p>}
    {data.can_send && <form className="chat-thread__composer" onSubmit={send}><ConsentHint e={err} /><div className="row chat-thread__composer-row"><input aria-label={t('Message')} style={{ flex: 1, minHeight: 52, borderRadius: 26, border: '1.5px solid var(--line)', padding: '0 18px', font: 'inherit' }} maxLength={500} value={body} onChange={(e) => setBody(e.target.value)} placeholder={t('Write a message')} /><Button type="submit" disabled={!body.trim()}>{t('Send')}</Button></div></form>}
    <ReportSheet open={rep} onClose={() => setRep(false)} conversationId={Number(id)} defaultCategory="messaging" />
  </div>);
}

export default function ChatPage() {
  const { id } = useParams(); const [sp] = useSearchParams(); const to = sp.get('to'); const list = useConversations();
  return (
    <div className={`shell chat-page${id ? ' chat-page--thread' : ''}`}>
      <h1 className="headline">{t('Chat')}</h1>
      {id ? <><p><Link to="/chat">← {t('All conversations')}</Link></p><Thread id={id} /></> : to ? <NewRequest to={to} /> : <>
        {list.isLoading && <Skeleton h={60} />}{list.error && <ErrorState error={list.error} retry={list.refetch} />}
        {list.data?.conversations.length === 0 && <EmptyState title={t('No conversations yet')} action={<Link className="btn btn--primary" to="/find">{t('Find families')}</Link>}>{t('Message requests from verified parents show up here.')}</EmptyState>}
        <div className="card list" style={{ padding: '4px 16px' }}>{list.data?.conversations.map((c) => (
          <Link key={c.id} className="li" to={`/chat/${c.id}`}><PhotoFrame name={c.other_name} /><div style={{ flex: 1 }}><strong>{c.other_name}</strong> {c.incoming_request && <Badge tone="warn">{t('Request')}</Badge>}<div className="mute small">{c.last?.body?.slice(0, 70)}</div></div></Link>))}</div></>}
    </div>
  );
}
