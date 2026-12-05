import { useEffect, useState } from 'react';
import { api } from '../api/client';
import { Button, useToast } from './ui';
import { t } from '../i18n';

export default function HomeLocationPicker({ home, onSaved }) {
  const toast = useToast();
  const [query, setQuery] = useState(''); const [results, setResults] = useState([]); const [selected, setSelected] = useState(null);
  const [method, setMethod] = useState('search');
  const [searching, setSearching] = useState(false); const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState('');

  useEffect(() => {
    if (home?.lat != null && home?.lng != null) {
      const point = { lat: Number(home.lat), lng: Number(home.lng), label: t('Saved home location') };
      setSelected(point);
    }
  }, [home?.lat, home?.lng]);

  useEffect(() => {
    const onPicked = (event) => {
      const point = event.detail;
      if (!point || !Number.isFinite(Number(point.lat)) || !Number.isFinite(Number(point.lng))) return;
      setSelected({ lat: Number(point.lat), lng: Number(point.lng), label: t('Pinned map location') });
      setMessage(t('Map point selected. Save to use it as your private home location.'));
    };
    window.addEventListener('ridebuddy:home-map-picked', onPicked);
    return () => window.removeEventListener('ridebuddy:home-map-picked', onPicked);
  }, []);

  useEffect(() => () => window.dispatchEvent(new CustomEvent('ridebuddy:home-map-mode', { detail: false })), []);

  const search = async (event) => {
    event.preventDefault(); const text = query.trim(); if (!text) return;
    setSearching(true); setMessage('');
    try {
      const data = await api(`/locations/search?q=${encodeURIComponent(text)}`);
      setResults(data.locations ?? []);
      if (!data.locations?.length) setMessage(t('No locations found. Try another search, or click the map to choose a point.'));
    } catch (error) { setResults([]); setMessage(error.message); }
    finally { setSearching(false); }
  };

  const chooseResult = (place) => {
    const point = { lat: Number(place.lat), lng: Number(place.lng), label: `${place.name}, ${place.area}` };
    setSelected(point); setQuery(point.label); setResults([]); setMessage(t('Search result selected. You can save it or choose a point on the background map.'));
  };

  const useCurrentLocation = () => {
    if (!navigator.geolocation) { setMessage(t('Location is not available in this browser.')); return; }
    navigator.geolocation.getCurrentPosition((position) => {
      const point = { lat: position.coords.latitude, lng: position.coords.longitude, label: t('Current location') };
      setSelected(point); setMessage('');
    }, () => setMessage(t('Allow location access, or click the map to choose a point.')), { enableHighAccuracy: true });
  };

  const save = async () => {
    if (!selected) return;
    setSaving(true); setMessage('');
    try {
      await api('/me/home', { method: 'PUT', body: { lat: selected.lat, lng: selected.lng } });
      window.dispatchEvent(new CustomEvent('ridebuddy:home-map-mode', { detail: false }));
      toast(t('Home location saved privately.')); onSaved?.();
    } catch (error) { setMessage(error.message); }
    finally { setSaving(false); }
  };

  return (
    <div className="home-picker">
      <div className="home-picker__methods" role="group" aria-label={t('Choose how to set your home location')}>
        <button type="button" aria-pressed={method === 'search'} onClick={() => { setMethod('search'); setMessage(''); window.dispatchEvent(new CustomEvent('ridebuddy:home-map-mode', { detail: false })); }}>{t('Search by text')}</button>
        <button type="button" aria-pressed={method === 'map'} onClick={() => { setMethod('map'); setMessage(t('Click the background map to place your home pin. Minimize this panel if it covers the area you want.')); window.dispatchEvent(new CustomEvent('ridebuddy:home-map-mode', { detail: true })); }}>{t('Choose on background map')}</button>
      </div>
      {method === 'search' && <>
        <form className="home-picker__search" onSubmit={search}>
          <input aria-label={t('Search a school, township, or map place')} value={query} onChange={(event) => { setQuery(event.target.value); setResults([]); setMessage(''); }} placeholder={t('Search a school, township, or map place')} />
          <Button type="submit" size="sm" loading={searching}>{t('Search')}</Button>
        </form>
        {results.length > 0 && <ul className="home-picker__results" role="listbox">{results.map((place) => <li key={place.id}>
          <button type="button" onClick={() => chooseResult(place)}><strong>{place.name}</strong><span>{place.area}</span></button>
        </li>)}</ul>}
      </>}
      {message && <p className="home-picker__message" role="status">{message}</p>}
      {method === 'search' && <p className="mute small">{t('Search for a school, township, or named map point, or choose the background map option to place a precise pin.')}</p>}
      <div className="row row--between home-picker__actions">
        <span className="small mute">{selected ? `${selected.lat.toFixed(5)}, ${selected.lng.toFixed(5)}` : t('No location selected')}</span>
        <div className="row"><Button variant="ghost" onClick={useCurrentLocation}>{t('Use my location')}</Button><Button disabled={!selected} loading={saving} onClick={save}>{t('Save home location')}</Button></div>
      </div>
    </div>
  );
}
