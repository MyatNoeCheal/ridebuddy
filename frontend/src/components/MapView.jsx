import { MapContainer, TileLayer, Marker, Circle, useMap } from 'react-leaflet';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect } from 'react';
import { t } from '../i18n';

const pin = (cls, glyph, size = 38) => L.divIcon({ className: '', html: `<div class="pin ${cls}" style="width:${size}px;height:${size}px">${glyph}</div>`, iconSize: [size, size], iconAnchor: [size / 2, size / 2] });
const icons = { car: pin('pin--car', '🚗', 44), stale: pin('pin--stale', '🚗', 44), school: pin('pin--school', '🏫'), home: pin('pin--home', '🏠') };

function Fit({ points }) {
  const map = useMap();
  useEffect(() => { if (points.length > 1) map.fitBounds(points, { padding: [70, 70], maxZoom: 16 }); else if (points.length === 1) map.setView(points[0], 15); }, [map, points.map((p) => p.join()).join('|')]);
  return null;
}
/** Vehicle marker is coral only while live; an old position is grey, dashed-circled and labelled. */
export default function MapView({ vehicle, live, school, home, summary, className = '', interactive = true }) {
  const pts = [vehicle, school, home].filter(Boolean).map((p) => [p.lat, p.lng]);
  return (
    <div className={`mapwrap ${className}`.trim()} role="region" aria-label={t('Map of the journey')} aria-hidden={!interactive}>
      <MapContainer center={pts[0] ?? [16.8409, 96.1735]} zoom={14} zoomControl={false} attributionControl
        dragging={interactive} scrollWheelZoom={interactive} doubleClickZoom={interactive} touchZoom={interactive} keyboard={interactive}>
        <TileLayer attribution="&copy; OpenStreetMap contributors" url="https://tile.openstreetmap.org/{z}/{x}/{y}.png" />
        {school && <Marker position={[school.lat, school.lng]} icon={icons.school} keyboard={false} />}
        {home && <Marker position={[home.lat, home.lng]} icon={icons.home} keyboard={false} />}
        {vehicle && <><Marker position={[vehicle.lat, vehicle.lng]} icon={live ? icons.car : icons.stale} keyboard={false} />
          {!live && <Circle center={[vehicle.lat, vehicle.lng]} radius={150} pathOptions={{ color: '#8a94a8', dashArray: '6 6', fillOpacity: 0.08 }} />}</>}
        <Fit points={pts} />
      </MapContainer>
      <p className="sr-only" aria-live="polite">{summary}</p>
    </div>
  );
}
