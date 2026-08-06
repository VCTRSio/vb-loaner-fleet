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
  if (path.startsWith('/assignable-staff'))
    return envelope({ employees: [
      { id: 'e-100', display_name: 'Alice Advisor', title: 'Service Advisor' },
      { id: 'e-200', display_name: 'Bob Tech', title: 'Technician' },
    ] });
  if (path === '/plates')
    return envelope({ plates: [{ id: 'p1', state: 'CA', tag_number: 'LOAN1', display_label: 'CA LOAN1', plate_type: 'dealer', status: 'available', assigned_staff_name: null, registration_expires_at: null }], stats: { total: 1, available: 1, assigned: 0, reserved: 0, retired: 0 } });
  if (path.startsWith('/history/'))
    return envelope({ vehicle: { id: 'v1', vin: 'VIN1', license_plate: 'ABC123', make: 'Honda', model: 'Civic', year: '2023', current_odometer: 5000, fuel_level: 8, cleaning_status: 'clean', status: 'available' }, activeCheckout: null, checkouts: [] });
  return envelope({});
});

// POST is inspected by the checkout tests — resolve the enveloped success shape.
const post = vi.fn(async () => envelope({ id: 'c1', status: 'checked_out' }));

vi.mock('axios', () => {
  const client = { get, post, put: vi.fn(), delete: vi.fn() };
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
  post.mockClear();
});

// ── DOM interaction helpers (React-controlled inputs need the native setter) ─────
const click = (elm: Element) => elm.dispatchEvent(new window.MouseEvent('click', { bubbles: true }));

function typeInto(input: HTMLInputElement, value: string) {
  const setter = Object.getOwnPropertyDescriptor(window.HTMLInputElement.prototype, 'value')!.set!;
  setter.call(input, value);
  input.dispatchEvent(new window.Event('input', { bubbles: true }));
}

function selectValue(sel: HTMLSelectElement, value: string) {
  const setter = Object.getOwnPropertyDescriptor(window.HTMLSelectElement.prototype, 'value')!.set!;
  setter.call(sel, value);
  sel.dispatchEvent(new window.Event('change', { bubbles: true }));
}

