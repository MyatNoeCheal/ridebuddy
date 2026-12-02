import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { api } from './client';

const get = (key, path, opts = {}) => useQuery({ queryKey: key, queryFn: () => api(path, { admin: opts.admin }), retry: false, ...opts });
/** Mutation helper: act(method, path) → mutate(body); invalidates the given query keys. */
export function useAct(method, pathOrFn, { invalidate = [], admin = false } = {}) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: (body) => api(typeof pathOrFn === 'function' ? pathOrFn(body) : pathOrFn, { method, body, admin }),
    onSuccess: () => invalidate.forEach((k) => qc.invalidateQueries({ queryKey: k })),
  });
}

// Polling intervals follow the spec: trips/chat 5–10 s, presence ~60 s, notifications 30 s.
export const useConfig = () => get(['config'], '/config', { staleTime: 600_000 });
export const useNotifications = () => get(['notifications'], '/notifications', { refetchInterval: 30_000 });
export const useHome = (childId, student) => get(['home', childId, !!student], student ? '/me/student-home' : `/home?child_id=${childId}`, { enabled: student || !!childId, refetchInterval: 10_000 });
export const useTripState = (id) => get(['trip', id], `/trips/${id}/state`, { enabled: !!id, refetchInterval: 5_000 });
export const useChildren = () => get(['children'], '/children');
export const useVerification = () => get(['verification'], '/verification');
export const useVehicles = () => get(['vehicles'], '/vehicles');
export const useEligibility = () => get(['eligibility'], '/me/driver-eligibility');
export const useMatches = (childId) => get(['matches', childId], `/matches?child_id=${childId}`, { enabled: !!childId });
export const useOpenGroups = (childId) => get(['open-groups', childId], `/groups/open?child_id=${childId}`, { enabled: !!childId });
export const useGroups = () => get(['groups'], '/groups/mine');
export const useGroup = (id) => get(['group', id], `/groups/${id}`, { enabled: !!id, refetchInterval: 30_000 });
export const useGroupPreview = (id) => get(['group-preview', id], `/groups/${id}/preview`, { enabled: !!id });
export const useConversations = () => get(['conversations'], '/conversations', { refetchInterval: 10_000 });
export const useMessages = (id, after = 0) => get(['messages', id], `/conversations/${id}/messages?after_id=0`, { enabled: !!id, refetchInterval: 5_000 });
export const useConsents = () => get(['consents'], '/privacy/consents');
export const useMyHome = () => get(['my-home'], '/me/home');
export const useParentLinks = () => get(['parent-links'], '/me/parent-links');
export const useSharedTrip = (token) => get(['share', token], `/share/${token}`, { refetchInterval: 8_000 });
// admin
export const useAdminOverview = () => get(['a-overview'], '/admin/overview', { admin: true });
export const useAdminQueue = (type) => get(['a-queue', type], `/admin/queue?type=${type}`, { admin: true });
export const useAdminCase = (kind, id) => get(['a-case', kind, id], `/admin/cases/${kind}/${id}`, { admin: true });
