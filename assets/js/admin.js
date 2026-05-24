(function () {
  const root = document.getElementById('siteguard-uptime-root') || document.getElementById('sum-admin-root');
  if (!root || !window.wp || !window.wp.element || !window.SiteGuardAPI || !window.SiteGuardFormatters || !window.SiteGuardComponents) return;

  const el = window.wp.element.createElement;
  const { useEffect, useMemo, useState } = window.wp.element;
  const cfg = window.SUM_ADMIN || {};
  const viewFromDom = root.getAttribute('data-view') || 'dashboard';
  const apiRoot = String(cfg.root || '').replace(/\/$/, '');
  const api = window.SiteGuardAPI.createApi(cfg);

  const legacyPages = {
    'sum-dashboard': 'dashboard',
    'sum-monitors': 'monitors',
    'sum-add-monitor': 'add-monitor',
    'sum-incidents': 'incidents',
    'sum-domains': 'domains',
    'sum-ssl': 'ssl',
    'sum-alerts': 'alerts',
    'sum-content': 'monitors',
    'sum-reports': 'reports',
    'sum-groups': 'groups',
    'sum-history': 'history',
    'sum-settings': 'settings',
  };

  const views = new Set([
    'dashboard', 'monitors', 'add-monitor', 'incidents', 'domains', 'ssl', 'alerts',
    'reports', 'groups', 'history', 'settings'
  ]);

  function canOpenView(view) {
    const caps = cfg.capabilities || {};
    if (view === 'reports') return !!caps.manageReports;
    if (view === 'groups') return !!caps.manageMonitors;
    if (view === 'settings') return !!caps.manageSettings;
    return true;
  }

  function normalizeView(view) {
    let clean = String(view || 'dashboard').replace(/^#?\/?/, '');
    clean = clean.split('/')[0] || 'dashboard';
    if (legacyPages[clean]) clean = legacyPages[clean];
    if (clean === 'monitoring') return 'dashboard';
    if (clean === 'status') return 'dashboard';
    return views.has(clean) && canOpenView(clean) ? clean : 'dashboard';
  }

  function currentHashView() {
    const rawHash = String(window.location.hash || '').replace(/^#\/?/, '');
    if (rawHash) return normalizeView(rawHash);
    return normalizeView(cfg.defaultView || viewFromDom || 'dashboard');
  }

  function pageUrl(view) {
    const clean = normalizeView(view);
    const base = cfg.adminPageUrl || `${cfg.adminUrl || 'admin.php'}?page=${cfg.menuSlug || 'siteguard-uptime-monitor'}`;
    return `${base}#/${clean}`;
  }

  function topbarActions(actions) {
    if (!actions) return [];
    return Array.isArray(actions) ? actions : [actions];
  }

  const {
    safeStatus,
    fmt,
    autoCheckValue,
    num,
    ms,
    percent,
    shortDate,
    monitorCountLabel,
    totalMonitorsForGroups,
    initials,
    slugify,
    domainExpiryText,
    domainExpiryClass,
    uptimeLabel,
    statusTone,
    statusLabel
  } = window.SiteGuardFormatters;

  const {
    Button,
    Toast,
    LoadingSkeleton,
    EmptyState,
    Pagination,
    StatusBadge,
    StatusDot,
    StatCard,
    PanelCard,
    Field,
    Modal,
    ConfirmDialog,
    UptimeBars,
    ResponseChart
  } = window.SiteGuardComponents;

  function Sidebar({ current }) {
    const user = cfg.currentUser || {};
    const nav = [
      ['dashboard', '◉', 'Monitoring'],
      ['monitors', '▤', 'Monitors'],
      ['incidents', '⌁', 'Incidents'],
      ['domains', '◎', 'Domains'],
      ['ssl', '◇', 'SSL'],
      ['alerts', '※', 'Alerts'],
      ['reports', '▧', 'Reports'],
      ['groups', '◫', 'Groups'],
      ['settings', '⚙', 'Settings'],
    ].filter(([view]) => canOpenView(view));
    return el('aside', { className: 'sg-sidebar' },
      el('a', { className: 'sg-brand', href: pageUrl('dashboard') },
        el('span', { className: 'sg-brand-dot' }, '●'),
        el('strong', null, 'SiteGuard')
      ),
      el('nav', null, nav.map(([view, icon, label]) => el('a', { key: view, href: pageUrl(view), className: current === view || (current === 'add-monitor' && view === 'monitors') ? 'active' : '' },
        el('span', null, icon), el('em', null, label)
      ))),
      el('div', { className: 'sg-sidebar-bottom' },
        el('div', { className: 'sg-user-box' },
          el('div', { className: 'sg-avatar' }, initials(user.name)),
          el('div', null, el('strong', null, user.name || 'Administrator'), el('small', null, `v${cfg.pluginVersion || '1.3.1'}`)),
          canOpenView('settings') ? el('a', { href: pageUrl('settings'), title: 'Settings' }, '⋯') : null
        )
      )
    );
  }

  function Layout({ current, title, subtitle, actions, children, right }) {
    const actionItems = topbarActions(actions);
    return el('div', { className: 'sg-shell' },
      el(Sidebar, { current }),
      el('main', { className: 'sg-main' },
        el('header', { className: 'sg-topbar' },
          el('div', null, el('h1', null, title), subtitle ? el('p', null, subtitle) : null),
          el('div', { className: 'sg-top-actions' }, actionItems)
        ),
        el('div', { className: right ? 'sg-content has-right' : 'sg-content' },
          el('section', { className: 'sg-content-main' }, children),
          right ? el('aside', { className: 'sg-right-panel' }, right) : null
        )
      )
    );
  }

  function useLoad(loader, deps) {
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const load = () => {
      setLoading(true); setError('');
      return loader().then((res) => { setData(res); setLoading(false); return res; }).catch((err) => { setError(err.message || 'API error'); setLoading(false); return null; });
    };
    useEffect(() => { load().catch(() => {}); }, deps || []);
    return { data, setData, loading, error, setError, load };
  }

  function RightStatsPanel({ dashboard, monitors }) {
    const t = (dashboard && dashboard.totals) || {};
    const list = monitors || (dashboard && dashboard.monitors) || [];
    const up = list.filter((m) => m.status === 'UP' || m.status === 'SLOW').length || num(t.active) - num(t.down);
    const down = num(t.down, list.filter((m) => m.status === 'DOWN').length) + num(t.content_errors, list.filter((m) => m.status === 'CONTENT_ERROR').length);
    const paused = list.filter((m) => m.status === 'PAUSED').length;
    const slow = num(t.slow, list.filter((m) => m.status === 'SLOW').length);
    return el('div', { className: 'sg-sticky-stack' },
      el(PanelCard, { title: 'Current status' },
        el('div', { className: `sg-current-status ${down > 0 ? 'has-problems' : ''}` },
          el('div', { className: 'sg-big-status' }, down > 0 ? '!' : '▲'),
          el('div', { className: 'sg-status-grid' },
            el('div', null, el('strong', null, down), el('span', null, 'Down')),
            el('div', null, el('strong', null, Math.max(0, up)), el('span', null, 'Available')),
            el('div', null, el('strong', null, paused), el('span', null, 'Paused'))
          ),
          el('p', null, `Using ${list.length || num(t.monitors)} of 50 monitors.`)
        )
      ),
      el(PanelCard, { title: 'Last 24 hours.' },
        el('div', { className: 'sg-mini-metrics' },
          el('div', null, el('strong', null, percent(t.avg_uptime || 100)), el('span', null, 'Overall uptime')),
          el('div', null, el('strong', null, ms(t.avg_response_time)), el('span', null, 'Avg. response time')),
          el('div', null, el('strong', null, slow), el('span', null, 'Slow')),
          el('div', null, el('strong', null, (dashboard && dashboard.incidents ? dashboard.incidents.length : 0)), el('span', null, 'Incidents'))
        )
      ),
      el(PanelCard, { title: 'Expiring soon.' },
        el('div', { className: 'sg-mini-metrics two' },
          el('div', null, el('strong', null, num(t.domain_expiring)), el('span', null, 'Domains ≤30d')),
          el('div', null, el('strong', null, num(t.ssl_expiring)), el('span', null, 'SSL ≤30d'))
        )
      ),
      el(PanelCard, { title: 'Performance.' },
        el('div', { className: 'sg-mini-metrics two' },
          el('div', null, el('strong', null, ms(t.avg_response_time)), el('span', null, 'Average')),
          el('div', null, el('strong', null, slow), el('span', null, 'SLOW monitors'))
        )
      )
    );
  }

  const emptyForm = {
    name: '', url: '', type: 'http', interval_minutes: 5, timeout_seconds: 10,
    response_time_threshold_ms: 3000, accepted_status_codes: '200-399', http_method: 'GET', follow_redirects: true, retry_count: 1, retry_delay_ms: 250,
    notifications_enabled: true, notification_email: '', description: '', tags: '', required_keyword: '', content_check_enabled: false,
  };

  function MonitorForm({ initial, onSaved, onCancel }) {
    const [form, setForm] = useState(Object.assign({}, emptyForm, initial || {}));
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    const [groups, setGroups] = useState([]);
    useEffect(() => { api('/groups?lite=1').then(setGroups).catch(() => {}); }, []);
    function set(key, value) { setForm(Object.assign({}, form, { [key]: value })); }
    function submit(e) {
      e.preventDefault(); setSaving(true); setError('');
      const requiredKeyword = String(form.type || 'http') === 'http' ? String(form.required_keyword || '').trim() : '';
      const payload = Object.assign({}, form, {
        required_keyword: requiredKeyword,
        content_check_enabled: requiredKeyword.length > 0,
        accepted_status_codes: String(form.accepted_status_codes || '200-399').trim(),
        http_method: String(form.http_method || 'GET').toUpperCase(),
        follow_redirects: !!form.follow_redirects,
        retry_count: Number(form.retry_count || 0),
        retry_delay_ms: Number(form.retry_delay_ms || 0),
      });
      api(form.id ? `/monitors/${form.id}` : '/monitors', { method: form.id ? 'PUT' : 'POST', body: payload })
        .then((saved) => { setSaving(false); onSaved && onSaved(saved); })
        .catch((err) => { setSaving(false); setError(err.message || 'Could not save the monitor.'); });
    }
    return el('form', { className: 'sg-form', onSubmit: submit },
      error ? el('div', { className: 'sg-inline-error' }, error) : null,
      el('div', { className: 'sg-form-grid' },
        el(Field, { label: 'Monitor name' }, el('input', { value: form.name || '', onChange: (e) => set('name', e.target.value), required: true, placeholder: 'e.g. Homepage' })),
        el(Field, { label: 'URL / host' }, el('input', { value: form.url || '', onChange: (e) => set('url', e.target.value), required: true, placeholder: form.type === 'tcp' ? 'example.com:443' : 'https://example.com' })),
        el(Field, { label: 'Monitor type' }, el('select', { value: form.type || 'http', onChange: (e) => set('type', e.target.value) },
          el('option', { value: 'http' }, 'HTTP/HTTPS'),
          el('option', { value: 'ping' }, 'Ping / host'),
          el('option', { value: 'tcp' }, 'TCP Port')
        )),
        el(Field, { label: 'Interval' }, el('select', { value: form.interval_minutes || 5, onChange: (e) => set('interval_minutes', Number(e.target.value)) },
          [1, 5, 10, 30, 60].map((v) => el('option', { key: v, value: v }, `${v} min`))
        )),
        el(Field, { label: 'Timeout / seconds' }, el('input', { type: 'number', min: 1, max: 60, value: form.timeout_seconds || 10, onChange: (e) => set('timeout_seconds', Number(e.target.value)) })),
        el(Field, { label: 'SLOW threshold / ms' }, el('input', { type: 'number', min: 0, value: form.response_time_threshold_ms || 0, onChange: (e) => set('response_time_threshold_ms', Number(e.target.value)) })),
        form.type === 'http' ? el(Field, { label: 'Accepted HTTP codes', hint: 'Ranges and lists, e.g. 200-399 or 200,204,301,302,403.' }, el('input', { value: form.accepted_status_codes || '200-399', onChange: (e) => set('accepted_status_codes', e.target.value), placeholder: '200-399' })) : null,
        form.type === 'http' ? el(Field, { label: 'HTTP method' }, el('select', { value: form.http_method || 'GET', onChange: (e) => set('http_method', e.target.value) },
          el('option', { value: 'GET' }, 'GET'),
          el('option', { value: 'HEAD' }, 'HEAD')
        )) : null,
        form.type === 'http' ? el(Field, { label: 'Retry count' }, el('input', { type: 'number', min: 0, max: 3, value: form.retry_count ?? 1, onChange: (e) => set('retry_count', Number(e.target.value)) })) : null,
        form.type === 'http' ? el(Field, { label: 'Retry delay / ms' }, el('input', { type: 'number', min: 0, max: 5000, value: form.retry_delay_ms ?? 250, onChange: (e) => set('retry_delay_ms', Number(e.target.value)) })) : null,
        form.type === 'http' ? el(Field, { label: 'Required keyword on page', hint: 'Optional. Uses a GET request automatically, even when the uptime method is HEAD, so the page body can be checked.' }, el('input', { value: form.required_keyword || '', onChange: (e) => set('required_keyword', e.target.value), placeholder: 'e.g. Contact, Pricing, SiteGuard' })) : null,
        el(Field, { label: 'Notification email' }, el('input', { type: 'email', value: form.notification_email || '', onChange: (e) => set('notification_email', e.target.value), placeholder: 'alerts@example.com' })),
        el(Field, { label: 'Tags' }, el('input', { value: form.tags || '', onChange: (e) => set('tags', e.target.value), placeholder: 'prod, client-a' })),
        el(Field, { label: 'Group' }, el('select', { value: form.group_id || 0, onChange: (e) => set('group_id', Number(e.target.value)) }, el('option', { value: 0 }, 'No group'), groups.map((g) => el('option', { key: g.id, value: g.id }, g.name))))
      ),
      el(Field, { label: 'Description' }, el('textarea', { rows: 3, value: form.description || '', onChange: (e) => set('description', e.target.value), placeholder: 'Optional monitor description' })),
      form.type === 'http' ? el('label', { className: 'sg-check' }, el('input', { type: 'checkbox', checked: !!form.follow_redirects, onChange: (e) => set('follow_redirects', e.target.checked) }), el('span', null, 'Follow HTTP redirects')) : null,
      el('label', { className: 'sg-check' }, el('input', { type: 'checkbox', checked: !!form.notifications_enabled, onChange: (e) => set('notifications_enabled', e.target.checked) }), el('span', null, 'Enable email notifications for this monitor')),
      el('div', { className: 'sg-form-actions' },
        el(Button, { type: 'submit', disabled: saving }, saving ? 'Saving...' : 'Save monitor'),
        onCancel ? el(Button, { variant: 'secondary', onClick: onCancel }, 'Cancel') : null
      )
    );
  }

  function MonitorRow({ monitor, selected, onSelect, onDetails, onEdit, onAction, onDelete }) {
    const [menu, setMenu] = useState(false);
    return el('article', { className: `sg-monitor-row is-${safeStatus(monitor.status)}` },
      el('label', { className: 'sg-row-check' }, el('input', { type: 'checkbox', checked: selected, onChange: onSelect })),
      el('button', { className: 'sg-row-status', onClick: onDetails, type: 'button' }, el(StatusDot, { status: monitor.status })),
      el('div', { className: 'sg-row-main', onClick: onDetails, role: 'button', tabIndex: 0 },
        el('strong', null, monitor.name),
        el('div', { className: 'sg-row-meta' },
          el('span', { className: 'sg-type-badge' }, String(monitor.type || 'HTTP').toUpperCase()),
          monitor.required_keyword ? el('span', { className: 'sg-tag is-content', title: `Keyword: ${monitor.required_keyword}` }, 'Keyword') : null,
          el('span', null, uptimeLabel(monitor.status, monitor.status_since || monitor.last_checked_at, monitor.created_at)),
          el('span', { className: `sg-tag sg-domain-days ${domainExpiryClass(monitor)}`, title: monitor.domain_expires_at ? `Domain expires: ${shortDate(monitor.domain_expires_at)}` : 'Domain expiration date has not been determined yet' }, domainExpiryText(monitor)),
          monitor.tags ? el('span', { className: 'sg-tag' }, monitor.tags) : null,
          monitor.group_name ? el('span', { className: 'sg-tag' }, monitor.group_name) : null
        )
      ),
      el('div', { className: 'sg-row-url', title: monitor.url }, monitor.url),
      el('div', { className: 'sg-row-interval' }, '↻ ', fmt(monitor.interval_minutes), ' min'),
      el('div', { className: 'sg-row-bars' }, el(UptimeBars, { status: monitor.status, uptime: monitor.uptime_30d })),
      el('div', { className: 'sg-row-percent' }, percent(monitor.uptime_30d)),
      el('div', { className: 'sg-row-expiry' },
        el('span', { className: 'sg-expiry-pill' }, el('em', null, 'Domain'), el(StatusBadge, { status: monitor.domain_status || 'UNKNOWN', small: true }), el('strong', null, monitor.domain_days_left !== null && monitor.domain_days_left !== undefined ? `${monitor.domain_days_left}d` : '-')),
        el('span', { className: 'sg-expiry-pill' }, el('em', null, 'SSL'), el(StatusBadge, { status: monitor.ssl_status || 'UNKNOWN', small: true }), el('strong', null, monitor.ssl_days_left !== null && monitor.ssl_days_left !== undefined ? `${monitor.ssl_days_left}d` : '-'))
      ),
      el('div', { className: 'sg-row-menu' },
        el('button', { type: 'button', onClick: () => setMenu(!menu) }, '…'),
        menu ? el('div', { className: 'sg-dropdown' },
          el('button', { type: 'button', onClick: () => { setMenu(false); onDetails(); } }, 'Details'),
          el('button', { type: 'button', onClick: () => { setMenu(false); onEdit(); } }, 'Edit'),
          el('button', { type: 'button', onClick: () => { setMenu(false); onAction('check-now', 'Check completed.'); } }, 'Check now'),
          el('button', { type: 'button', onClick: () => { setMenu(false); onAction('reset-uptime', 'Uptime reset to 100%.'); } }, 'Reset uptime to 100%'),
          el('button', { type: 'button', onClick: () => { setMenu(false); onAction(monitor.status === 'PAUSED' ? 'resume' : 'pause', 'Status changed.'); } }, monitor.status === 'PAUSED' ? 'Resume' : 'Pause'),
          el('button', { type: 'button', onClick: () => { setMenu(false); onAction('duplicate', 'Monitor duplicated.'); } }, 'Duplicate'),
          el('button', { type: 'button', onClick: () => { setMenu(false); onDelete(); } }, 'Delete')
        ) : null
      )
    );
  }

  function MonitorsView({ initialMode }) {
    const [query, setQuery] = useState('');
    const [filter, setFilter] = useState('');
    const [groupFilter, setGroupFilter] = useState('');
    const [groups, setGroups] = useState([]);
    const [sort, setSort] = useState('status');
    const [order, setOrder] = useState('ASC');
    const [selected, setSelected] = useState([]);
    const [page, setPage] = useState(1);
    const perPage = 50;
    const [editing, setEditing] = useState(initialMode === 'new' ? {} : null);
    const [detailsId, setDetailsId] = useState(null);
    const [toast, setToast] = useState(null);
    const [confirm, setConfirm] = useState(null);
    const dashboardLoad = useLoad(() => api('/dashboard'), []);
    const monitorsLoad = useLoad(() => api(`/monitors?meta=1&page=${encodeURIComponent(page)}&per_page=${encodeURIComponent(perPage)}&search=${encodeURIComponent(query)}&status=${encodeURIComponent(filter)}&group_id=${encodeURIComponent(groupFilter)}&order_by=${encodeURIComponent(sort)}&order=${encodeURIComponent(order)}`, { timeout: 15000 }), [page]);
    useEffect(() => { api('/groups?lite=1').then(setGroups).catch(() => {}); }, []);

    function reloadAll() { monitorsLoad.load().catch(() => {}); dashboardLoad.load().catch(() => {}); }
    function runFilter() { setPage(1); monitorsLoad.load().catch(() => {}); }
    function toggle(id) { setSelected(selected.includes(id) ? selected.filter((x) => x !== id) : selected.concat(id)); }
    function action(monitor, path, message) {
      return api(`/monitors/${monitor.id}/${path}`, { method: 'POST' }).then(() => { setToast({ message, type: 'success' }); reloadAll(); }).catch((e) => setToast({ message: e.message || 'Action error.', type: 'error' }));
    }
    function remove(monitor) {
      setConfirm({ message: `Delete monitor "${monitor.name}" with its history?`, onConfirm: () => api(`/monitors/${monitor.id}`, { method: 'DELETE' }).then(() => { setConfirm(null); setToast({ message: 'Monitor deleted.', type: 'success' }); reloadAll(); }).catch((e) => setToast({ message: e.message, type: 'error' })) });
    }
    function bulk(act) {
      if (!selected.length) return;
      api('/monitors/bulk', { method: 'POST', body: { action: act, ids: selected } }).then((r) => { setSelected([]); setToast({ message: `Bulk action completed: ${r.updated}`, type: 'success' }); reloadAll(); }).catch((e) => setToast({ message: e.message, type: 'error' }));
    }

    if (detailsId) return el(MonitorDetailsView, { id: detailsId, onBack: () => { setDetailsId(null); reloadAll(); } });

    const monitorsPayload = monitorsLoad.data || {};
    const monitors = Array.isArray(monitorsPayload) ? monitorsPayload : (monitorsPayload.items || []);
    const monitorMeta = Array.isArray(monitorsPayload) ? { total: monitors.length, page: 1, per_page: perPage, total_pages: 1 } : monitorsPayload;
    const totals = (dashboardLoad.data && dashboardLoad.data.totals) || {};
    const hasMonitorList = Array.isArray(monitors);
    const dashboardTotalKnown = dashboardLoad.data && dashboardLoad.data.totals && Number.isFinite(Number(dashboardLoad.data.totals.monitors));
    const dashboardTotal = dashboardTotalKnown ? num(dashboardLoad.data.totals.monitors) : null;
    const knownEmpty = dashboardTotal === 0 && monitorsLoad.loading;
    const showLoading = monitorsLoad.loading && !knownEmpty;
    const showLoadError = !!monitorsLoad.error && !knownEmpty;
    const monStats = hasMonitorList ? {
      all: monitors.length,
      up: monitors.filter((m) => m.status === 'UP').length,
      down: monitors.filter((m) => m.status === 'DOWN').length,
      contentError: monitors.filter((m) => m.status === 'CONTENT_ERROR').length,
      slow: monitors.filter((m) => m.status === 'SLOW').length,
      domain: monitors.filter((m) => ['WARNING','HIGH_WARNING','CRITICAL','EXPIRED'].includes(String(m.domain_status || '').toUpperCase())).length,
      ssl: monitors.filter((m) => ['WARNING','HIGH_WARNING','CRITICAL','EXPIRED'].includes(String(m.ssl_status || '').toUpperCase())).length,
      avg: monitors.length ? Math.round(monitors.reduce((a, m) => a + num(m.last_response_time), 0) / monitors.length) : 0,
    } : {
      all: num(totals.monitors),
      up: Math.max(0, num(totals.active) - num(totals.down) - num(totals.content_errors)),
      down: num(totals.down),
      contentError: num(totals.content_errors),
      slow: num(totals.slow),
      domain: num(totals.domain_expiring),
      ssl: num(totals.ssl_expiring),
      avg: num(totals.avg_response_time),
    };
    return el(Layout, {
      current: 'monitors',
      title: 'Monitors',
      subtitle: 'Track uptime, SSL certificates and domain expiration in one place.',
      actions: [
        el(Button, { key: 'new', onClick: () => setEditing({}), icon: '+' }, 'New monitor'),
        el(Button, { key: 'refresh', variant: 'secondary', onClick: reloadAll, icon: '↻' }, 'Refresh'),
      ],
      right: el(RightStatsPanel, { dashboard: dashboardLoad.data, monitors }),
    },
      el(Toast, { toast, onClose: () => setToast(null) }),
      confirm ? el(ConfirmDialog, { message: confirm.message, onCancel: () => setConfirm(null), onConfirm: confirm.onConfirm }) : null,
      editing ? el(Modal, { title: editing.id ? 'Edit monitor' : 'New monitor', onClose: () => setEditing(null) }, el(MonitorForm, { initial: editing.id ? editing : null, onCancel: () => setEditing(null), onSaved: () => { setEditing(null); setToast({ message: 'Monitor saved.', type: 'success' }); reloadAll(); } })) : null,
      el('div', { className: 'sg-monitor-kpis' },
        el(StatCard, { title: 'All monitors', value: monStats.all, hint: 'configured', icon: '▤' }),
        el(StatCard, { title: 'Available', value: monStats.up, hint: 'healthy', tone: 'up', icon: '▲' }),
        el(StatCard, { title: 'Down', value: monStats.down, hint: 'HTTP errors', tone: 'down', icon: '!' }),
        el(StatCard, { title: 'Content', value: monStats.contentError, hint: 'keyword errors', tone: 'down', icon: '!' }),
        el(StatCard, { title: 'Slow', value: monStats.slow, hint: 'over threshold', tone: 'slow', icon: '⌁' }),
        el(StatCard, { title: 'Domains', value: monStats.domain, hint: 'expiring soon', icon: '◎' }),
        el(StatCard, { title: 'SSL', value: monStats.ssl, hint: 'expiring soon', icon: '◇' }),
        el(StatCard, { title: 'Avg. response time', value: ms(monStats.avg), hint: 'latest checks', icon: '↯' })
      ),
      el('div', { className: 'sg-monitor-toolbar' },
        el('div', { className: 'sg-selection-pill' }, el('input', { type: 'checkbox', checked: monitors.length > 0 && selected.length === monitors.length, onChange: () => setSelected(selected.length === monitors.length ? [] : monitors.map((m) => m.id)) }), el('span', null, `${selected.length} / ${monitors.length}`)),
        el(Button, { variant: 'ghost', onClick: () => bulk('pause'), disabled: !selected.length }, 'Pause selected'),
        el(Button, { variant: 'ghost', onClick: () => bulk('resume'), disabled: !selected.length }, 'Resume selected'),
        el(Button, { variant: 'ghost', onClick: () => bulk('reset-uptime'), disabled: !selected.length }, 'Reset selected uptime'),
        el(Button, { variant: 'danger', onClick: () => bulk('delete'), disabled: !selected.length }, 'Delete selected'),
        el('div', { className: 'sg-toolbar-spacer' }),
        el('input', { className: 'sg-search', placeholder: 'Search by name, URL or tag', value: query, onChange: (e) => setQuery(e.target.value), onKeyDown: (e) => { if (e.key === 'Enter') runFilter(); } }),
        el('select', { value: filter, onChange: (e) => setFilter(e.target.value) }, ['', 'UP', 'DOWN', 'CONTENT_ERROR', 'SLOW', 'PAUSED', 'CHECKING', 'DOMAIN_EXPIRING', 'DOMAIN_EXPIRED', 'SSL_EXPIRING', 'SSL_EXPIRED'].map((s) => el('option', { key: s, value: s }, s || 'Filter'))),
        el('select', { value: groupFilter, onChange: (e) => setGroupFilter(e.target.value) }, el('option', { value: '' }, 'All groups'), groups.map((g) => el('option', { key: g.id, value: g.id }, g.name))),
        el('select', { value: sort, onChange: (e) => setSort(e.target.value) }, [
          ['status', 'Status'], ['name', 'Name'], ['created_at', 'Newest'], ['last_response_time', 'Response'], ['last_checked_at', 'Last check'], ['domain_expires_at', 'Domain'], ['ssl_expires_at', 'SSL'],
        ].map(([v, l]) => el('option', { key: v, value: v }, l))),
        el('select', { value: order, onChange: (e) => setOrder(e.target.value) }, el('option', { value: 'ASC' }, 'Asc'), el('option', { value: 'DESC' }, 'Desc')),
        el(Button, { variant: 'secondary', onClick: runFilter, icon: '⌕' }, 'Apply')
      ),
      showLoadError ? el('div', { className: 'sg-inline-error sg-inline-error-action' },
        el('strong', null, 'Monitor list did not load correctly.'),
        el('span', null, monitorsLoad.error),
        el(Button, { variant: 'secondary', onClick: monitorsLoad.load, icon: '↻' }, 'Try again')
      ) : null,
      showLoading ? el(LoadingSkeleton, { rows: 6 }) : monitors.length ? el('div', null,
        el('div', { className: 'sg-monitor-list' }, monitors.map((m) => el(MonitorRow, {
          key: m.id,
          monitor: m,
          selected: selected.includes(m.id),
          onSelect: () => toggle(m.id),
          onDetails: () => setDetailsId(m.id),
          onEdit: () => setEditing(m),
          onAction: (path, msg) => action(m, path, msg),
          onDelete: () => remove(m),
        }))),
        el(Pagination, { meta: monitorMeta, onPageChange: (nextPage) => { setSelected([]); setPage(nextPage); } })
      ) : el(EmptyState, { title: 'No monitors', text: knownEmpty ? 'You have not added any monitors yet.' : 'Add the first monitor and start monitoring a website, API or TCP service.', action: el(Button, { onClick: () => setEditing({}), icon: '+' }, 'Add monitor') })
    );
  }

  function DashboardView() {
    const load = useLoad(() => api('/dashboard', { timeout: 30000 }).then((dashboard) => ({ dashboard, monitors: dashboard.monitors || [] })), []);
    const data = load.data || {};
    const t = (data.dashboard && data.dashboard.totals) || {};
    return el(Layout, {
      current: 'dashboard',
      title: 'Monitoring',
      subtitle: 'Quick overview of services, incidents, SSL, domains and performance.',
      actions: el(Button, { href: pageUrl('add-monitor'), icon: '+' }, 'New monitor'),
      right: el(RightStatsPanel, { dashboard: data.dashboard, monitors: data.monitors || [] }),
    },
      load.loading ? el(LoadingSkeleton, { rows: 3 }) : null,
      load.error ? el('div', { className: 'sg-inline-error sg-inline-error-action' },
        el('strong', null, 'The panel did not receive an API response.'),
        el('span', null, load.error),
        el(Button, { variant: 'secondary', onClick: load.load, icon: '↻' }, 'Try again')
      ) : null,
      !load.loading && !load.error ? el('div', { className: 'sg-stat-grid' },
        el(StatCard, { title: 'All monitors', value: num(t.monitors), hint: 'Total configured', icon: '▤' }),
        el(StatCard, { title: 'Available', value: Math.max(0, num(t.active) - num(t.down) - num(t.content_errors)), hint: 'Active services', tone: 'up', icon: '▲' }),
        el(StatCard, { title: 'Down', value: num(t.down) + num(t.content_errors), hint: 'HTTP/content errors', tone: 'down', icon: '!' }),
        el(StatCard, { title: 'Slow', value: num(t.slow), hint: 'Response threshold', tone: 'slow', icon: '⌁' }),
        el(StatCard, { title: 'Domains', value: num(t.domain_expiring), hint: 'Expiring soon', icon: '◎' }),
        el(StatCard, { title: 'SSL', value: num(t.ssl_expiring), hint: 'Expiring soon', icon: '◇' }),
        el(StatCard, { title: 'Avg uptime', value: percent(t.avg_uptime), hint: 'Last 30 days', icon: '%' }),
        el(StatCard, { title: 'Avg. response time', value: ms(t.avg_response_time), hint: 'Last 24h', icon: '↯' })
      ) : null,
      !load.loading && !load.error ? el('div', { className: 'sg-grid two' },
        el(PanelCard, { title: 'Recent monitors' }, el(MiniMonitorList, { monitors: (data.dashboard && data.dashboard.monitors) || [] })),
        el(PanelCard, { title: 'Latest incidents' }, el(IncidentList, { incidents: (data.dashboard && data.dashboard.incidents) || [] }))
      ) : null,
      !load.loading && !load.error ? el('div', { className: 'sg-grid three' },
        el(PanelCard, { title: 'Slowest monitors' }, el(MiniPlainList, { items: (data.dashboard && data.dashboard.slowest) || [], type: 'slow' })),
        el(PanelCard, { title: 'Domains expiring' }, el(MiniPlainList, { items: (data.dashboard && data.dashboard.expiring_domains) || [], type: 'domain' })),
        el(PanelCard, { title: 'SSL expiring' }, el(MiniPlainList, { items: (data.dashboard && data.dashboard.expiring_ssl) || [], type: 'ssl' }))
      ) : null
    );
  }

  function MiniMonitorList({ monitors }) {
    const [expanded, setExpanded] = useState(false);
    if (!monitors || !monitors.length) return el(EmptyState, { title: 'No monitors', text: 'No monitors have been added yet.' });
    const limit = 5;
    const visible = expanded ? monitors : monitors.slice(0, limit);
    return el('div', { className: 'sg-mini-monitor-list' },
      visible.map((m) => el('button', { key: m.id, type: 'button', onClick: () => { window.location.href = pageUrl('monitors'); } },
        el(StatusDot, { status: m.status }),
        el('span', null, el('strong', null, m.name), el('small', null, m.url)),
        el(UptimeBars, { checks: m.checks, status: m.status, uptime: m.uptime_30d }),
        el('em', null, percent(m.uptime_30d))
      )),
      monitors.length > limit ? el('button', { type: 'button', className: 'sg-mini-more', onClick: () => setExpanded(!expanded) }, expanded ? 'Show less' : `Show more (${monitors.length - limit})`) : null
    );
  }

  function MiniPlainList({ items, type }) {
    if (!items || !items.length) return el(EmptyState, { title: 'Clear', text: 'Nothing requires attention.' });
    return el('div', { className: 'sg-mini-list' }, items.slice(0, 8).map((m) => el('article', { key: `${type}-${m.id}` },
      el('div', null, el('strong', null, m.name), el('small', null, m.url)),
      type === 'slow' ? el('em', null, ms(m.last_response_time)) : el('em', null, `${type === 'domain' ? fmt(m.domain_days_left) : fmt(m.ssl_days_left)} d`),
      type !== 'slow' ? el(StatusBadge, { status: type === 'domain' ? m.domain_status : m.ssl_status, small: true }) : null
    )));
  }

  function YearlyMonitorStats({ monitorId }) {
    const currentYear = new Date().getFullYear();
    const [year, setYear] = useState(currentYear);
    const [stats, setStats] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [expanded, setExpanded] = useState(false);
    function loadStats(nextYear) {
      setLoading(true); setError('');
      api('/reports/yearly-stats', { method: 'POST', body: { monitor_ids: [monitorId], year: nextYear || year }, timeout: 30000 })
        .then((res) => { setStats(res); setLoading(false); })
        .catch((err) => { setError(err.message || 'Could not calculate yearly statistics.'); setLoading(false); });
    }
    useEffect(() => { setExpanded(false); loadStats(currentYear); }, [monitorId]);
    const months = (stats && Array.isArray(stats.months)) ? stats.months : [];
    const hasMonthlyRows = months.some((month) => Number(month.total_checks || 0) > 0);
    return el(PanelCard, { title: 'Yearly availability', actions: el('div', { className: 'sg-inline-actions' },
      el('input', { className: 'sg-year-input', type: 'number', min: 2000, max: 2100, value: year, onChange: (e) => setYear(Number(e.target.value) || currentYear) }),
      el(Button, { variant: 'secondary', onClick: () => loadStats(year), disabled: loading }, loading ? 'Calculating...' : 'Refresh')
    ) },
      loading ? el(LoadingSkeleton, { rows: 2 }) : error ? el('div', { className: 'sg-inline-error' }, error) :
      el('div', { className: 'sg-yearly-stats' },
        stats && stats.annual ? el('div', { className: 'sg-report-meta sg-yearly-meta' },
          el('span', null, `Rok: ${stats.year}`),
          el('span', null, `Average availability: ${stats.annual.uptime === null || stats.annual.uptime === undefined ? '-' : percent(stats.annual.uptime)}`),
          el('span', null, `Monthly minimum: ${stats.annual.min_uptime === null || stats.annual.min_uptime === undefined ? '-' : percent(stats.annual.min_uptime)}`),
          el('span', null, `Failed checks: ${stats.annual.failed_checks || 0} / ${stats.annual.total_checks || 0}`)
        ) : null,
        months.length ? el('div', { className: 'sg-yearly-toggle-row' },
          el('span', null, 'Months are collapsed by default to keep the monitor view compact.'),
          el(Button, { variant: 'secondary', onClick: () => setExpanded(!expanded), disabled: !hasMonthlyRows }, expanded ? 'Hide months' : 'Show months')
        ) : null,
        expanded && months.length ? el('div', { className: 'sg-table-wrap' }, el('table', { className: 'sg-table sg-yearly-table' },
          el('thead', null, el('tr', null,
            el('th', null, 'Month'),
            el('th', null, 'Availability'),
            el('th', null, 'Minimum'),
            el('th', null, 'Avg. response'),
            el('th', null, 'Failed checks'),
            el('th', null, 'Incidents')
          )),
          el('tbody', null, months.map((month) => el('tr', { key: month.month, className: month.uptime !== null && month.uptime < 100 ? 'is-bad' : '' },
            el('td', null, el('strong', null, month.label || month.month)),
            el('td', null, month.uptime === null || month.uptime === undefined ? '-' : percent(month.uptime)),
            el('td', null, month.min_uptime === null || month.min_uptime === undefined ? '-' : percent(month.min_uptime)),
            el('td', null, month.avg_response === null || month.avg_response === undefined ? '-' : ms(month.avg_response)),
            el('td', null, `${month.failed_checks || 0} / ${month.total_checks || 0}`),
            el('td', null, month.incidents || 0)
          )))
        )) : null,
        !months.length ? el(EmptyState, { title: 'No yearly data', text: 'Statistics will appear after measurements are stored in history.' }) : null
      )
    );
  }

  function MonitorDetailsView({ id, onBack }) {
    const load = useLoad(() => api(`/monitors/${id}`), [id]);
    const [toast, setToast] = useState(null);
    const m = load.data;
    function doAction(path, label) {
      api(`/monitors/${id}/${path}`, { method: 'POST' }).then(() => { setToast({ message: label, type: 'success' }); load.load().catch(() => {}); }).catch((e) => setToast({ message: e.message, type: 'error' }));
    }
    const exportUrl = `${apiRoot}/export/checks/${id}?_wpnonce=${encodeURIComponent(cfg.nonce || '')}`;
    return el(Layout, {
      current: 'monitors',
      title: m ? m.name : 'Monitor details',
      subtitle: m ? m.url : 'Loading monitor details…',
      actions: [
        el(Button, { key: 'back', variant: 'secondary', onClick: onBack }, 'Back'),
        el(Button, { key: 'check', onClick: () => doAction('check-now', 'Check completed.'), icon: '↻' }, 'Check now'),
        m ? el(Button, { key: 'reset', variant: 'secondary', onClick: () => window.confirm('Reset uptime history for this monitor and set it to 100%?') ? doAction('reset-uptime', 'Uptime reset to 100%.') : null }, 'Reset uptime') : null,
        m ? el(Button, { key: 'pause', variant: 'secondary', onClick: () => doAction(m.status === 'PAUSED' ? 'resume' : 'pause', 'Status changed.') }, m.status === 'PAUSED' ? 'Resume' : 'Pause') : null,
      ],
    },
      el(Toast, { toast, onClose: () => setToast(null) }),
      load.loading || !m ? el(LoadingSkeleton, { rows: 6 }) : null,
      m ? el('div', { className: 'sg-stat-grid compact sg-monitor-detail-stats' },
        el(StatCard, { title: 'Current status', value: m.status, hint: m.required_keyword ? 'HTTP + keyword' : 'HTTP status code' }),
        el(StatCard, { title: 'Uptime 24h', value: percent(m.uptime_24h), hint: 'last 24 hours' }),
        el(StatCard, { title: 'Uptime 7d', value: percent(m.uptime_7d), hint: 'last 7 days' }),
        el(StatCard, { title: 'Uptime 30d', value: percent(m.uptime_30d), hint: 'last 30 days' }),
        el(StatCard, { title: 'Avg. response time', value: ms(m.avg_response_24h), hint: 'last 24 hours' }),
        el(StatCard, { title: 'Last checked', value: shortDate(m.last_checked_at), hint: 'server time' })
      ) : null,
      m ? el(PanelCard, { title: 'Uptime history' }, el(UptimeBars, { checks: m.checks, status: m.status, uptime: m.uptime_30d })) : null,
      m ? el(YearlyMonitorStats, { monitorId: m.id }) : null,
      m ? el(PanelCard, { title: 'Response time chart', actions: el(Button, { variant: 'secondary', href: exportUrl, target: '_blank' }, 'Export CSV') }, el(ResponseChart, { checks: m.checks || [] })) : null,
      m ? el(PanelCard, { title: 'Content check', actions: el(Button, { variant: 'secondary', onClick: () => doAction('check-now', 'Content check completed.') }, 'Check now') }, el(InfoGrid, { rows: [['Content check', m.required_keyword ? 'Active - GET body check' : 'Disabled'], ['Required keyword', m.required_keyword || '-'], ['Latest content status', m.required_keyword ? autoCheckValue(m.content_last_status, m.content_last_checked_at) : 'Disabled'], ['Last checked', m.content_last_checked_at], ['Error', m.content_error_message]] })) : null,
      m ? el('div', { className: 'sg-grid two' },
        el(PanelCard, { title: 'Domain', actions: el(Button, { variant: 'secondary', onClick: () => doAction('check-domain', 'Domain checked.') }, 'Check domain now') }, el(InfoGrid, { rows: [['Domain', autoCheckValue(m.domain_name, m.domain_last_checked_at)], ['Expires', autoCheckValue(m.domain_expires_at, m.domain_last_checked_at)], ['Days until expiration', autoCheckValue(m.domain_days_left, m.domain_last_checked_at)], ['Status', autoCheckValue(m.domain_status, m.domain_last_checked_at)], ['Last checked', m.domain_last_checked_at], ['Error', m.domain_error_message]] })),
        el(PanelCard, { title: 'SSL', actions: el(Button, { variant: 'secondary', onClick: () => doAction('check-ssl', 'SSL checked.') }, 'Check SSL now') }, el(InfoGrid, { rows: [['Status', autoCheckValue(m.ssl_status, m.ssl_last_checked_at)], ['Expires', autoCheckValue(m.ssl_expires_at, m.ssl_last_checked_at)], ['Days until expiration', autoCheckValue(m.ssl_days_left, m.ssl_last_checked_at)], ['Issuer', autoCheckValue(m.ssl_issuer, m.ssl_last_checked_at)], ['Subject', autoCheckValue(m.ssl_subject, m.ssl_last_checked_at)], ['Last checked', m.ssl_last_checked_at], ['Error', m.ssl_error_message]] }))
      ) : null,
      m ? el('div', { className: 'sg-grid two' }, el(PanelCard, { title: 'Incidents' }, el(IncidentList, { incidents: m.incidents || [] })), el(PanelCard, { title: 'Alerts log' }, el(AlertList, { alerts: m.alerts || [] }))) : null,
      m ? el(PanelCard, { title: 'Check history' }, el(CheckTable, { checks: m.checks || [] })) : null
    );
  }

  function InfoGrid({ rows }) {
    return el('dl', { className: 'sg-info-grid' }, rows.map(([k, v]) => [el('dt', { key: `${k}-dt` }, k), el('dd', { key: `${k}-dd` }, fmt(v))]));
  }

  function CheckTable({ checks }) {
    if (!checks || !checks.length) return el(EmptyState, { title: 'No checks', text: 'History will appear after the checker runs.' });
    return el('div', { className: 'sg-table-wrap' }, el('table', { className: 'sg-table' },
      el('thead', null, el('tr', null, el('th', null, 'Status'), el('th', null, 'Code'), el('th', null, 'Response'), el('th', null, 'Error'), el('th', null, 'Checked'))),
      el('tbody', null, checks.map((c) => el('tr', { key: c.id },
        el('td', null, el(StatusBadge, { status: c.status })),
        el('td', null, fmt(c.status_code)),
        el('td', null, ms(c.response_time)),
        el('td', null, el('small', null, fmt(c.error_message))),
        el('td', null, shortDate(c.checked_at))
      )))
    ));
  }

  function IncidentList({ incidents }) {
    if (!incidents || !incidents.length) return el(EmptyState, { title: 'No incidents', text: 'No outages detected yet.' });
    return el('div', { className: 'sg-card-list' }, incidents.map((i) => el('article', { key: i.id },
      el('div', null, el('strong', null, i.monitor_name || `Monitor #${i.monitor_id}`), el('p', null, i.reason || '-'), el('small', null, `${shortDate(i.started_at)}${i.resolved_at ? ' - ' + shortDate(i.resolved_at) : ''}`)),
      el(StatusBadge, { status: i.status })
    )));
  }

  function AlertList({ alerts }) {
    if (!alerts || !alerts.length) return el(EmptyState, { title: 'No alerts', text: 'No alert e-mails have been logged yet.' });
    return el('div', { className: 'sg-card-list' }, alerts.map((a) => el('article', { key: a.id },
      el('div', null, el('strong', null, `${a.alert_type || 'alert'} / ${a.alert_level || 'info'}`), el('p', null, a.message || '-'), el('small', null, `${a.monitor_name || ''} • ${a.sent_to || ''}`)),
      el('time', null, shortDate(a.sent_at))
    )));
  }

  function IncidentsView() {
    const [status, setStatus] = useState('');
    const [monitorId, setMonitorId] = useState('');
    const [monitors, setMonitors] = useState([]);
    const load = useLoad(() => api(`/incidents?status=${encodeURIComponent(status)}&monitor_id=${encodeURIComponent(monitorId)}`), []);
    useEffect(() => { api('/monitors').then(setMonitors).catch(() => {}); }, []);
    return el(Layout, { current: 'incidents', title: 'Incidents', subtitle: 'Active and resolved failures with duration history.' },
      el('div', { className: 'sg-monitor-toolbar compact' },
        el('select', { value: monitorId, onChange: (e) => setMonitorId(e.target.value) }, el('option', { value: '' }, 'All monitors'), monitors.map((m) => el('option', { key: m.id, value: m.id }, m.name))),
        el('select', { value: status, onChange: (e) => setStatus(e.target.value) }, el('option', { value: '' }, 'All statuses'), el('option', { value: 'active' }, 'Active'), el('option', { value: 'resolved' }, 'Resolved')),
        el(Button, { onClick: () => load.load().catch(() => {}) }, 'Filter')
      ),
      load.loading ? el(LoadingSkeleton, { rows: 8 }) : el(PanelCard, { title: 'Incident timeline' }, el(IncidentList, { incidents: load.data || [] }))
    );
  }

  function DomainsView() {
    return el(ExpiryView, { type: 'domain', title: 'Domains', subtitle: 'Domain expiration dates, RDAP/WHOIS statuses and quick manual checks.' });
  }

  function SSLView() {
    return el(ExpiryView, { type: 'ssl', title: 'SSL', subtitle: 'HTTPS certificates, issuer, expiration date and warning thresholds.' });
  }

  function ExpiryView({ type, title, subtitle }) {
    const [filter, setFilter] = useState('');
    const [toast, setToast] = useState(null);
    const load = useLoad(() => api('/monitors'), []);
    const rows = useMemo(() => {
      let arr = (load.data || []).filter((m) => type === 'domain' ? m.type === 'http' : String(m.url || '').startsWith('https://'));
      if (filter === 'expiring') arr = arr.filter((m) => ['WARNING', 'HIGH_WARNING', 'CRITICAL'].includes(type === 'domain' ? m.domain_status : m.ssl_status));
      if (filter === 'expired') arr = arr.filter((m) => (type === 'domain' ? m.domain_status : m.ssl_status) === 'EXPIRED');
      if (filter === 'unknown') arr = arr.filter((m) => !m[type + '_status'] || m[type + '_status'] === 'UNKNOWN');
      return arr;
    }, [load.data, filter, type]);
    function check(m) {
      api(`/monitors/${m.id}/check-${type === 'domain' ? 'domain' : 'ssl'}`, { method: 'POST' }).then(() => { setToast({ message: `${title}: checked ${m.name}.`, type: 'success' }); load.load().catch(() => {}); }).catch((e) => setToast({ message: e.message, type: 'error' }));
    }
    return el(Layout, { current: type === 'domain' ? 'domains' : 'ssl', title, subtitle },
      el(Toast, { toast, onClose: () => setToast(null) }),
      el('div', { className: 'sg-monitor-toolbar compact' },
        el('select', { value: filter, onChange: (e) => setFilter(e.target.value) }, el('option', { value: '' }, 'All'), el('option', { value: 'expiring' }, 'Expiring'), el('option', { value: 'expired' }, 'Expired'), el('option', { value: 'unknown' }, 'Unknown')),
        el(Button, { onClick: () => load.load().catch(() => {}) }, 'Refresh')
      ),
      load.loading ? el(LoadingSkeleton, { rows: 8 }) : el('div', { className: 'sg-expiry-list' }, rows.length ? rows.map((m) => el('article', { key: m.id, className: 'sg-expiry-row' },
        el('div', null, el('strong', null, m.name), el('small', null, type === 'domain' ? fmt(m.domain_name || m.url) : fmt(m.url))),
        el(StatusBadge, { status: type === 'domain' ? m.domain_status : m.ssl_status }),
        el('div', null, el('span', null, type === 'domain' ? (m.domain_last_checked_at ? shortDate(m.domain_expires_at) : 'Waiting for automatic check') : (m.ssl_last_checked_at ? shortDate(m.ssl_expires_at) : 'Waiting for automatic check')), el('small', null, `${type === 'domain' ? autoCheckValue(m.domain_days_left, m.domain_last_checked_at) : autoCheckValue(m.ssl_days_left, m.ssl_last_checked_at)} days left`)),
        type === 'ssl' ? el('div', null, el('span', null, autoCheckValue(m.ssl_issuer, m.ssl_last_checked_at)), el('small', null, autoCheckValue(m.ssl_subject, m.ssl_last_checked_at))) : el('div', null, el('span', null, 'Last check'), el('small', null, m.domain_last_checked_at ? shortDate(m.domain_last_checked_at) : 'Not checked yet - will be checked automatically by cron')),
        el(Button, { variant: 'secondary', onClick: () => check(m) }, 'Check now')
      )) : el(EmptyState, { title: 'No rows', text: 'Nothing matches the selected filter.' }))
    );
  }

  function AlertsView() {
    const [monitorId, setMonitorId] = useState('');
    const [monitors, setMonitors] = useState([]);
    const load = useLoad(() => api(`/alerts?monitor_id=${encodeURIComponent(monitorId)}`), []);
    useEffect(() => { api('/monitors').then(setMonitors).catch(() => {}); }, []);
    return el(Layout, { current: 'alerts', title: 'Alerts', subtitle: 'Sent email notification log and alert thresholds.' },
      el('div', { className: 'sg-monitor-toolbar compact' },
        el('select', { value: monitorId, onChange: (e) => setMonitorId(e.target.value) }, el('option', { value: '' }, 'All monitors'), monitors.map((m) => el('option', { key: m.id, value: m.id }, m.name))),
        el(Button, { onClick: () => load.load().catch(() => {}) }, 'Filter')
      ),
      load.loading ? el(LoadingSkeleton, { rows: 8 }) : el(PanelCard, { title: 'Alerts log' }, el(AlertList, { alerts: load.data || [] }))
    );
  }

  function HistoryView() {
    const [monitors, setMonitors] = useState([]);
    const [monitorId, setMonitorId] = useState('');
    const checks = useLoad(() => monitorId ? api(`/checks/${monitorId}`) : Promise.resolve([]), [monitorId]);
    useEffect(() => { api('/monitors', { timeout: 15000 }).then((m) => { setMonitors(m); if (m[0]) setMonitorId(String(m[0].id)); }).catch(() => {}); }, []);
    return el(Layout, { current: 'history', title: 'Check history', subtitle: 'Full check list for the selected monitor.' },
      el('div', { className: 'sg-monitor-toolbar compact' }, monitors.length ? el('select', { value: monitorId, onChange: (e) => setMonitorId(e.target.value) }, monitors.map((m) => el('option', { key: m.id, value: m.id }, m.name))) : el('span', null, 'No monitors'), monitorId ? el(Button, { href: `${apiRoot}/export/checks/${monitorId}?_wpnonce=${encodeURIComponent(cfg.nonce || '')}`, target: '_blank', variant: 'secondary' }, 'Export CSV') : null),
      checks.loading ? el(LoadingSkeleton, { rows: 8 }) : el(PanelCard, { title: 'Checks' }, el(CheckTable, { checks: checks.data || [] }))
    );
  }

  function parseThresholds(value) {
    const src = Array.isArray(value) ? value : String(value || '30,14,7,1').split(/[;,\s]+/);
    const values = src.map((v) => parseInt(v, 10)).filter((v) => Number.isFinite(v) && v >= 1 && v <= 365);
    return Array.from(new Set(values)).sort((a, b) => b - a);
  }

  function ThresholdEditor({ label, value, onChange, enabled, onEnabledChange }) {
    const [draft, setDraft] = useState('');
    const values = parseThresholds(value);
    function commit(next) { onChange(parseThresholds(next).join(',')); }
    function add() {
      const n = parseInt(draft, 10);
      if (!Number.isFinite(n) || n < 1 || n > 365) return;
      commit(values.concat([n]));
      setDraft('');
    }
    function remove(v) { commit(values.filter((item) => item !== v)); }
    return el('div', { className: 'sg-threshold-editor' },
      el('div', { className: 'sg-setting-row' },
        el('div', null, el('strong', null, label), el('small', null, 'Email alerts will be sent once per threshold per monitor.')),
        el('label', { className: 'sg-switch' }, el('input', { type: 'checkbox', checked: !!enabled, onChange: (e) => onEnabledChange(e.target.checked) }), el('span', null))
      ),
      el('div', { className: 'sg-threshold-pills' }, values.map((v) => el('button', { type: 'button', key: v, onClick: () => remove(v), title: 'Remove threshold' }, `${v} days`, el('span', null, '×')))),
      el('div', { className: 'sg-add-threshold' },
        el('input', { type: 'number', min: 1, max: 365, placeholder: 'e.g. 60', value: draft, onChange: (e) => setDraft(e.target.value), onKeyDown: (e) => { if (e.key === 'Enter') { e.preventDefault(); add(); } } }),
        el(Button, { variant: 'secondary', onClick: add }, 'Add threshold')
      )
    );
  }

  function SettingsSection({ title, description, children }) {
    return el('section', { className: 'sg-settings-section' },
      el('header', null, el('h2', null, title), description ? el('p', null, description) : null),
      el('div', { className: 'sg-settings-body' }, children)
    );
  }

  function ReportsView() {
    const reportPerPage = 10;
    const [reportsPage, setReportsPage] = useState(1);
    const [logsPage, setLogsPage] = useState(1);
    const load = useLoad(() => Promise.all([
      api(`/reports?page=${reportsPage}&per_page=${reportPerPage}`),
      api('/reports/schedules'),
      api(`/reports/send-log?page=${logsPage}&per_page=${reportPerPage}`),
      api('/monitors', { timeout: 15000 }),
      api('/groups?lite=1')
    ]).then(([reports, schedules, sendLog, monitors, groups]) => ({ reports, schedules, sendLog, monitors, groups })), [reportsPage, logsPage]);
    const [toast, setToast] = useState(null);
    const [form, setForm] = useState(null);
    const [saving, setSaving] = useState(false);
    const [preview, setPreview] = useState(null);
    const [initialized, setInitialized] = useState(false);
    const defaultEmail = (cfg.currentUser && cfg.currentUser.email) || '';
    function blankSchedule() {
      return { title: 'Monthly report', enabled: false, emails: defaultEmail, day: 1, time: '09:00', monitor_ids: [], group_ids: [] };
    }
    useEffect(() => {
      if (load.data && !initialized) {
        const schedules = load.data.schedules || [];
        const initial = Object.assign(blankSchedule(), schedules[0] || {});
        setForm(initial);
        setInitialized(true);
      }
    }, [load.data, initialized]);
    function set(key, value) { setForm(Object.assign({}, form || blankSchedule(), { [key]: value })); }
    function boolVal(v) { return v === true || v === 1 || v === '1'; }
    function selectedList(key) { return (form && Array.isArray(form[key])) ? form[key] : []; }
    function toggleId(key, id) {
      const list = selectedList(key);
      set(key, list.includes(id) ? list.filter((x) => x !== id) : list.concat(id));
    }
    function editSchedule(schedule) {
      const next = Object.assign(blankSchedule(), schedule || {});
      setForm(next);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    function newSchedule() {
      const blank = blankSchedule();
      setForm(blank);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }
    function save(e) {
      e.preventDefault();
      setSaving(true);
      const body = Object.assign(blankSchedule(), form || {});
      const path = body.id ? `/reports/schedules/${encodeURIComponent(body.id)}` : '/reports/schedules';
      api(path, { method: body.id ? 'PUT' : 'POST', body })
        .then((schedule) => {
          setSaving(false);
          setForm(schedule);
          setToast({ message: 'Scheduled report saved.', type: 'success' });
          return load.load();
        })
        .then((data) => {
          if (data && data.schedules && form && form.id) {
            const refreshed = data.schedules.find((s) => s.id === form.id);
            if (refreshed) setForm(refreshed);
          }
        })
        .catch((err) => { setSaving(false); setToast({ message: err.message || 'Could not save the report.', type: 'error' }); });
    }
    function sendNow(schedule) {
      const target = Object.assign(blankSchedule(), schedule || form || {});
      const emails = String(target.emails || '').trim();
      if (!emails) {
        setToast({ message: 'Provide at least one report recipient email address.', type: 'error' });
        return;
      }
      setSaving('sending');
      // Sending uses the current form data. This allows email, group or monitor changes
      // without separately clicking "Save report" before a test delivery.
      api('/reports/send-now', { method: 'POST', body: target, timeout: 30000 })
        .then((res) => {
          const recipients = Array.isArray(res && res.recipients) ? res.recipients.join(', ') : emails;
          setSaving(false);
          setToast({
            message: res && res.sent
              ? `Report sent to: ${recipients}`
              : 'The report was generated, but WordPress/wp_mail did not confirm delivery. Check SMTP configuration or mail logs.',
            type: res && res.sent ? 'success' : 'error'
          });
          load.load().catch(() => {});
        })
        .catch((err) => {
          setSaving(false);
          setToast({ message: (err && err.message) ? err.message : 'Could not send the report. Check email recipients, selected monitors and SMTP.', type: 'error' });
        });
    }
    function previewReport(schedule) {
      const target = Object.assign(blankSchedule(), schedule || form || {});
      setSaving('preview');
      api('/reports/preview', { method: 'POST', body: target, timeout: 30000 })
        .then((res) => { setSaving(false); setPreview(res); })
        .catch((err) => { setSaving(false); setToast({ message: err.message || 'Could not generate the report preview.', type: 'error' }); });
    }
    function removeSchedule(schedule) {
      if (!schedule || !schedule.id) return;
      if (!window.confirm(`Delete scheduled report "${schedule.title || 'unnamed'}"? Sent report history will be kept.`)) return;
      setSaving(true);
      api(`/reports/schedules/${encodeURIComponent(schedule.id)}`, { method: 'DELETE' })
        .then(() => { setSaving(false); setToast({ message: 'Scheduled report deleted.', type: 'success' }); setForm(blankSchedule()); setInitialized(false); load.load().catch(() => {}); })
        .catch((err) => { setSaving(false); setToast({ message: err.message || 'Could not delete the report.', type: 'error' }); });
    }
    function createSchedulesFromGroups() {
      const schedules = (load.data && load.data.schedules) || [];
      const groups = (load.data && load.data.groups) || [];
      if (!groups.length) {
        setToast({ message: 'Create groups/projects first.', type: 'error' });
        return;
      }
      const missing = groups.filter((g) => !schedules.some((s) => Array.isArray(s.group_ids) && s.group_ids.length === 1 && s.group_ids.includes(g.id)));
      if (!missing.length) {
        setToast({ message: 'A separate scheduled report already exists for each group.', type: 'success' });
        return;
      }
      setSaving(true);
      Promise.all(missing.map((g) => api('/reports/schedules', { method: 'POST', body: {
        title: `Monthly report - ${g.name}`,
        enabled: false,
        emails: (form && form.emails) || defaultEmail,
        day: 1,
        time: '09:00',
        group_ids: [g.id],
        monitor_ids: [],
      } }))).then(() => {
        setSaving(false);
        setToast({ message: `Created ${missing.length} scheduled reports for groups. They are disabled until emails are filled in and delivery is enabled.`, type: 'success' });
        setInitialized(false);
        load.load().catch(() => {});
      }).catch((err) => { setSaving(false); setToast({ message: err.message || 'Could not create reports for groups.', type: 'error' }); });
    }
    const reportsPayload = (load.data && load.data.reports) || { items: [], total: 0, page: reportsPage, per_page: reportPerPage, total_pages: 1 };
    const sendLogPayload = (load.data && load.data.sendLog) || { items: [], total: 0, page: logsPage, per_page: reportPerPage, total_pages: 1 };
    const reports = Array.isArray(reportsPayload) ? reportsPayload : (reportsPayload.items || []);
    const reportsMeta = Array.isArray(reportsPayload) ? { total: reports.length, page: 1, per_page: reportPerPage, total_pages: 1 } : reportsPayload;
    const sendLog = Array.isArray(sendLogPayload) ? sendLogPayload : (sendLogPayload.items || []);
    const sendLogMeta = Array.isArray(sendLogPayload) ? { total: sendLog.length, page: 1, per_page: reportPerPage, total_pages: 1 } : sendLogPayload;
    const reportsTotal = Number(reportsMeta.total || reports.length);
    const sendLogTotal = Number(sendLogMeta.total || sendLog.length);
    const schedules = (load.data && load.data.schedules) || [];
    const monitors = (load.data && load.data.monitors) || [];
    const groups = (load.data && load.data.groups) || [];
    const schedule = form || blankSchedule();
    const selectedIds = selectedList('monitor_ids');
    const selectedGroupIds = selectedList('group_ids');
    const enabledCount = schedules.filter((s) => boolVal(s.enabled)).length;
    const actions = [
      el(Button, { key: 'new-report', onClick: newSchedule, variant: 'secondary', icon: '+' }, 'New scheduled report'),
      el(Button, { key: 'group-reports', onClick: createSchedulesFromGroups, variant: 'secondary', disabled: !!saving }, 'Create from groups')
    ];
    return el(Layout, { current: 'reports', title: 'Reports', subtitle: 'Scheduled monthly reports for groups/projects with full editing of emails, scope and schedule.', actions },
      el(Toast, { toast, onClose: () => setToast(null) }),
      preview ? el(Modal, { title: 'Report preview', onClose: () => setPreview(null) },
        el('div', { className: 'sg-preview-meta' },
          el('strong', null, preview.title || 'Report'),
          el('span', null, `${preview.date_from || ''} - ${preview.date_to || ''}`),
          el('span', null, `Recipients: ${Array.isArray(preview.recipients) && preview.recipients.length ? preview.recipients.join(', ') : '-'}`),
          el('span', null, `Monitors: ${preview.monitor_count || 0}`)
        ),
        el('iframe', { className: 'sg-report-preview-frame', srcDoc: preview.html || '' })
      ) : null,
      load.error ? el(PanelCard, { title: 'Report loading error' }, el('p', { className: 'sg-error' }, load.error), el(Button, { variant: 'secondary', onClick: () => load.load() }, 'Try again')) : (load.loading || !form) ? el(LoadingSkeleton, { rows: 6 }) : el('div', { className: 'sg-reports-page' },
        el('div', { className: 'sg-report-summary' },
          el('article', null, el('strong', null, schedules.length), el('span', null, 'scheduled reports')),
          el('article', null, el('strong', null, enabledCount), el('span', null, 'active')),
          el('article', null, el('strong', null, groups.length), el('span', null, 'groups/projects')),
          el('article', null, el('strong', null, reportsTotal), el('span', null, 'wygenerowanych')),
          el('article', null, el('strong', null, sendLogTotal), el('span', null, 'delivery logs'))
        ),
        el('div', { className: 'sg-grid two sg-reports-layout' },
          el(PanelCard, { title: schedule.id ? 'Edit scheduled report' : 'New scheduled report' }, el('form', { className: 'sg-form', onSubmit: save },
            el('label', { className: 'sg-check' },
              el('input', { type: 'checkbox', checked: boolVal(schedule.enabled), onChange: (e) => set('enabled', e.target.checked) }),
              el('span', null, 'Enable automatic delivery for this report')
            ),
            el('div', { className: 'sg-form-grid' },
              el(Field, { label: 'Report / project name', hint: 'E.g. "Monthly uptime", "Client ABC", "Main store".' },
                el('input', { value: schedule.title || '', onChange: (e) => set('title', e.target.value), placeholder: 'Monthly report - project name' })
              ),
              el(Field, { label: 'Email recipients', hint: 'Separate multiple addresses with a comma, semicolon or new line.' },
                el('textarea', { className: 'sg-report-emails', rows: 3, value: schedule.emails || '', onChange: (e) => set('emails', e.target.value), placeholder: 'admin@example.com, client@example.com' })
              ),
              el(Field, { label: 'Day of month', hint: 'Range 1-28 so the report works every month.' },
                el('input', { type: 'number', min: 1, max: 28, value: schedule.day || 1, onChange: (e) => set('day', Number(e.target.value)) })
              ),
              el(Field, { label: 'Delivery hour', hint: 'Based on WordPress time.' },
                el('input', { type: 'time', value: schedule.time || '09:00', onChange: (e) => set('time', e.target.value) })
              ),
            ),
            el('div', { className: 'sg-checkbox-list sg-report-monitors' },
              el('strong', null, 'Groups / projects in report'),
              el('small', null, selectedGroupIds.length ? `${selectedGroupIds.length} selected groups - ${monitorCountLabel(totalMonitorsForGroups(groups, selectedGroupIds))} in selected groups` : 'Select a group/project for the report. Empty scope means the report has no scope and will show 0 monitors.'),
              groups.length ? groups.map((g) => el('label', { key: g.id },
                el('input', { type: 'checkbox', checked: selectedGroupIds.includes(g.id), onChange: () => toggleId('group_ids', g.id) }),
                el('span', null, `${g.name} - ${monitorCountLabel(g.monitors_count || 0)}`)
              )) : el('small', null, 'No groups created.')
            ),
            el('div', { className: 'sg-checkbox-list sg-report-monitors' },
              el('strong', null, 'Additional individual monitors'),
              el('small', null, selectedIds.length ? `${selectedIds.length} additionally selected monitors` : 'Optional - add specific monitors outside the selected groups.'),
              monitors.length ? monitors.map((m) => el('label', { key: m.id },
                el('input', { type: 'checkbox', checked: selectedIds.includes(m.id), onChange: () => toggleId('monitor_ids', m.id) }),
                el('span', null, `${m.name}${m.group_name ? ` · ${m.group_name}` : ''}`)
              )) : el('small', null, 'No monitors.')
            ),
            el('div', { className: 'sg-report-meta' },
              el('span', null, `Scope: ${schedule.scope_label || (selectedGroupIds.length || selectedIds.length ? 'selected items' : 'no selected scope')}`),
              selectedGroupIds.length ? el('span', null, `Monitors in selected groups: ${monitorCountLabel(totalMonitorsForGroups(groups, selectedGroupIds))}`) : null,
              el('span', null, `Next delivery: ${schedule.next_run_hint || 'after saving'}`),
              el('span', null, `Last sent: ${schedule.last_sent_at ? shortDate(schedule.last_sent_at) : '-'}`)
            ),
            el('div', { className: 'sg-form-actions' },
              el(Button, { type: 'submit', disabled: !!saving }, saving === true ? 'Saving...' : 'Save report'),
              el(Button, { variant: 'secondary', onClick: () => previewReport(schedule), disabled: !!saving }, saving === 'preview' ? 'Generating...' : 'Report preview'),
              el(Button, { variant: 'secondary', onClick: () => sendNow(schedule), disabled: !!saving }, saving === 'sending' ? 'Sending...' : 'Send now'),
              schedule.id ? el(Button, { variant: 'danger', onClick: () => removeSchedule(schedule), disabled: !!saving }, 'Delete') : null
            ),
            el('p', { className: 'sg-help-text' }, 'Each scheduled report has its own email recipients, groups/projects, additional monitors and schedule. The report covers the previous calendar month.')
          )),
          el(PanelCard, { title: 'Scheduled reports' }, schedules.length ? el('div', { className: 'sg-report-schedule-list' }, schedules.map((s) => el('button', { key: s.id, type: 'button', className: `sg-report-schedule ${schedule.id === s.id ? 'active' : ''}`, onClick: () => editSchedule(s) },
            el('span', { className: 'sg-report-title-row' }, el('strong', null, s.title || 'Monthly report'), el('em', { className: boolVal(s.enabled) ? 'is-on' : 'is-off' }, boolVal(s.enabled) ? 'ON' : 'OFF')),
            el('small', null, s.emails || 'No email recipients'),
            el('span', null, s.scope_label || 'No scope selected'),
            el('span', null, `W raporcie: ${monitorCountLabel(s.resolved_monitor_count || 0)}`),
            el('span', null, `Next: ${s.next_run_hint || '-'}`)
          ))) : el(EmptyState, { title: 'No scheduled reports', text: 'Create a report manually or use the "Create from groups" button.' }))
        ),
        el(PanelCard, { title: 'Generated report history' }, reports.length ? el('div', { className: 'sg-paginated-list' },
          el('div', { className: 'sg-simple-list' }, reports.map((r) => el('article', { key: r.id },
            el('strong', null, r.title),
            el('span', null, `${r.date_from || ''} - ${r.date_to || ''}`),
            el('small', null, r.public_enabled ? 'Public link enabled' : 'Email/private report')
          ))),
          el(Pagination, { meta: reportsMeta, onPageChange: setReportsPage })
        ) : el(EmptyState, { title: 'No history', text: 'History will appear here after the first automatic or manual send.' })),
        el(PanelCard, { title: 'Email delivery log' }, sendLog.length ? el('div', { className: 'sg-paginated-list' },
          el('div', { className: 'sg-simple-list' }, sendLog.map((log, i) => el('article', { key: `${log.sent_at || i}-${i}` },
            el('strong', null, `${log.sent ? 'Sent' : 'Delivery error'} - ${log.schedule_title || 'Monthly report'}`),
            el('span', null, `${log.sent_at || '-'} | ${log.period || ''} | ${monitorCountLabel(log.monitor_count || 0)} | availability: ${log.avg_uptime !== undefined ? Number(log.avg_uptime).toFixed(2) + '%' : '-'}`),
            el('small', null, `${Array.isArray(log.recipients) ? log.recipients.join(', ') : ''}${log.message ? ` - ${log.message}` : ''}`)
          ))),
          el(Pagination, { meta: sendLogMeta, onPageChange: setLogsPage })
        ) : el(EmptyState, { title: 'No delivery logs', text: 'Delivery status will appear after clicking "Send now" or after automatic delivery.' }))
      )
    );
  }

  function GroupsView() {
    const [groups, setGroups] = useState([]);
    const [monitors, setMonitors] = useState([]);
    const [toast, setToast] = useState(null);
    const [form, setForm] = useState({ name: '', slug: '', description: '', color: '#22c55e', client_name: '', monitors: [] });
    const [loading, setLoading] = useState(true);
    function load() {
      setLoading(true);
      Promise.all([api('/groups'), api('/monitors', { timeout: 15000 })]).then(([g, m]) => { setGroups(g || []); setMonitors(m || []); setLoading(false); }).catch((e) => { setToast({ message: e.message, type: 'error' }); setLoading(false); });
    }
    useEffect(load, []);
    function set(key, value) { setForm(Object.assign({}, form, { [key]: value })); }
    function reset() { setForm({ name: '', slug: '', description: '', color: '#22c55e', client_name: '', monitors: [] }); }
    function edit(g) { setForm({ id: g.id, name: g.name || '', slug: g.slug || '', description: g.description || '', color: g.color || '#22c55e', client_name: g.client_name || '', monitors: g.monitors || [] }); }
    function toggleMonitor(id) { const list = form.monitors || []; set('monitors', list.includes(id) ? list.filter((x) => x !== id) : list.concat(id)); }
    function save(e) {
      e.preventDefault();
      api(form.id ? `/groups/${form.id}` : '/groups', { method: form.id ? 'PUT' : 'POST', body: form }).then(() => { setToast({ message: 'Group saved.', type: 'success' }); reset(); load(); }).catch((err) => setToast({ message: err.message, type: 'error' }));
    }
    function remove(g) { if (!window.confirm(`Delete group "${g.name}"? Monitors will not be deleted.`)) return; api(`/groups/${g.id}`, { method: 'DELETE' }).then(() => { setToast({ message: 'Group deleted.', type: 'success' }); load(); }).catch((e) => setToast({ message: e.message, type: 'error' })); }
    return el(Layout, { current: 'groups', title: 'Groups', subtitle: 'Organize monitors by client, project or assignment.' },
      el(Toast, { toast, onClose: () => setToast(null) }),
      el('div', { className: 'sg-grid two' },
        el(PanelCard, { title: form.id ? 'Edit group' : 'New group' }, el('form', { className: 'sg-form', onSubmit: save },
          el('div', { className: 'sg-form-grid' },
            el(Field, { label: 'Group name' }, el('input', { required: true, value: form.name || '', onChange: (e) => setForm(Object.assign({}, form, { name: e.target.value, slug: form.slug || slugify(e.target.value) })) })),
            el(Field, { label: 'Slug' }, el('input', { value: form.slug || '', onChange: (e) => set('slug', slugify(e.target.value)) })),
            el(Field, { label: 'Client name' }, el('input', { value: form.client_name || '', onChange: (e) => set('client_name', e.target.value) })),
            el(Field, { label: 'Kolor' }, el('input', { type: 'color', value: form.color || '#22c55e', onChange: (e) => set('color', e.target.value) }))
          ),
          el(Field, { label: 'Description' }, el('textarea', { rows: 3, value: form.description || '', onChange: (e) => set('description', e.target.value) })),
          el('div', { className: 'sg-checkbox-list' }, el('strong', null, `Assigned monitors - ${monitorCountLabel((form.monitors || []).length)}`), monitors.map((m) => el('label', { key: m.id }, el('input', { type: 'checkbox', checked: (form.monitors || []).includes(m.id), onChange: () => toggleMonitor(m.id) }), el('span', null, m.name)))) ,
          el('div', { className: 'sg-form-actions' }, el(Button, { type: 'submit' }, 'Save group'), form.id ? el(Button, { variant: 'secondary', onClick: reset }, 'Cancel') : null)
        )),
        el(PanelCard, { title: 'Existing groups' }, loading ? el(LoadingSkeleton, { rows: 6 }) : groups.length ? el('div', { className: 'sg-card-list' }, groups.map((g) => el('article', { key: g.id },
          el('div', null, el('strong', null, g.name), el('p', null, g.description || g.client_name || '-'), el('small', null, `${monitorCountLabel(g.monitors_count || 0)} - uptime ${percent(g.avg_uptime || 0)} - avg ${ms(g.avg_response_time || 0)}`)),
          el('div', { className: 'sg-inline-actions' }, el(Button, { variant: 'ghost', onClick: () => edit(g) }, 'Edit'), el(Button, { variant: 'danger', onClick: () => remove(g) }, 'Delete'))
        ))) : el(EmptyState, { title: 'No groups', text: 'Create a group for a client, project or assignment.' }))
      )
    );
  }

  function SettingsView() {
    const [auditPage, setAuditPage] = useState(1);
    const load = useLoad(() => Promise.all([api('/settings'), api(`/audit-log?page=${auditPage}&per_page=10`)]).then(([settings, audit]) => Object.assign({}, settings, { audit })), [auditPage]);
    const [toast, setToast] = useState(null);
    const [testEmail, setTestEmail] = useState((cfg.currentUser && cfg.currentUser.email) || '');
    const [testingEmail, setTestingEmail] = useState(false);
    const settings = load.data;
    function boolVal(v) { return v === '1' || v === true || v === 1; }
    function set(key, value) { load.setData(Object.assign({}, settings, { [key]: value })); }
    function save(regenerate) {
      api('/settings', { method: 'PUT', body: Object.assign({}, settings, { regenerate_token: !!regenerate }) }).then((data) => { load.setData(data); setToast({ message: regenerate ? 'Token regenerated.' : 'Settings saved.', type: 'success' }); }).catch((e) => setToast({ message: e.message, type: 'error' }));
    }
    function sendTestEmail() {
      setTestingEmail(true);
      api('/reports/test-email', { method: 'POST', body: { email: testEmail }, timeout: 30000 })
        .then((res) => { setTestingEmail(false); setToast({ message: `${res.message || 'Test completed'} Sender: ${res.from_name || ''} <${res.from_email || ''}> Reply-To: ${res.reply_to ? 'yes' : 'no'}`, type: res.sent ? 'success' : 'error' }); })
        .catch((e) => { setTestingEmail(false); setToast({ message: e.message || 'Could not send the test email.', type: 'error' }); });
    }
    return el(Layout, { current: 'settings', title: 'Settings', subtitle: 'Configure notifications, domain/SSL thresholds, automatic checks and data retention.' },
      el(Toast, { toast, onClose: () => setToast(null) }),
      load.loading || !settings ? el(LoadingSkeleton, { rows: 6 }) : el('div', { className: 'sg-settings-layout' },
        el('div', { className: 'sg-settings-main' },
          el(SettingsSection, { title: 'General', description: 'Basic panel behavior and monitoring thresholds.' },
            el(Field, { label: 'Default SLOW threshold / ms' }, el('input', { type: 'number', min: 0, value: settings.default_response_threshold_ms || 3000, onChange: (e) => set('default_response_threshold_ms', Number(e.target.value)) })),
            el(Field, { label: 'Default accepted HTTP codes', hint: 'Used for new monitors. Example: 200-399 or 200,204,301,302,403.' }, el('input', { value: settings.default_accepted_status_codes || '200-399', onChange: (e) => set('default_accepted_status_codes', e.target.value), placeholder: '200-399' })),
            el(Field, { label: 'Default HTTP method' }, el('select', { value: settings.default_http_method || 'GET', onChange: (e) => set('default_http_method', e.target.value) },
              el('option', { value: 'GET' }, 'GET'),
              el('option', { value: 'HEAD' }, 'HEAD')
            )),
            el(Field, { label: 'Failure after consecutive failed checks', hint: 'Recommended: 2. A single temporary failure is stored in history but does not open an incident.' },
              el('select', { value: settings.failure_threshold || '2', onChange: (e) => set('failure_threshold', e.target.value) },
                el('option', { value: '1' }, '1 - immediately'),
                el('option', { value: '2' }, '2 - recommended'),
                el('option', { value: '3' }, '3 - conservative')
              )
            )
          ),
          el(SettingsSection, { title: 'Notifications', description: 'Choose where SiteGuard should send emails about failures, recoveries, domains and SSL.' },
            el('div', { className: 'sg-form-grid' },
              el(Field, { label: 'Default notification email' }, el('input', { type: 'email', value: settings.default_email || '', onChange: (e) => set('default_email', e.target.value) })),
              el(Field, { label: 'Additional recipients' }, el('input', { value: settings.additional_recipients || '', placeholder: 'admin@example.com, ops@example.com', onChange: (e) => set('additional_recipients', e.target.value) })),
              el(Field, { label: 'Email sender name' }, el('input', { value: settings.mail_from_name || '', placeholder: 'SiteGuard', onChange: (e) => set('mail_from_name', e.target.value) })),
              el(Field, { label: 'Sender email', hint: 'Optional. If empty, the plugin will use a technical address from the site domain.' }, el('input', { type: 'email', value: settings.mail_from_email || '', placeholder: 'siteguard@example.com', onChange: (e) => set('mail_from_email', e.target.value) }))
            ),
            el('label', { className: 'sg-check' }, el('input', { type: 'checkbox', checked: boolVal(settings.notifications_global), onChange: (e) => set('notifications_global', e.target.checked) }), el('span', null, 'Global email notifications')),
            el('label', { className: 'sg-check' }, el('input', { type: 'checkbox', checked: boolVal(settings.use_default_recipients), onChange: (e) => set('use_default_recipients', e.target.checked) }), el('span', null, 'Use default recipients when a monitor has no custom email')),
            el('p', { className: 'sg-help-text' }, 'Recovery notifications are sent automatically when a monitor returns to UP after a failure or slowdown.')
          ),
          el(SettingsSection, { title: 'Domain and SSL alert thresholds', description: 'Define how many days before expiration SiteGuard should send email alerts.' },
            el(ThresholdEditor, { label: 'Domain expiration alerts', value: settings.domain_alert_thresholds || '30,14,7,1', enabled: boolVal(settings.domain_alerts_enabled), onEnabledChange: (v) => set('domain_alerts_enabled', v), onChange: (v) => set('domain_alert_thresholds', v) }),
            el(ThresholdEditor, { label: 'SSL expiration alerts', value: settings.ssl_alert_thresholds || '30,14,7,1', enabled: boolVal(settings.ssl_alerts_enabled), onEnabledChange: (v) => set('ssl_alerts_enabled', v), onChange: (v) => set('ssl_alert_thresholds', v) }),
            el(Field, { label: 'Repeat expired alerts every X days' }, el('input', { type: 'number', min: 1, max: 30, value: settings.repeat_expired_alerts_days || 3, onChange: (e) => set('repeat_expired_alerts_days', Number(e.target.value)) }))
          ),
          el(SettingsSection, { title: 'Automatic checks', description: 'Define how often WP-Cron or server cron should refresh domain and SSL data.' },
            el('div', { className: 'sg-form-grid' },
              el(Field, { label: 'Domain check frequency / hours' }, el('input', { type: 'number', min: 6, max: 168, value: settings.domain_check_frequency_hours || 24, onChange: (e) => set('domain_check_frequency_hours', Number(e.target.value)) })),
              el(Field, { label: 'SSL check frequency / hours' }, el('input', { type: 'number', min: 6, max: 168, value: settings.ssl_check_frequency_hours || 24, onChange: (e) => set('ssl_check_frequency_hours', Number(e.target.value)) }))
            )
          ),
          el(SettingsSection, { title: 'Email delivery test', description: 'Quick diagnostics for wp_mail, sender and Reply-To without SMTP configuration.' },
            el('div', { className: 'sg-form-grid' },
              el(Field, { label: 'Test email address' }, el('input', { type: 'email', value: testEmail, onChange: (e) => setTestEmail(e.target.value), placeholder: 'test@example.com' })),
              el('div', { className: 'sg-form-actions sg-align-end' }, el(Button, { variant: 'secondary', onClick: sendTestEmail, disabled: testingEmail }, testingEmail ? 'Sending...' : 'Send test'))
            )
          ),
          el(SettingsSection, { title: 'Data retention', description: 'Keep the database under control by deleting older checks and alerts.' },
            el('div', { className: 'sg-form-grid' },
              el(Field, { label: 'Check retention / days' }, el('input', { type: 'number', min: 7, value: settings.retention_days || 90, onChange: (e) => set('retention_days', Number(e.target.value)) })),
              el(Field, { label: 'Alert retention / days' }, el('input', { type: 'number', min: 30, value: settings.alerts_retention_days || 180, onChange: (e) => set('alerts_retention_days', Number(e.target.value)) }))
            )
          ),
          el('div', { className: 'sg-settings-savebar' }, el(Button, { onClick: () => save(false) }, 'Save changes'))
        ),
        el('aside', { className: 'sg-settings-aside' },
          el(PanelCard, { title: 'External cron' }, el('p', null, 'The external cron token is not shown in the panel or passed to JavaScript. Generate a new token when needed and enter it in the server-side cron configuration.'), el('div', { className: 'sg-form-actions' }, el(Button, { variant: 'secondary', onClick: () => save(true) }, 'Generate new token'))),
          el(PanelCard, { title: 'Audit log' }, settings.audit && settings.audit.items && settings.audit.items.length ? el('div', { className: 'sg-paginated-list' },
            el('div', { className: 'sg-simple-list' }, settings.audit.items.map((a) => el('article', { key: a.id },
              el('strong', null, `${a.event_at || ''} - ${a.action || ''}`),
              el('span', null, `${a.user_name || 'system'} | ${a.object_type || '-'} #${a.object_id || '-'}`),
              el('small', null, a.description || '')
            ))),
            el(Pagination, { meta: settings.audit, onPageChange: setAuditPage })
          ) : el(EmptyState, { title: 'No audit entries', text: 'Changes to monitors, groups, reports and settings will appear here.' }))
        )
      )
    );
  }

  function App() {
    const [route, setRoute] = useState(currentHashView());
    useEffect(() => {
      const onHash = () => setRoute(currentHashView());
      window.addEventListener('hashchange', onHash);
      if (!window.location.hash) {
        window.location.hash = '#/' + normalizeView(cfg.defaultView || viewFromDom || 'dashboard');
      }
      return () => window.removeEventListener('hashchange', onHash);
    }, []);
    const map = {
      dashboard: DashboardView,
      monitors: () => el(MonitorsView),
      'add-monitor': () => el(MonitorsView, { initialMode: 'new' }),
      incidents: IncidentsView,
      domains: DomainsView,
      ssl: SSLView,
      alerts: AlertsView,
      reports: ReportsView,
      groups: GroupsView,
      history: HistoryView,
      settings: SettingsView,
    };
    const Current = map[route] || DashboardView;
    return el(Current);
  }

  window.wp.element.render(el(App), root);
})();