async function gotoCheckout(el: HTMLElement) {
  const coBtn = await waitFor(() => Array.from(el.querySelectorAll('button')).find((b) => b.textContent === 'Checkout'));
  click(coBtn as HTMLButtonElement);
  await waitFor(() => el.querySelector('[data-testid="loaner-checkout"]'));
  const sel = (await waitFor(() => el.querySelector('[data-testid="loaner-vehicle-select"]'))) as HTMLSelectElement;
  selectValue(sel, 'v1');
}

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

  it('employee checkout via the staff picker submits employee_id in the /checkout POST', async () => {
    const el = document.createElement('div');
    const cleanup = plugin.mount(el, host as any, { slug: 'vb-loaner-fleet', route: '' });

    await gotoCheckout(el);

    // Switch to the Employee tab, then pick a staff member from the search-select.
    const empTab = Array.from(el.querySelectorAll('button')).find((b) => b.textContent === 'Employee');
    click(empTab as HTMLButtonElement);

    const picker = (await waitFor(() => el.querySelector('[data-testid="loaner-employee-picker-input"]'))) as HTMLInputElement;
    typeInto(picker, 'Alice');
    const opt = await waitFor(() => el.querySelector('[data-testid="loaner-employee-picker-option"]'));
    click(opt!);
    // Let the selection propagate into the Checkout form before submitting.
    await waitFor(() => (picker.value === 'Alice Advisor' ? true : null));

    const submit = Array.from(el.querySelectorAll('button')).find((b) => b.textContent === 'Complete Checkout');
    click(submit as HTMLButtonElement);

    await waitFor(() => (post.mock.calls.length ? true : null));
    const [path, body] = post.mock.calls[0] as [string, any];
    expect(path).toBe('/checkout');
    expect(body.employee_id).toBe('e-100');
    expect(body.employee_name).toBe('Alice Advisor');
    cleanup?.();
  });

  it('customer checkout with the service-advisor picker submits service_advisor_id', async () => {
    const el = document.createElement('div');
    const cleanup = plugin.mount(el, host as any, { slug: 'vb-loaner-fleet', route: '' });

    await gotoCheckout(el);

    const name = (await waitFor(() => el.querySelector('[data-testid="loaner-customer-name"]'))) as HTMLInputElement;
    typeInto(name, 'Jane Customer');

    const advisor = (await waitFor(() => el.querySelector('[data-testid="loaner-advisor-picker-input"]'))) as HTMLInputElement;
    typeInto(advisor, 'Alice');
    const opt = await waitFor(() => el.querySelector('[data-testid="loaner-advisor-picker-option"]'));
    click(opt!);
    // Let the selection propagate into the Checkout form before submitting.
    await waitFor(() => (advisor.value === 'Alice Advisor' ? true : null));

    const submit = Array.from(el.querySelectorAll('button')).find((b) => b.textContent === 'Complete Checkout');
    click(submit as HTMLButtonElement);

    await waitFor(() => (post.mock.calls.length ? true : null));
    const [, body] = post.mock.calls[0] as [string, any];
    expect(body.service_advisor_id).toBe('e-100');
    expect(body.service_advisor_name).toBe('Alice Advisor');
    expect(body.customer_name).toBe('Jane Customer');
    cleanup?.();
  });

  it('customer checkout still submits customer_name and omits unset staff ids (regression)', async () => {
    const el = document.createElement('div');
    const cleanup = plugin.mount(el, host as any, { slug: 'vb-loaner-fleet', route: '' });

    await gotoCheckout(el);

    const name = (await waitFor(() => el.querySelector('[data-testid="loaner-customer-name"]'))) as HTMLInputElement;
    typeInto(name, 'Solo Customer');

    const submit = Array.from(el.querySelectorAll('button')).find((b) => b.textContent === 'Complete Checkout');
    click(submit as HTMLButtonElement);

    await waitFor(() => (post.mock.calls.length ? true : null));
    const [path, body] = post.mock.calls[0] as [string, any];
    expect(path).toBe('/checkout');
    expect(body.customer_name).toBe('Solo Customer');
    // Never send empty-string uuids — the server validates nullable|uuid.
    expect('employee_id' in body).toBe(false);
    expect('service_advisor_id' in body).toBe(false);
    cleanup?.();
  });

  it('switching checkout_type clears the hidden branch id so no stale id is POSTed', async () => {
    const el = document.createElement('div');
    const cleanup = plugin.mount(el, host as any, { slug: 'vb-loaner-fleet', route: '' });

    await gotoCheckout(el);

    // Pick an employee (captures employee_id = e-100), then switch to the Customer tab.
    const empTab = Array.from(el.querySelectorAll('button')).find((b) => b.textContent === 'Employee');
    click(empTab as HTMLButtonElement);
    const picker = (await waitFor(() => el.querySelector('[data-testid="loaner-employee-picker-input"]'))) as HTMLInputElement;
    typeInto(picker, 'Alice');
    const opt = await waitFor(() => el.querySelector('[data-testid="loaner-employee-picker-option"]'));
    click(opt!);
    await waitFor(() => (picker.value === 'Alice Advisor' ? true : null));

    const custTab = Array.from(el.querySelectorAll('button')).find((b) => b.textContent === 'Customer');
    click(custTab as HTMLButtonElement);

    const name = (await waitFor(() => el.querySelector('[data-testid="loaner-customer-name"]'))) as HTMLInputElement;
    typeInto(name, 'Jane Customer');

    const submit = Array.from(el.querySelectorAll('button')).find((b) => b.textContent === 'Complete Checkout');
    click(submit as HTMLButtonElement);

    await waitFor(() => (post.mock.calls.length ? true : null));
    const [, body] = post.mock.calls[0] as [string, any];
    expect(body.customer_name).toBe('Jane Customer');
    // The employee_id captured before the toggle must not ride along on the customer row.
    expect('employee_id' in body).toBe(false);
    expect(body.employee_name).toBe('');
    cleanup?.();
  });
});
