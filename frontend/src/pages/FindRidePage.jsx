import { useNavigate } from 'react-router-dom';
import { useAuth } from '../auth/AuthContext';
import { useMatches, useOpenGroups } from '../api/hooks';
import { api } from '../api/client';
import { Badge, Button, ChildChip, EmptyState, Skeleton, ErrorState, UserCard, useToast } from '../components/ui';
import { Link } from 'react-router-dom';
import { t } from '../i18n';
import { useQueryClient } from '@tanstack/react-query';

export default function FindRidePage() {
  const { kids, activeChildId, setActiveChild } = useAuth(); const nav = useNavigate(); const toast = useToast(); const qc = useQueryClient();
  const m = useMatches(activeChildId); const g = useOpenGroups(activeChildId);
  const join = async (gid) => { try { await api(`/groups/${gid}/join`, { method: 'POST', body: { child_id: activeChildId } }); toast(t('Request sent. The driver will review it.')); qc.invalidateQueries({ queryKey: ['open-groups'] }); } catch (e) { toast(e.message, 'error'); } };
  if (!kids.length) return <div className="shell"><EmptyState title={t('Add a child first')} action={<Link className="btn btn--primary" to="/children">{t('Add a child')}</Link>}>{t('We match families by school, so we need to know where your child studies.')}</EmptyState></div>;
  return (
    <div className="shell">
      <div className="chips">{kids.map((c) => <ChildChip key={c.id} child={c} selected={c.id === activeChildId} onSelect={setActiveChild} />)}</div>
      <h1 className="headline">{t('Rides near')} <span className="blue">{m.data?.school?.name ?? '…'}</span></h1>
      <h2 style={{ fontSize: '1.3rem' }}>{t('Groups with a free seat')}</h2>
      {g.isLoading && <Skeleton h={60} />}{g.error && <ErrorState error={g.error} />}
      {g.data?.groups.length === 0 && <p className="mute">{t('No open groups at this school yet. Message a nearby driver, or start your own if you can drive.')}</p>}
      <div className="stack">{g.data?.groups.map((x) => (
        <div className="card" key={x.id}><div className="row row--between"><h3>{x.name}</h3><Badge tone="ok">{t('{n} seats free', { n: x.seats_free })}</Badge></div>
          <p className="mute small">{t('Leaves {t} · {c} MMK per child per month', { t: x.departure_time, c: x.cost_per_child_mmk.toLocaleString() })}</p>
          <Button onClick={() => join(x.id)}>{t('Ask to join')}</Button></div>))}</div>
      <h2 style={{ fontSize: '1.3rem', marginTop: 28 }}>{t('Verified families nearby')}</h2>
      {m.isLoading && <Skeleton h={60} />}{m.error && <ErrorState error={m.error} retry={m.refetch} />}
      {m.data?.matches.length === 0 && <p className="mute">{t('No matching families yet.')}</p>}
      <div className="card list" style={{ padding: '4px 16px' }}>{m.data?.matches.map((x) => (
        <UserCard key={x.user_id} name={x.name} online={x.online}
          subtitle={`${x.same_school ? t('Same school') : x.school_name}${x.distance ? ` · ${x.distance}` : ''}`}
          badges={[x.verified && <Badge key="v" tone="ok">{t('ID verified')}</Badge>, x.driver && <Badge key="d">{t('Can drive')}</Badge>]}
          action={<Button size="sm" variant="ghost" onClick={() => nav(`/chat?to=${x.user_id}`)}>{t('Message')}</Button>} />))}</div>
    </div>
  );
}
