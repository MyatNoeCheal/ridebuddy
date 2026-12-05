import { MapContainer, TileLayer, Marker, Circle, Polyline, Popup, Tooltip, useMap, useMapEvents } from 'react-leaflet';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect, useRef } from 'react';
import { t } from '../i18n';

const pin = (cls, glyph, size = 38) => L.divIcon({ className: '', html: `<div class="pin ${cls}" style="width:${size}px;height:${size}px">${glyph}</div>`, iconSize: [size, size], iconAnchor: [size / 2, size / 2] });
const icons = { car: pin('pin--car', '🚗', 44), stale: pin('pin--stale', '🚗', 44), school: pin('pin--school', '🏫'), home: pin('pin--home', '🏠') };

function Fit({ points }) {
  const map = useMap();
  const centered = useRef(false); const fitted = useRef(false);
  useEffect(() => {
    if (fitted.current || points.length === 0) return;
    if (points.length > 1) {
      map.fitBounds(points, { padding: [70, 70], maxZoom: 16 });
      centered.current = true; fitted.current = true;
    } else if (!centered.current) {
      map.setView(points[0], 15);
      centered.current = true;
    }
  }, [map, points.map((p) => p.join()).join('|')]);
  return null;
}
function PickHomePoint({ onPick }) {
  useMapEvents({ click: (event) => onPick?.({ lat: event.latlng.lat, lng: event.latlng.lng }) });
  return null;
}
function MapInteraction({ enabled }) {
  const map = useMap();
  useEffect(() => {
    for (const handler of [map.dragging, map.scrollWheelZoom, map.doubleClickZoom, map.touchZoom, map.keyboard]) {
      if (!handler) continue;
      if (enabled) handler.enable(); else handler.disable();
    }
  }, [map, enabled]);
  return null;
}
/** Vehicle marker is coral only while live; an old position is grey, dashed-circled and labelled. */
export default function MapView({ vehicle, live, school, home, summary, route = [], demoRoute = [], demoHouses = [], className = '', interactive = true, pickHome = false, onPickHome }) {
  const pts = [vehicle, school, ...(pickHome ? [] : [home]), ...demoHouses, ...demoRoute].filter(Boolean).map((p) => [p.lat, p.lng]);
  return (
    <div className={`mapwrap ${className} ${pickHome ? 'mapwrap--pick-home' : ''}`.trim()} role="region" aria-label={t(pickHome ? 'Choose your home location on the background map' : 'Map of the journey')} aria-hidden={!(interactive || pickHome)}>
      <MapContainer center={pts[0] ?? [16.8409, 96.1735]} zoom={14} zoomControl={false} attributionControl
        dragging={interactive} scrollWheelZoom={interactive} doubleClickZoom={interactive} touchZoom={interactive} keyboard={interactive}>
        <TileLayer attribution="&copy; OpenStreetMap contributors" url="https://tile.openstreetmap.org/{z}/{x}/{y}.png" />
        <MapInteraction enabled={interactive || pickHome} />
        {pickHome && <PickHomePoint onPick={onPickHome} />}
        {demoRoute.length > 1 && <Polyline positions={demoRoute.map((p) => [p.lat, p.lng])} pathOptions={{ color: '#2563eb', weight: 5, opacity: 0.35, dashArray: '9 9', lineCap: 'round', lineJoin: 'round' }} />}
        {route.length > 1 && <>
          <Polyline positions={route.map((p) => [p.lat, p.lng])} pathOptions={{ color: '#fff', weight: 10, opacity: 0.95, lineCap: 'round', lineJoin: 'round' }} />
          <Polyline positions={route.map((p) => [p.lat, p.lng])} pathOptions={{ color: '#2563eb', weight: 5, opacity: 1, lineCap: 'round', lineJoin: 'round' }} />
        </>}
        {demoHouses.map((house) => <Marker key={house.child_id} position={[house.lat, house.lng]} icon={icons.home} keyboard={false}>
          <Tooltip direction="top" offset={[0, -12]} permanent>{house.name}</Tooltip>
          <Popup><strong>{house.name}</strong><br /><span>{t('Demo pickup point')}</span></Popup>
        </Marker>)}
        {school && <Marker position={[school.lat, school.lng]} icon={icons.school} keyboard={false} />}
        {home && <Marker position={[home.lat, home.lng]} icon={icons.home} keyboard={false} />}
        {vehicle && <><Marker position={[vehicle.lat, vehicle.lng]} icon={live ? icons.car : icons.stale} keyboard={false} />
          {!live && <Circle center={[vehicle.lat, vehicle.lng]} radius={150} pathOptions={{ color: '#8a94a8', dashArray: '6 6', fillOpacity: 0.08 }} />}</>}
        <Fit points={pts} />
      </MapContainer>
      {demoHouses.length > 0 && <div className="demo-map-note">{t('Demo pickup points are simulated, not real home locations.')}</div>}
      <p className="sr-only" aria-live="polite">{summary}</p>
    </div>
  );
}
