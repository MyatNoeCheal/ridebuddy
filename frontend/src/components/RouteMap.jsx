import { MapContainer, TileLayer, Polyline, Marker, Tooltip, useMap } from 'react-leaflet';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect } from 'react';
import { t } from '../i18n';

const num = (n, cls) => L.divIcon({ className: '', html: `<div class="pin ${cls}" style="width:34px;height:34px;font-weight:700">${n}</div>`, iconSize: [34, 34], iconAnchor: [17, 17] });
function Fit({ points }) { const map = useMap(); useEffect(() => { if (points.length) map.fitBounds(points, { padding: [50, 50] }); }, [map, points.length]); return null; }

/** colorBy 'traffic' = delay factor / closures. 'load_before' | 'load_after' = how full each road is with groups' vehicles. */
function roadStyle(e, colorBy) {
  if (e.blocked) return { color: '#111', weight: 5, dashArray: '2 8' };
  if (colorBy === 'traffic') return e.factor >= 2 ? { color: '#d92d20', weight: 6 } : e.factor >= 1.3 ? { color: '#f79009', weight: 6 } : { color: '#12b76a', weight: 5 };
  const ratio = (e[colorBy] ?? 0) / (e.capacity || 8);
  if (ratio === 0) return { color: '#98a2b3', weight: 3 };
  return ratio >= 1 ? { color: '#d92d20', weight: 8 } : ratio >= 0.67 ? { color: '#f79009', weight: 7 } : { color: '#12b76a', weight: 6 };
}
const tip = (e, colorBy) => e.blocked ? `${e.name} · ${t('closed')}` : colorBy === 'traffic' ? `${e.name}${e.factor > 1 ? ` · ${t('{n}× slower', { n: e.factor })}` : ''}` : `${e.name}: ${e[colorBy] ?? 0} / ${e.capacity} ${t('groups')}`;

/** Road network + optional lines (e.g. recommended route) + numbered stops. */
export default function RouteMap({ stops, network, lines = [], colorBy = 'traffic' }) {
  const pts = stops.map((s) => [s.lat, s.lng]);
  const fit = network.length ? network.flatMap((e) => [e.from, e.to]) : pts;   // show the whole road network, not just your stops
  return (
    <div style={{ height: 460, borderRadius: 24, overflow: 'hidden', border: '1px solid var(--line)' }} role="region" aria-label={t('Map of the route')}>
      <MapContainer center={pts[0]} zoom={15} style={{ height: '100%', width: '100%' }} scrollWheelZoom={false}>
        <TileLayer attribution="&copy; OpenStreetMap contributors" url="https://tile.openstreetmap.org/{z}/{x}/{y}.png" />
        {network.map((e) => <Polyline key={`${colorBy}${e.id}`} positions={[e.from, e.to]} pathOptions={{ ...roadStyle(e, colorBy), opacity: 0.6 }}><Tooltip sticky>{tip(e, colorBy)}</Tooltip></Polyline>)}
        {lines.map((l, i) => <Polyline key={i} positions={l.path} pathOptions={{ color: l.color, weight: l.weight ?? 6, dashArray: l.dash, opacity: 0.95 }} />)}
        {stops.map((s) => <Marker key={s.seq} position={[s.lat, s.lng]} icon={num(s.kind === 'school' ? '🏫' : s.seq + 1, s.kind === 'school' ? 'pin--school' : s.kind === 'start' ? 'pin--home' : 'pin--car')}><Tooltip>{s.name}</Tooltip></Marker>)}
        <Fit points={fit} />
      </MapContainer>
    </div>
  );
}