import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import SchoolSearch from '../components/SchoolSearch';
import * as client from '../api/client';

const school = { id: 12, name: 'Yangon Sunrise International School', township: 'Bahan', is_partner: true };

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

describe('SchoolSearch', () => {
  it('searches and selects a school from the results', async () => {
    const api = vi.spyOn(client, 'api').mockResolvedValue({ schools: [school] });
    const onChange = vi.fn();
    render(<SchoolSearch value={null} onChange={onChange} />);

    const input = screen.getByRole('combobox');
    fireEvent.change(input, { target: { value: 'Yangon Sunrise' } });
    fireEvent.click(await screen.findByRole('option', { name: /Yangon Sunrise International School/ }));

    expect(api).toHaveBeenCalledWith('/schools/search?q=Yangon%20Sunrise');
    expect(onChange).toHaveBeenCalledWith(school);
    expect(input.value).toBe(school.name);
    expect(screen.queryByRole('listbox')).toBeNull();
  });

  it('supports selecting the active result with the keyboard', async () => {
    const api = vi.spyOn(client, 'api').mockResolvedValue({ schools: [school] });
    const onChange = vi.fn();
    render(<SchoolSearch value={null} onChange={onChange} />);

    const input = screen.getByRole('combobox');
    fireEvent.change(input, { target: { value: 'Yangon' } });
    await screen.findByRole('option', { name: /Yangon Sunrise International School/ });
    fireEvent.keyDown(input, { key: 'ArrowDown' });
    fireEvent.keyDown(input, { key: 'Enter' });

    expect(onChange).toHaveBeenCalledWith(school);
    expect(input.value).toBe(school.name);
    expect(screen.queryByRole('listbox')).toBeNull();
  });
});
