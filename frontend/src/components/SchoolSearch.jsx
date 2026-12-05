import { useEffect, useId, useRef, useState } from 'react';
import { api } from '../api/client';
import { t } from '../i18n';

export default function SchoolSearch({ value, onChange, error, label = t('School'), placeholder = t('Start typing a school name'), className = '' }) {
  const id = useId();
  const [q, setQ] = useState(value?.name ?? '');
  const [items, setItems] = useState([]);
  const [open, setOpen] = useState(false);
  const [activeIndex, setActiveIndex] = useState(-1);
  const [loading, setLoading] = useState(false);
  const [searchError, setSearchError] = useState('');
  const requestId = useRef(0);

  useEffect(() => { if (value) setQ(value.name); }, [value?.id, value?.name]);
  useEffect(() => {
    const query = q.trim();
    if (!open || query.length < 1) {
      setItems([]);
      setLoading(false);
      setSearchError('');
      return;
    }

    const currentRequest = ++requestId.current;
    setItems([]);
    setActiveIndex(-1);
    setLoading(true);
    setSearchError('');
    const timer = setTimeout(async () => {
      try {
        const result = await api(`/schools/search?q=${encodeURIComponent(query)}`);
        if (requestId.current === currentRequest) setItems(result.schools ?? []);
      } catch (e) {
        if (requestId.current === currentRequest) {
          setItems([]);
          setSearchError(e.message || t('Could not search schools. Please try again.'));
        }
      } finally {
        if (requestId.current === currentRequest) setLoading(false);
      }
    }, 200);

    return () => {
      clearTimeout(timer);
      if (requestId.current === currentRequest) requestId.current++;
    };
  }, [q, open]);

  const select = (school) => {
    onChange(school);
    setQ(school.name);
    setItems([]);
    setActiveIndex(-1);
    setOpen(false);
  };

  const showResults = open && q.trim().length > 0;
  return (
    <div
      className={`field school-search${className ? ` ${className}` : ''}${error ? ' field--error' : ''}`}
      style={{ position: 'relative' }}
      onBlur={(event) => { if (!event.currentTarget.contains(event.relatedTarget)) setOpen(false); }}
    >
      <label htmlFor={id}>{label}</label>
      <input
        id={id}
        role="combobox"
        aria-expanded={showResults}
        aria-controls={showResults && items.length > 0 ? `${id}-list` : undefined}
        aria-activedescendant={activeIndex >= 0 ? `${id}-option-${items[activeIndex]?.id}` : undefined}
        aria-autocomplete="list"
        autoComplete="off"
        value={q}
        placeholder={placeholder}
        onChange={(event) => {
          setQ(event.target.value);
          setActiveIndex(-1);
          setOpen(true);
          onChange(null);
        }}
        onFocus={() => setOpen(true)}
        onKeyDown={(event) => {
          if (event.key === 'ArrowDown' && items.length) {
            event.preventDefault();
            setActiveIndex((index) => Math.min(index + 1, items.length - 1));
          } else if (event.key === 'ArrowUp' && items.length) {
            event.preventDefault();
            setActiveIndex((index) => Math.max(index - 1, 0));
          } else if (event.key === 'Enter' && activeIndex >= 0 && items[activeIndex]) {
            event.preventDefault();
            select(items[activeIndex]);
          } else if (event.key === 'Escape') {
            setOpen(false);
            setActiveIndex(-1);
          }
        }}
      />
      {showResults && items.length > 0 && (
        <ul id={`${id}-list`} role="listbox" className="card" style={{ position: 'absolute', top: '100%', left: 0, right: 0, zIndex: 10, listStyle: 'none', margin: 4, padding: 6 }}>
          {items.map((school, index) => (
            <li key={school.id} role="presentation">
              <button
                id={`${id}-option-${school.id}`}
                type="button"
                role="option"
                aria-selected={value?.id === school.id}
                tabIndex={-1}
                className="item"
                style={{ width: '100%', textAlign: 'left', border: 0, background: activeIndex === index ? 'rgba(23,32,51,.08)' : 'none', padding: 12, borderRadius: 12, cursor: 'pointer', font: 'inherit', minHeight: 48 }}
                onMouseDown={(event) => event.preventDefault()}
                onMouseEnter={() => setActiveIndex(index)}
                onClick={() => select(school)}
              >
                <strong>{school.name}</strong>
                <div className="mute small">{school.township}{school.is_partner ? ` · ${t('Partner school')}` : ''}</div>
              </button>
            </li>
          ))}
        </ul>
      )}
      {showResults && items.length === 0 && (
        <div className="card small" role={searchError ? 'alert' : 'status'} style={{ position: 'absolute', top: '100%', left: 0, right: 0, zIndex: 10, margin: 4, padding: 12 }}>
          {loading ? t('Searching schools…') : searchError || t('No schools found.')}
        </div>
      )}
      {error && <span className="err" role="alert">{error}</span>}
    </div>
  );
}
