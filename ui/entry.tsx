// ESM single-bundle UI for the extracted vb-loaner-fleet plugin.
//
// Runtime model: React / ReactDOM / the host UI kit are injected via `host` at mount —
// this file NEVER `import`s react. The only things bundled into dist/entry.js are this
// code, the vendored @vctrs/plugin-ui client kit, and axios (pulled in by the kit).
// All chrome (DashboardLayout / PageContainer / Head) is dropped; the host provides it.
//
// Data layer: the vendored kit at ./plugin-ui/client.ts. `apiGet` unwraps the canonical
// {traceId,data,status} envelope; mutations use the axios instance directly so axios
// auto-attaches X-XSRF-TOKEN from the session cookie. The four retired Inertia pages
// (Loaner/{Index,Checkout,History,Plates}) are internal views here.
import { apiGet, createApiClient, ApiClientError } from './plugin-ui/client';

type Host = {
  React: typeof import('react');
  ReactDOM: typeof import('react-dom/client');
  ui: Record<string, any>;
};

type PluginModule = {
  mount(el: HTMLElement, host: Host, props: any): (() => void) | void;
};

// Internal navigation state (no URL router — component state only).
type View =
  | { name: 'fleet' }
  | { name: 'checkout' }
  | { name: 'history'; id: string }
  | { name: 'plates' };

// One session-cookie-authed client for the whole plugin surface.
const api = createApiClient('/api/v1/loaner-fleet');

const FUEL_LABELS = ['Empty', '1/8', '1/4', '3/8', '1/2', '5/8', '3/4', '7/8', 'Full'];
const fuel = (v: number | null | undefined): string => (v == null ? '—' : (FUEL_LABELS[v] ?? String(v)));

function statusVariant(s: string): string {
  if (s === 'available') return 'default';
  if (s === 'checked_out') return 'secondary';
  if (s === 'flagged' || s === 'overdue') return 'destructive';
  return 'outline';
}

function plateStatusVariant(s: string): string {
  if (s === 'available') return 'default';
  if (s === 'assigned_to_staff') return 'secondary';
  return 'outline';
}

function titleize(v: string): string {
  return (v ?? '').replace(/_/g, ' ');
}

function fmtDate(v?: string | null): string {
  if (!v) return '—';
  const d = new Date(v);
  return Number.isNaN(d.getTime()) ? '—' : d.toLocaleDateString();
}

function fmtDateTime(v?: string | null): string {
  if (!v) return '—';
  const d = new Date(v);
  return Number.isNaN(d.getTime()) ? '—' : d.toLocaleString();
}

