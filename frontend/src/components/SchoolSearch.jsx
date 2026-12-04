import { useEffect, useId, useState } from 'react';
import { api } from '../api/client';
import { t } from '../i18n';

export default function SchoolSearch({ value, onChange, error, label = t('School'), placeholder = t('Start typing a school name'), className = '' }) {
  const id = useId();
  const [q, setQ] = useState(value?.name ?? ''); const [items, setItems] = useState([]); const [open, setOpen] = useState(false);
  useEffect(() => { if (value) setQ(value.name); }, [value?.id, value?.name]);
  useEffect(() => {
    if (!open || q.trim().length < 1) { setItems([]); return; }
    const h = setTimeout(() => api(`/schools/search?q=${encodeURIComponent(q)}`).then((d) => setItems(d.schools)).catch(() => setItems([])), 200);
    return () => clearTimeout(h);
  }, [q, open]);
  return (
    <div className={`field school-search${className ? ` ${className}` : ''}${error ? ' field--error' : ''}`} style={{ position: 'relative' }}>
      <label htmlFor={id}>{label}</label>
      <input id={id} role="combobox" aria-expanded={open && items.length > 0} aria-controls={`${id}-list`} aria-autocomplete="list" autoComplete="off" value={q} placeholder={placeholder}
        onChange={(e) => { setQ(e.target.value); setOpen(true); onChange(null); }} onFocus={() => setOpen(true)} />
      {open && items.length > 0 && (
        <ul id={`${id}-list`} role="listbox" className="card" style={{ position: 'absolute', top: '100%', left: 0, right: 0, zIndex: 10, listStyle: 'none', margin: 4, padding: 6 }}>
          {items.map((s) => <li key={s.id} role="option" aria-selected={value?.id === s.id}><button type="button" className="item" style={{ width: '100%', textAlign: 'left', border: 0, background: 'none', padding: 12, borderRadius: 12, cursor: 'pointer', font: 'inherit', minHeight: 48 }}
            onClick={() => { onChange(s); setQ(s.name); setOpen(false); }}><strong>{s.name}</strong><div className="mute small">{s.township}{s.is_partner ? ` · ${t('Partner school')}` : ''}</div></button></li>)}
        </ul>
      )}
      {error && <span className="err" role="alert">{error}</span>}
    </div>
  );
}
