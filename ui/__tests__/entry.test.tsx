// @vitest-environment jsdom
import { describe, it, expect, vi, beforeEach } from 'vitest';
import * as React from 'react';
import * as ReactDOMClient from 'react-dom/client';

// The vendored kit builds its client with axios.create() and reads the {traceId,data,status}
// envelope off response.data. Mock axios so createApiClient('/api/v1/loaner-fleet') returns a
// stub whose .get resolves enveloped payloads — no real network, session shape preserved.
const envelope = (data: unknown) => ({ data: { traceId: 't-1', status: 'success', data } });

const get = vi.fn(async (path: string) => {
  if (path.startsWith('/fleet'))
    return envelope({
      vehicles: [
        { id: 'v1', vin: 'VIN1', license_plate: 'ABC123', make: 'Honda', model: 'Civic', year: '2023', color: 'Blue', current_odometer: 5000, fuel_level: 8, cleaning_status: 'clean', loaner_bay: 'A1', status: 'available' },
      ],
      stats: { total: 1, available: 1, checkedOut: 0, maintenance: 0, flagged: 0, overdueCheckouts: 0 },
      filters: { status: 'all' },
    });
  if (path === '/checkout-options')
    return envelope({ vehicles: [{ id: 'v1', license_plate: 'ABC123', make: 'Honda', model: 'Civic', year: '2023', current_odometer: 5000, fuel_level: 8 }], plates: [], defaultMileageLimit: 100 });
  if (path === '/plates')
    return envelope({ plates: [{ id: 'p1', state: 'CA', tag_number: 'LOAN1', display_label: 'CA LOAN1', plate_type: 'dealer', status: 'available', assigned_staff_name: null, registration_expires_at: null }], stats: { total: 1, available: 1, assigned: 0, reserved: 0, retired: 0 } });
  if (path.startsWith('/history/'))
    return envelope({ vehicle: { id: 'v1', vin: 'VIN1', license_plate: 'ABC123', make: 'Honda', model: 'Civic', year: '2023', current_odometer: 5000, fuel_level: 8, cleaning_status: 'clean', status: 'available' }, activeCheckout: null, checkouts: [] });
  return envelope({});
});

vi.mock('axios', () => {
  const client = { get, post: vi.fn(), put: vi.fn(), delete: vi.fn() };
  return { default: { create: () => client } };
});

// Import AFTER the mock is registered so the vendored kit picks up the stub.
const plugin = (await import('../entry')).default;

const host = {
  React,
  ReactDOM: ReactDOMClient,
  ui: {
    Card: ({ children }: any) => React.createElement('div', null, children),
    CardHeader: ({ children }: any) => React.createElement('div', null, children),
    CardContent: ({ children }: any) => React.createElement('div', null, children),
    CardTitle: ({ children }: any) => React.createElement('div', null, children),
    Badge: ({ children }: any) => React.createElement('span', null, children),
    Button: ({ children, onClick, disabled }: any) => React.createElement('button', { onClick, disabled }, children),
  },
};

const flush = () => new Promise((r) => setTimeout(r, 0));

async function waitFor<T>(check: () => T | null | undefined, tries = 50): Promise<T> {
  for (let i = 0; i < tries; i++) {
    const v = check();
    if (v) return v;
    await flush();
  }
  throw new Error('waitFor: condition never met');
}

beforeEach(() => {
  get.mockClear();
});

describe('loaner-fleet esm entry', () => {
  it('exports a mount function that renders and returns cleanup', async () => {
    const el = document.createElement('div');
    expect(typeof plugin.mount).toBe('function');
    const cleanup = plugin.mount(el, host as any, { slug: 'vb-loaner-fleet', route: '' });
    await flush();
    expect(typeof cleanup).toBe('function');
    cleanup?.();
  });

  it('renders the fleet view with stats + a vehicle card from /fleet', async () => {
    const el = document.createElement('div');
    const cleanup = plugin.mount(el, host as any, { slug: 'vb-loaner-fleet', route: '' });

    await waitFor(() => (el.textContent?.includes('Loaner Fleet') ? true : null));
    expect(el.querySelector('[data-testid="loaner-fleet"]')).not.toBeNull();
    await waitFor(() => (el.textContent?.includes('ABC123') ? true : null));
    expect(el.textContent).toContain('ABC123');
    expect(el.textContent).toContain('Honda Civic');
    cleanup?.();
  });

  it('navigates to the Plates view and renders a plate row', async () => {
    const el = document.createElement('div');
    const cleanup = plugin.mount(el, host as any, { slug: 'vb-loaner-fleet', route: '' });

    const btn = await waitFor(() => Array.from(el.querySelectorAll('button')).find((b) => b.textContent === 'Plates'));
    (btn as HTMLButtonElement).dispatchEvent(new window.MouseEvent('click', { bubbles: true }));

    await waitFor(() => el.querySelector('[data-testid="loaner-plate-row"]'));
    expect(el.querySelector('[data-testid="loaner-plates"]')).not.toBeNull();
    expect(el.textContent).toContain('CA LOAN1');
    cleanup?.();
  });

  it('cleanup unmounts the tree', async () => {
    const el = document.createElement('div');
    const cleanup = plugin.mount(el, host as any, { slug: 'vb-loaner-fleet', route: '' });
    await waitFor(() => (el.textContent?.includes('Loaner Fleet') ? true : null));
    cleanup?.();
    await flush();
    expect(el.textContent).toBe('');
  });
});