const plugin: PluginModule = {
  mount(el, host, _props) {
    const R = host.React;
    const { Card, CardHeader, CardContent, CardTitle, Badge, Button } = host.ui;
    const root = host.ReactDOM.createRoot(el);

    // ── Inline SVG icons (self-bundled; no icon package) ─────────────────────────
    function IconTruck() {
      return R.createElement(
        'svg',
        { width: 20, height: 20, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 2, strokeLinecap: 'round', strokeLinejoin: 'round' },
        R.createElement('path', { d: 'M10 17h4V5H2v12h3' }),
        R.createElement('path', { d: 'M20 17h2v-3.34a4 4 0 0 0-1.17-2.83L19 9h-5v8h1' }),
        R.createElement('circle', { cx: 7.5, cy: 17.5, r: 2.5 }),
        R.createElement('circle', { cx: 17.5, cy: 17.5, r: 2.5 }),
      );
    }

    function IconArrowLeft() {
      return R.createElement(
        'svg',
        { width: 16, height: 16, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 2, strokeLinecap: 'round', strokeLinejoin: 'round' },
        R.createElement('path', { d: 'M19 12H5M12 19l-7-7 7-7' }),
      );
    }

    // ── Tiny query hook: apiGet over host.React ──────────────────────────────────
    function useQuery<T>(path: string | null, deps: any[] = []) {
      const [data, setData] = R.useState<T | null>(null);
      const [error, setError] = R.useState<string | null>(null);
      const [loading, setLoading] = R.useState<boolean>(path !== null);

      R.useEffect(() => {
        if (path === null) {
          setLoading(false);
          return;
        }
        let alive = true;
        setLoading(true);
        apiGet<T>(path, api)
          .then((d) => {
            if (alive) {
              setData(d);
              setError(null);
            }
          })
          .catch((e) => alive && setError(e instanceof ApiClientError ? e.message : String(e)))
          .finally(() => alive && setLoading(false));
        return () => {
          alive = false;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
      }, [path, ...deps]);

      return { data, error, loading };
    }

    // ── Shared presentational bits ───────────────────────────────────────────────
    function PageHeader({ title, description, actions }: { title: string; description?: string; actions?: any }) {
      return R.createElement(
        'div',
        { style: { display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 16, flexWrap: 'wrap' } },
        R.createElement(
          'div',
          null,
          R.createElement(
            'div',
            { style: { display: 'flex', alignItems: 'center', gap: 8 } },
            R.createElement(IconTruck, null),
            R.createElement('h1', { style: { fontSize: 24, fontWeight: 600, letterSpacing: '-0.01em' } }, title),
          ),
          description && R.createElement('p', { style: { fontSize: 14, opacity: 0.7, marginTop: 4 } }, description),
        ),
        actions && R.createElement('div', { style: { display: 'flex', gap: 8, flexWrap: 'wrap' } }, actions),
      );
    }

    function ErrorBanner({ error }: { error: string | null }) {
      if (!error) return null;
      return R.createElement('div', { 'data-testid': 'loaner-error', style: { color: 'crimson', fontSize: 14, padding: '8px 0' } }, error);
    }

    function Loading() {
      return R.createElement('div', { style: { padding: 32, textAlign: 'center', fontSize: 14, opacity: 0.7 } }, 'Loading…');
    }

    function Empty({ text }: { text: string }) {
      return R.createElement('div', { style: { padding: 32, textAlign: 'center', fontSize: 14, opacity: 0.7 } }, text);
    }

    function NavButton({ label, onClick }: { label: string; onClick: () => void }) {
      return R.createElement(Button, { variant: 'outline', size: 'sm', onClick }, label);
    }

    function StatCards({ cards }: { cards: [string, any][] }) {
      return R.createElement(
        'div',
        { style: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit,minmax(160px,1fr))', gap: 12 } },
        cards.map(([label, value]) =>
          R.createElement(
            Card,
            { key: label },
            R.createElement(CardHeader, null, R.createElement(CardTitle, { style: { fontSize: 14, fontWeight: 500, opacity: 0.7 } }, label)),
            R.createElement(CardContent, null, R.createElement('div', { style: { fontSize: 24, fontWeight: 700 } }, String(value ?? 0))),
          ),
        ),
      );
    }

    function Field({ label, value }: { label: string; value: any }) {
      return R.createElement(
        'div',
        { style: { display: 'flex', justifyContent: 'space-between', gap: 16, padding: '6px 0', borderBottom: '1px solid rgba(128,128,128,0.15)', fontSize: 14 } },
        R.createElement('span', { style: { opacity: 0.6 } }, label),
        R.createElement('span', { style: { fontWeight: 500, textAlign: 'right' } }, value ?? '—'),
      );
    }

    function TextInput({ value, onChange, ...rest }: any) {
      return R.createElement('input', {
        value,
        onChange: (e: any) => onChange(e.target.value),
        style: { padding: '8px 10px', border: '1px solid rgba(128,128,128,0.4)', borderRadius: 6, fontSize: 14, width: '100%' },
        ...rest,
      });
    }

    // ── Staff search-select (GET /assignable-staff) ──────────────────────────────
    // Additive canonical-id picker: still a free-text field (name always submitted),
    // but selecting a match from the live staff list also captures the employee UUID.
    // `name` is the display value (form._name); `onSelect(id, name)` writes BOTH the
    // submitted `_id` and the display `_name`. Typing clears the id (free-text keeps
    // working); picking a row sets it. PII-free — StaffDirectory returns SAFE_FIELDS.
    function StaffPicker({ name, onSelect, testid }: { name: string; onSelect: (id: string, name: string) => void; testid: string }) {
      const [query, setQuery] = R.useState('');
      const [results, setResults] = R.useState<any[]>([]);
      const [open, setOpen] = R.useState(false);

      R.useEffect(() => {
        if (!open) return;
        let alive = true;
        const q = query.trim();
        const path = '/assignable-staff' + (q ? '?search=' + encodeURIComponent(q) : '');
        apiGet<{ employees: any[] }>(path, api)
          .then((d) => alive && setResults(Array.isArray(d?.employees) ? d.employees : []))
          .catch(() => alive && setResults([]));
        return () => {
          alive = false;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
      }, [query, open]);

      return R.createElement(
        'div',
        { style: { position: 'relative' } },
        R.createElement(TextInput, {
          value: name ?? '',
          onChange: (v: string) => {
            onSelect('', v);
            setQuery(v);
            setOpen(true);
          },
          onFocus: () => setOpen(true),
          placeholder: 'Search staff by name…',
          'data-testid': testid + '-input',
        }),
        open &&
          results.length > 0 &&
          R.createElement(
            'div',
            {
              'data-testid': testid + '-options',
              style: { position: 'absolute', top: '100%', left: 0, right: 0, zIndex: 20, background: 'var(--background,#fff)', border: '1px solid rgba(128,128,128,0.4)', borderRadius: 6, marginTop: 4, maxHeight: 220, overflowY: 'auto', boxShadow: '0 4px 12px rgba(0,0,0,0.12)' },
            },
            results.map((emp: any) =>
              R.createElement(
                'button',
                {
                  key: emp.id,
                  type: 'button',
                  'data-testid': testid + '-option',
                  onClick: () => {
                    onSelect(emp.id, emp.display_name ?? '');
                    setQuery('');
                    setOpen(false);
                  },
                  style: { display: 'block', width: '100%', textAlign: 'left', padding: '8px 10px', border: 'none', background: 'transparent', cursor: 'pointer', fontSize: 14 },
                },
                emp.display_name ?? emp.id,
              ),
            ),
          ),
      );
    }

    // ── Fleet (GET /fleet) — was Loaner/Index ────────────────────────────────────
    const TABS: [string, string][] = [
      ['all', 'All'], ['available', 'Available'], ['checked_out', 'Checked Out'], ['maintenance', 'Maintenance'], ['flagged', 'Flagged'],
    ];

    function Fleet({ nav }: { nav: (v: View) => void }) {
      const [status, setStatus] = R.useState('all');
      const path = status === 'all' ? '/fleet' : '/fleet?status=' + encodeURIComponent(status);
      const { data, error, loading } = useQuery<{ vehicles: any[]; stats: any }>(path, [status]);
      const vehicles = data?.vehicles ?? [];
      const stats = data?.stats ?? {};

      return R.createElement(
        'div',
        { 'data-testid': 'loaner-fleet', style: { display: 'grid', gap: 16 } },
        R.createElement(PageHeader, {
          title: 'Loaner Fleet',
          description: 'Manage your service loaner and courtesy vehicle fleet — checkout, check-in, mileage, and compliance.',
          actions: [
            R.createElement(NavButton, { key: 'pl', label: 'Plates', onClick: () => nav({ name: 'plates' }) }),
            R.createElement(Button, { key: 'co', size: 'sm', onClick: () => nav({ name: 'checkout' }) }, 'Checkout'),
          ],
        }),
        R.createElement(ErrorBanner, { error }),
        R.createElement(StatCards, {
          cards: [
            ['Available', stats.available],
            ['Checked Out', stats.checkedOut],
            ['Maintenance', stats.maintenance],
            ['Flagged / Overdue', (stats.flagged ?? 0) + (stats.overdueCheckouts ?? 0)],
          ],
        }),
        R.createElement(
          'div',
          { style: { display: 'flex', flexWrap: 'wrap', gap: 8 } },
          TABS.map(([value, label]) =>
            R.createElement(
              Button,
              { key: value, size: 'sm', variant: status === value ? 'default' : 'outline', onClick: () => setStatus(value) },
              label + (value === 'all' ? ` (${stats.total ?? 0})` : ''),
            ),
          ),
        ),
        loading
          ? R.createElement(Loading, null)
          : vehicles.length === 0
            ? R.createElement(Card, null, R.createElement(CardContent, null, R.createElement(Empty, { text: 'No vehicles in fleet. Register your first loaner vehicle to get started.' })))
            : R.createElement(
                'div',
                { style: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit,minmax(240px,1fr))', gap: 12 } },
                vehicles.map((v: any) =>
                  R.createElement(
                    Card,
                    { key: v.id, 'data-testid': 'loaner-vehicle-card' },
                    R.createElement(
                      CardHeader,
                      null,
                      R.createElement(
                        'div',
                        { style: { display: 'flex', alignItems: 'flex-start', justifyContent: 'space-between', gap: 8 } },
                        R.createElement(CardTitle, { style: { fontSize: 16 } }, v.license_plate ?? 'No plate attached'),
                        R.createElement(Badge, { variant: statusVariant(v.status), style: { textTransform: 'capitalize' } }, titleize(v.status)),
                      ),
                      R.createElement('p', { style: { fontSize: 13, opacity: 0.7, marginTop: 4 } }, `${v.year} ${v.make} ${v.model}${v.color ? ' · ' + v.color : ''}`),
                    ),
                    R.createElement(
                      CardContent,
                      { style: { display: 'grid', gap: 4, fontSize: 14 } },
                      v.loaner_bay && R.createElement('p', { style: { opacity: 0.7 } }, 'Bay: ' + v.loaner_bay),
                      R.createElement('p', null, `${Number(v.current_odometer ?? 0).toLocaleString()} mi`),
                      R.createElement('p', { style: { opacity: 0.7 } }, 'Fuel: ' + fuel(v.fuel_level)),
                      R.createElement('p', { style: { textTransform: 'capitalize' } }, titleize(v.cleaning_status)),
                      R.createElement(
                        'div',
                        { style: { display: 'flex', gap: 8, paddingTop: 8 } },
                        R.createElement(Button, { variant: 'outline', size: 'sm', onClick: () => nav({ name: 'history', id: v.id }) }, 'History'),
                        v.status === 'available' && R.createElement(Button, { size: 'sm', onClick: () => nav({ name: 'checkout' }) }, 'Checkout'),
                      ),
                    ),
                  ),
                ),
              ),
      );
    }

    // ── Checkout (GET /checkout-options, POST /checkout) — was Loaner/Checkout ────
    function Checkout({ nav }: { nav: (v: View) => void }) {
      const { data, error, loading } = useQuery<{ vehicles: any[]; plates: any[]; defaultMileageLimit: number }>('/checkout-options');
      const vehicles = data?.vehicles ?? [];
      const plates = data?.plates ?? [];

      const [form, setForm] = R.useState<any>({
        vehicle_id: '', license_plate_id: '', checkout_type: 'customer',
        customer_name: '', customer_phone: '', customer_email: '', employee_name: '',
        employee_id: '', service_advisor_name: '', service_advisor_id: '',
        ro_number: '', odometer_out: 0, fuel_level_out: 8,
        expected_return_at: '', daily_mileage_limit: 100, notes: '',
      });
      const [submitting, setSubmitting] = R.useState(false);
      const [formError, setFormError] = R.useState<string | null>(null);

      R.useEffect(() => {
        if (data) setForm((f: any) => ({ ...f, daily_mileage_limit: data.defaultMileageLimit ?? 100 }));
      }, [data]);

      const set = (k: string, v: any) => setForm((f: any) => ({ ...f, [k]: v }));

      const selectVehicle = (id: string) => {
        const v = vehicles.find((x: any) => x.id === id);
        setForm((f: any) => ({ ...f, vehicle_id: id, odometer_out: v?.current_odometer ?? 0, fuel_level_out: v?.fuel_level ?? 8 }));
      };

      // Switching checkout_type clears the now-hidden branch's id/name fields so a
      // stale UUID captured under one type can never be POSTed on the other type's row
      // (submit only strips *empty* ids, so a lingering non-empty id would otherwise leak).
      const setCheckoutType = (t: string) =>
        setForm((f: any) =>
          t === 'customer'
            ? { ...f, checkout_type: t, employee_id: '', employee_name: '' }
            : { ...f, checkout_type: t, service_advisor_id: '', service_advisor_name: '', customer_name: '', customer_phone: '', customer_email: '', ro_number: '' },
        );

      function submit() {
        if (!form.vehicle_id || submitting) return;
        setSubmitting(true);
        setFormError(null);
        const payload: any = { ...form, license_plate_id: form.license_plate_id || null };
        // Canonical staff UUIDs are additive: send them only when a match was picked.
        // The server validates them nullable|uuid, so an empty string must be omitted.
        if (!payload.employee_id) delete payload.employee_id;
        if (!payload.service_advisor_id) delete payload.service_advisor_id;
        api
          .post('/checkout', payload)
          .then(() => nav({ name: 'fleet' }))
          .catch((e: any) => setFormError(e?.response?.data?.error ?? String(e)))
          .finally(() => setSubmitting(false));
      }

      return R.createElement(
        'div',
        { 'data-testid': 'loaner-checkout', style: { display: 'grid', gap: 16, maxWidth: 640 } },
        R.createElement(
          Button,
          { variant: 'ghost', size: 'sm', onClick: () => nav({ name: 'fleet' }), style: { width: 'fit-content', display: 'inline-flex', alignItems: 'center', gap: 8 } },
          R.createElement(IconArrowLeft, null),
          'Back to Fleet',
        ),
        R.createElement(PageHeader, { title: 'Loaner Checkout', description: 'Check out a loaner vehicle to a customer or employee.' }),
        R.createElement(ErrorBanner, { error }),
        formError && R.createElement('div', { style: { color: 'crimson', fontSize: 14 } }, formError),
        loading
          ? R.createElement(Loading, null)
          : R.createElement(
              Card,
              null,
              R.createElement(CardHeader, null, R.createElement(CardTitle, { style: { fontSize: 16 } }, 'Vehicle & Driver')),
              R.createElement(
                CardContent,
                { style: { display: 'grid', gap: 12 } },
                R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Available Vehicle *'),
                R.createElement(
                  'select',
                  { value: form.vehicle_id, onChange: (e: any) => selectVehicle(e.target.value), 'data-testid': 'loaner-vehicle-select', style: { padding: '8px 10px', borderRadius: 6, border: '1px solid rgba(128,128,128,0.4)', fontSize: 14 } },
                  R.createElement('option', { value: '' }, 'Select a vehicle…'),
                  vehicles.map((v: any) => R.createElement('option', { key: v.id, value: v.id }, `${v.license_plate ?? 'No plate'} — ${v.year} ${v.make} ${v.model}`)),
                ),
                R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'License Plate'),
                R.createElement(
                  'select',
                  { value: form.license_plate_id, onChange: (e: any) => set('license_plate_id', e.target.value), style: { padding: '8px 10px', borderRadius: 6, border: '1px solid rgba(128,128,128,0.4)', fontSize: 14 } },
                  R.createElement('option', { value: '' }, 'No plate'),
                  plates.map((p: any) => R.createElement('option', { key: p.id, value: p.id }, p.display_label ?? `${p.state} ${p.tag_number}`)),
                ),
                R.createElement(
                  'div',
                  { style: { display: 'flex', gap: 8 } },
                  R.createElement(Button, { variant: form.checkout_type === 'customer' ? 'default' : 'outline', size: 'sm', onClick: () => setCheckoutType('customer') }, 'Customer'),
                  R.createElement(Button, { variant: form.checkout_type === 'employee' ? 'default' : 'outline', size: 'sm', onClick: () => setCheckoutType('employee') }, 'Employee'),
                ),
                form.checkout_type === 'customer'
                  ? R.createElement(
                      R.Fragment,
                      null,
                      R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Customer Name *'),
                      R.createElement(TextInput, { value: form.customer_name, onChange: (v: string) => set('customer_name', v), 'data-testid': 'loaner-customer-name' }),
                      R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Phone'),
                      R.createElement(TextInput, { value: form.customer_phone, onChange: (v: string) => set('customer_phone', v) }),
                      R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'RO Number'),
                      R.createElement(TextInput, { value: form.ro_number, onChange: (v: string) => set('ro_number', v) }),
                      R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Service Advisor'),
                      R.createElement(StaffPicker, {
                        name: form.service_advisor_name,
                        onSelect: (id: string, nm: string) => setForm((f: any) => ({ ...f, service_advisor_id: id, service_advisor_name: nm })),
                        testid: 'loaner-advisor-picker',
                      }),
                    )
                  : R.createElement(
                      R.Fragment,
                      null,
                      R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Employee Name *'),
                      R.createElement(StaffPicker, {
                        name: form.employee_name,
                        onSelect: (id: string, nm: string) => setForm((f: any) => ({ ...f, employee_id: id, employee_name: nm })),
                        testid: 'loaner-employee-picker',
                      }),
                    ),
                R.createElement(
                  'div',
                  { style: { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12 } },
                  R.createElement(
                    'div',
                    null,
                    R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Odometer Out *'),
                    R.createElement(TextInput, { type: 'number', min: 0, value: form.odometer_out, onChange: (v: string) => set('odometer_out', Number(v)) }),
                  ),
                  R.createElement(
                    'div',
                    null,
                    R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Fuel Level *'),
                    R.createElement(
                      'select',
                      { value: String(form.fuel_level_out), onChange: (e: any) => set('fuel_level_out', Number(e.target.value)), style: { padding: '8px 10px', borderRadius: 6, border: '1px solid rgba(128,128,128,0.4)', fontSize: 14, width: '100%' } },
                      FUEL_LABELS.map((label, i) => R.createElement('option', { key: i, value: String(i) }, label)),
                    ),
                  ),
                ),
                R.createElement(
                  'div',
                  { style: { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12 } },
                  R.createElement(
                    'div',
                    null,
                    R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Expected Return'),
                    R.createElement(TextInput, { type: 'datetime-local', value: form.expected_return_at, onChange: (v: string) => set('expected_return_at', v) }),
                  ),
                  R.createElement(
                    'div',
                    null,
                    R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Daily Mileage Limit'),
                    R.createElement(TextInput, { type: 'number', min: 1, value: form.daily_mileage_limit, onChange: (v: string) => set('daily_mileage_limit', Number(v)) }),
                  ),
                ),
                R.createElement(
                  'div',
                  { style: { display: 'flex', justifyContent: 'flex-end', gap: 8, paddingTop: 8 } },
                  R.createElement(Button, { variant: 'outline', size: 'sm', onClick: () => nav({ name: 'fleet' }) }, 'Cancel'),
                  R.createElement(Button, { size: 'sm', disabled: submitting || !form.vehicle_id, onClick: submit }, submitting ? 'Checking out…' : 'Complete Checkout'),
                ),
              ),
            ),
      );
    }

    // ── History (GET /history/{id}, POST /checkin) — was Loaner/History ──────────
    function History({ id, nav }: { id: string; nav: (v: View) => void }) {
      const [reload, setReload] = R.useState(0);
      const { data, error, loading } = useQuery<{ vehicle: any; activeCheckout: any; checkouts: any[] }>('/history/' + id, [reload]);
      const vehicle = data?.vehicle;
      const active = data?.activeCheckout;
      const checkouts = data?.checkouts ?? [];

      const [ci, setCi] = R.useState<any>({ odometer_in: 0, fuel_level_in: 8, cleaning_status_in: 'clean' });
      const [busy, setBusy] = R.useState(false);
      const [ciError, setCiError] = R.useState<string | null>(null);

      function checkin() {
        if (!active || busy) return;
        setBusy(true);
        setCiError(null);
        api
          .post('/checkin', { checkout_id: active.id, odometer_in: Number(ci.odometer_in), fuel_level_in: Number(ci.fuel_level_in), cleaning_status_in: ci.cleaning_status_in })
          .then(() => setReload((n) => n + 1))
          .catch((e: any) => setCiError(e?.response?.data?.error ?? String(e)))
          .finally(() => setBusy(false));
      }

      return R.createElement(
        'div',
        { 'data-testid': 'loaner-history', style: { display: 'grid', gap: 16 } },
        R.createElement(
          Button,
          { variant: 'ghost', size: 'sm', onClick: () => nav({ name: 'fleet' }), style: { width: 'fit-content', display: 'inline-flex', alignItems: 'center', gap: 8 } },
          R.createElement(IconArrowLeft, null),
          'Back to Fleet',
        ),
        R.createElement(ErrorBanner, { error }),
        loading
          ? R.createElement(Loading, null)
          : vehicle &&
              R.createElement(
                R.Fragment,
                null,
                R.createElement(PageHeader, {
                  title: vehicle.license_plate ?? 'No plate attached',
                  description: `${vehicle.year} ${vehicle.make} ${vehicle.model}${vehicle.color ? ' · ' + vehicle.color : ''}`,
                  actions: [R.createElement(Badge, { key: 'st', style: { textTransform: 'capitalize' } }, titleize(vehicle.status))],
                }),
                R.createElement(
                  'div',
                  { style: { display: 'grid', gap: 16, gridTemplateColumns: 'repeat(auto-fit,minmax(280px,1fr))' } },
                  R.createElement(
                    Card,
                    null,
                    R.createElement(CardHeader, null, R.createElement(CardTitle, { style: { fontSize: 15 } }, 'Vehicle Details')),
                    R.createElement(
                      CardContent,
                      null,
                      R.createElement(Field, { label: 'License Plate', value: vehicle.license_plate }),
                      R.createElement(Field, { label: 'VIN', value: vehicle.vin }),
                      R.createElement(Field, { label: 'Bay', value: vehicle.loaner_bay }),
                      R.createElement(Field, { label: 'Odometer', value: `${Number(vehicle.current_odometer ?? 0).toLocaleString()} mi` }),
                      R.createElement(Field, { label: 'Fuel', value: fuel(vehicle.fuel_level) }),
                      R.createElement(Field, { label: 'Cleaning', value: titleize(vehicle.cleaning_status) }),
                    ),
                  ),
                  active &&
                    R.createElement(
                      Card,
                      { 'data-testid': 'loaner-checkin-form' },
                      R.createElement(CardHeader, null, R.createElement(CardTitle, { style: { fontSize: 15 } }, 'Check In — Currently Out with ' + (active.customer_name ?? active.employee_name ?? 'unknown'))),
                      R.createElement(
                        CardContent,
                        { style: { display: 'grid', gap: 10 } },
                        ciError && R.createElement('p', { style: { color: 'crimson', fontSize: 13 } }, ciError),
                        R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Odometer In *'),
                        R.createElement(TextInput, { type: 'number', min: 0, value: ci.odometer_in, onChange: (v: string) => setCi((s: any) => ({ ...s, odometer_in: Number(v) })), 'data-testid': 'loaner-odometer-in' }),
                        R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Fuel Level In *'),
                        R.createElement(
                          'select',
                          { value: String(ci.fuel_level_in), onChange: (e: any) => setCi((s: any) => ({ ...s, fuel_level_in: Number(e.target.value) })), style: { padding: '8px 10px', borderRadius: 6, border: '1px solid rgba(128,128,128,0.4)', fontSize: 14 } },
                          FUEL_LABELS.map((label, i) => R.createElement('option', { key: i, value: String(i) }, label)),
                        ),
                        R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Cleaning Status'),
                        R.createElement(
                          'select',
                          { value: ci.cleaning_status_in, onChange: (e: any) => setCi((s: any) => ({ ...s, cleaning_status_in: e.target.value })), style: { padding: '8px 10px', borderRadius: 6, border: '1px solid rgba(128,128,128,0.4)', fontSize: 14 } },
                          R.createElement('option', { value: 'clean' }, 'Clean'),
                          R.createElement('option', { value: 'dirty' }, 'Dirty'),
                        ),
                        R.createElement(Button, { size: 'sm', disabled: busy, onClick: checkin }, busy ? 'Checking in…' : 'Complete Check-In'),
                      ),
                    ),
                ),
                R.createElement(
                  Card,
                  null,
                  R.createElement(CardHeader, null, R.createElement(CardTitle, { style: { fontSize: 15 } }, `Checkout History (${checkouts.length})`)),
                  R.createElement(
                    CardContent,
                    { style: { padding: 0 } },
                    checkouts.length === 0
                      ? R.createElement(Empty, { text: 'No checkout history yet.' })
                      : R.createElement(
                          'table',
                          { style: { width: '100%', borderCollapse: 'collapse', fontSize: 14 } },
                          R.createElement(
                            'thead',
                            null,
                            R.createElement(
                              'tr',
                              { style: { textAlign: 'left', opacity: 0.7 } },
                              ['Date', 'Name', 'Odo Out', 'Odo In', 'Miles', 'Status'].map((h) => R.createElement('th', { key: h, style: { padding: 10, fontWeight: 500 } }, h)),
                            ),
                          ),
                          R.createElement(
                            'tbody',
                            null,
                            checkouts.map((c: any) =>
                              R.createElement(
                                'tr',
                                { key: c.id, 'data-testid': 'loaner-checkout-row', style: { borderTop: '1px solid rgba(128,128,128,0.2)' } },
                                R.createElement('td', { style: { padding: 10 } }, fmtDateTime(c.checked_out_at)),
                                R.createElement('td', { style: { padding: 10 } }, c.customer_name ?? c.employee_name ?? '—'),
                                R.createElement('td', { style: { padding: 10 } }, Number(c.odometer_out ?? 0).toLocaleString()),
                                R.createElement('td', { style: { padding: 10 } }, c.odometer_in != null ? Number(c.odometer_in).toLocaleString() : '—'),
                                R.createElement('td', { style: { padding: 10, color: c.mileage_exceeded ? 'crimson' : undefined, fontWeight: c.mileage_exceeded ? 700 : undefined } }, c.miles_driven != null ? Number(c.miles_driven).toLocaleString() : '—'),
                                R.createElement('td', { style: { padding: 10 } }, R.createElement(Badge, { variant: c.checked_in_at ? 'outline' : 'secondary' }, c.checked_in_at ? 'Returned' : 'Out')),
                              ),
                            ),
                          ),
                        ),
                  ),
                ),
              ),
      );
    }

    // ── Plates (GET /plates, POST /plates) — was Loaner/Plates ───────────────────
    function Plates({ nav }: { nav: (v: View) => void }) {
      const [reload, setReload] = R.useState(0);
      const { data, error, loading } = useQuery<{ plates: any[]; stats: any }>('/plates', [reload]);
      const plates = data?.plates ?? [];
      const stats = data?.stats ?? {};

      const [formOpen, setFormOpen] = R.useState(false);
      const [form, setForm] = R.useState<any>({ state: '', tag_number: '', display_label: '', plate_type: '' });
      const [busy, setBusy] = R.useState(false);
      const [formError, setFormError] = R.useState<string | null>(null);
      const set = (k: string, v: any) => setForm((f: any) => ({ ...f, [k]: v }));

      function submit() {
        if (!form.state.trim() || !form.tag_number.trim() || busy) return;
        setBusy(true);
        setFormError(null);
        api
          .post('/plates', form)
          .then(() => {
            setForm({ state: '', tag_number: '', display_label: '', plate_type: '' });
            setFormOpen(false);
            setReload((n) => n + 1);
          })
          .catch((e: any) => setFormError(e?.response?.data?.error ?? String(e)))
          .finally(() => setBusy(false));
      }

      return R.createElement(
        'div',
        { 'data-testid': 'loaner-plates', style: { display: 'grid', gap: 16 } },
        R.createElement(PageHeader, {
          title: 'License Plates',
          description: 'Manage the dealership plate pool for loaner checkouts and staff assignments.',
          actions: [
            R.createElement(NavButton, { key: 'bk', label: '← Fleet', onClick: () => nav({ name: 'fleet' }) }),
            R.createElement(Button, { key: 'nw', size: 'sm', onClick: () => setFormOpen((v) => !v) }, 'Add Plate'),
          ],
        }),
        R.createElement(ErrorBanner, { error }),
        R.createElement(StatCards, {
          cards: [
            ['Available', stats.available],
            ['Assigned to Staff', stats.assigned],
            ['Reserved', stats.reserved],
            ['Retired', stats.retired],
          ],
        }),
        formOpen &&
          R.createElement(
            Card,
            null,
            R.createElement(CardHeader, null, R.createElement(CardTitle, { style: { fontSize: 15 } }, 'New Plate')),
            R.createElement(
              CardContent,
              { style: { display: 'grid', gap: 10, gridTemplateColumns: '1fr 1fr' } },
              R.createElement('div', null, R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'State *'), R.createElement(TextInput, { value: form.state, onChange: (v: string) => set('state', v), 'data-testid': 'loaner-plate-state' })),
              R.createElement('div', null, R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Tag Number *'), R.createElement(TextInput, { value: form.tag_number, onChange: (v: string) => set('tag_number', v), 'data-testid': 'loaner-plate-tag' })),
              R.createElement('div', null, R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Display Label'), R.createElement(TextInput, { value: form.display_label, onChange: (v: string) => set('display_label', v) })),
              R.createElement('div', null, R.createElement('label', { style: { fontSize: 13, fontWeight: 500 } }, 'Type'), R.createElement(TextInput, { value: form.plate_type, onChange: (v: string) => set('plate_type', v) })),
              formError && R.createElement('p', { style: { color: 'crimson', fontSize: 13, gridColumn: '1 / -1' } }, formError),
              R.createElement(
                'div',
                { style: { display: 'flex', gap: 8, gridColumn: '1 / -1' } },
                R.createElement(Button, { variant: 'ghost', size: 'sm', onClick: () => setFormOpen(false) }, 'Cancel'),
                R.createElement(Button, { size: 'sm', disabled: busy || !form.state.trim() || !form.tag_number.trim(), onClick: submit }, busy ? 'Adding…' : 'Add Plate'),
              ),
            ),
          ),
        R.createElement(
          Card,
          null,
          R.createElement(
            CardContent,
            { style: { padding: 0 } },
            loading
              ? R.createElement(Loading, null)
              : plates.length === 0
                ? R.createElement(Empty, { text: 'No plates registered yet. Add your first dealership plate to build the loaner pool.' })
                : R.createElement(
                    'table',
                    { style: { width: '100%', borderCollapse: 'collapse', fontSize: 14 } },
                    R.createElement(
                      'thead',
                      null,
                      R.createElement(
                        'tr',
                        { style: { textAlign: 'left', opacity: 0.7 } },
                        ['Plate', 'Status', 'Assigned Staff', 'Registration', 'Type'].map((h) => R.createElement('th', { key: h, style: { padding: 10, fontWeight: 500 } }, h)),
                      ),
                    ),
                    R.createElement(
                      'tbody',
                      null,
                      plates.map((p: any) =>
                        R.createElement(
                          'tr',
                          { key: p.id, 'data-testid': 'loaner-plate-row', style: { borderTop: '1px solid rgba(128,128,128,0.2)' } },
                          R.createElement('td', { style: { padding: 10, fontWeight: 500 } }, p.display_label ?? `${p.state} ${p.tag_number}`),
                          R.createElement('td', { style: { padding: 10 } }, R.createElement(Badge, { variant: plateStatusVariant(p.status), style: { textTransform: 'capitalize' } }, titleize(p.status))),
                          R.createElement('td', { style: { padding: 10 } }, p.assigned_staff_name ?? 'Pool'),
                          R.createElement('td', { style: { padding: 10 } }, fmtDate(p.registration_expires_at)),
                          R.createElement('td', { style: { padding: 10 } }, p.plate_type ?? '—'),
                        ),
                      ),
                    ),
                  ),
          ),
        ),
      );
    }

    // ── View router (component state only; no URL router) ────────────────────────
    function App() {
      const [view, setView] = R.useState<View>({ name: 'fleet' });
      const nav = (v: View) => setView(v);

      switch (view.name) {
        case 'checkout':
          return R.createElement(Checkout, { nav });
        case 'history':
          return R.createElement(History, { id: view.id, nav });
        case 'plates':
          return R.createElement(Plates, { nav });
        case 'fleet':
        default:
          return R.createElement(Fleet, { nav });
      }
    }

    root.render(R.createElement(App));
    return () => root.unmount();
  },
};

export default plugin;
