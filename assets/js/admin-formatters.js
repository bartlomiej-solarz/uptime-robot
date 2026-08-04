(function (window) {
  function normalizeMonitorTarget(value, type) {
    let target = String(value || '').trim();
    if (String(type || 'http') === 'http' && target && !/^[a-z][a-z0-9+.-]*:\/\//i.test(target)) {
      target = target.startsWith('//') ? `https:${target}` : `https://${target.replace(/^\/+/, '')}`;
    }
    return String(type || '') === 'tcp' ? target.replace(/^tcp:\/\//i, '') : target;
  }

  function safeStatus(status) {
    return String(status || 'unknown').toLowerCase().replace(/_/g, '-');
  }

  function fmt(value, fallback = '-') {
    if (value === null || value === undefined || value === '') return fallback;
    return String(value);
  }

  function autoCheckValue(value, lastChecked, fallback = 'Waiting for automatic check') {
    if (!lastChecked && (value === null || value === undefined || value === '' || value === 'UNKNOWN')) return fallback;
    return fmt(value);
  }

  function num(value, fallback = 0) {
    const n = Number(value);
    return Number.isFinite(n) ? n : fallback;
  }

  function ms(value) {
    if (value === null || value === undefined || value === '') return '-';
    return `${Math.round(Number(value))} ms`;
  }

  function percent(value) {
    if (value === null || value === undefined || value === '') return '-';
    return `${Number(value).toFixed(2)}%`;
  }

  function shortDate(value) {
    if (!value) return '-';
    return String(value).replace('T', ' ').slice(0, 16);
  }

  function monitorCountLabel(value) {
    const n = Number(value || 0);
    return n === 1 ? '1 monitor' : `${n} monitors`;
  }

  function totalMonitorsForGroups(groups, ids) {
    const wanted = new Set((ids || []).map((id) => Number(id)));
    return (groups || []).reduce((sum, group) => wanted.has(Number(group.id)) ? sum + Number(group.monitors_count || 0) : sum, 0);
  }

  function initials(name) {
    const src = String(name || 'Admin').trim();
    return src ? src.charAt(0).toUpperCase() : 'A';
  }

  function slugify(value) {
    return String(value || '').toLowerCase().trim().replace(/[^a-z0-9\s-]/g, '').replace(/\s+/g, '-').replace(/-+/g, '-');
  }

  function domainExpiryText(monitor) {
    const raw = monitor && monitor.domain_days_left;
    if (raw === null || raw === undefined || raw === '') return monitor && monitor.domain_last_checked_at ? 'Domain: no date' : 'Domain: pending';
    const days = Number(raw);
    if (!Number.isFinite(days)) return 'Domain: -';
    if (days < 0) return `Domain: expired ${Math.abs(days)} d ago`;
    if (days === 0) return 'Domain: expires today';
    if (days === 1) return 'Domain: 1 day';
    return `Domain: ${days} days`;
  }

  function domainExpiryClass(monitor) {
    const status = String((monitor && monitor.domain_status) || '').toUpperCase();
    if (status === 'EXPIRED' || status === 'CRITICAL') return 'is-domain-critical';
    if (status === 'HIGH_WARNING' || status === 'WARNING') return 'is-domain-warning';
    return 'is-domain-ok';
  }

  function uptimeLabel(status, lastChecked, createdAt) {
    const base = lastChecked || createdAt;
    if (!base) return status === 'DOWN' ? 'Down' : 'No checks yet';
    const diff = Math.max(0, Date.now() - new Date(String(base).replace(' ', 'T')).getTime());
    if (!Number.isFinite(diff)) return status === 'DOWN' ? 'Down' : 'Available';
    const mins = Math.floor(diff / 60000);
    const hours = Math.floor(mins / 60);
    const days = Math.floor(hours / 24);
    const remH = hours % 24;
    const label = status === 'DOWN' ? 'Down' : status === 'CONTENT_ERROR' ? 'Content error' : status === 'PAUSED' ? 'Paused' : status === 'SLOW' ? 'Slow' : 'Available';
    if (days > 0) return `${label} ${days} d, ${remH} h`;
    if (hours > 0) return `${label} ${hours} h, ${mins % 60} min`;
    return `${label} ${mins} min`;
  }

  function statusTone(status) {
    const s = String(status || '').toUpperCase();
    if (s === 'UP') return 'up';
    if (s === 'DOWN') return 'down';
    if (s === 'CONTENT_ERROR') return 'down';
    if (s === 'SLOW') return 'slow';
    return 'neutral';
  }

  function statusLabel(status) {
    const s = String(status || '').toUpperCase();
    if (s === 'CONTENT_ERROR') return 'CONTENT ERROR';
    return s || 'UNKNOWN';
  }

  window.SiteGuardFormatters = {
    normalizeMonitorTarget,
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
    statusLabel,
  };
})(window);
