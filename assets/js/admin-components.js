(function (window) {
  if (!window.wp || !window.wp.element || !window.SiteGuardFormatters) return;

  const el = window.wp.element.createElement;
  const { useEffect, useMemo, useRef } = window.wp.element;
  const {
    safeStatus,
    fmt,
    num,
    ms,
    shortDate,
    slugify,
    statusTone,
    statusLabel
  } = window.SiteGuardFormatters;

  function Button({ children, onClick, type = 'button', variant = 'primary', disabled, href, target, icon, className = '' }) {
    const cls = `sg-btn is-${variant} ${className}`.trim();
    const content = [icon ? el('span', { key: 'i', className: 'sg-btn-icon' }, icon) : null, el('span', { key: 't' }, children)];
    if (href) return el('a', { className: cls, href, target, rel: target ? 'noreferrer' : undefined }, content);
    return el('button', { className: cls, onClick, type, disabled }, content);
  }

  function Toast({ toast, onClose }) {
    if (!toast || !toast.message) return null;
    const isError = toast.type === 'error';
    return el('div', {
      className: `sg-toast is-${toast.type || 'success'}`,
      role: isError ? 'alert' : 'status',
      'aria-live': isError ? 'assertive' : 'polite',
      'aria-atomic': 'true'
    },
      el('span', null, toast.message),
      el('button', { onClick: onClose, type: 'button', 'aria-label': 'Close notification' }, '×')
    );
  }

  function LoadingSkeleton({ rows = 6 }) {
    return el('div', { className: 'sg-skeleton-wrap' }, Array.from({ length: rows }).map((_, i) => el('div', { key: i, className: 'sg-skeleton-row' },
      el('span', null), el('strong', null), el('em', null)
    )));
  }

  function EmptyState({ title, text, action }) {
    return el('div', { className: 'sg-empty' },
      el('div', { className: 'sg-empty-icon' }, '○'),
      el('strong', null, title || 'No data'),
      el('p', null, text || 'There is nothing to display yet.'),
      action || null
    );
  }


  function Pagination({ meta, onPageChange }) {
    const total = Number((meta && meta.total) || 0);
    const page = Math.max(1, Number((meta && meta.page) || 1));
    const totalPages = Math.max(1, Number((meta && meta.total_pages) || 1));
    if (totalPages <= 1) return null;
    return el('div', { className: 'sg-pagination' },
      el('span', null, `Page ${page} of ${totalPages} - ${total} items`),
      el('div', { className: 'sg-pagination-actions' },
        el(Button, { variant: 'secondary', className: 'is-small', disabled: page <= 1, onClick: () => onPageChange(Math.max(1, page - 1)) }, 'Previous'),
        el(Button, { variant: 'secondary', className: 'is-small', disabled: page >= totalPages, onClick: () => onPageChange(Math.min(totalPages, page + 1)) }, 'Next')
      )
    );
  }

  function StatusBadge({ status, small }) {
    const label = fmt(status).replace('HIGH_WARNING', 'HIGH');
    return el('span', { className: `sg-badge ${small ? 'is-small' : ''} is-${safeStatus(status)}` }, label);
  }

  function StatusDot({ status }) {
    return el('span', { className: `sg-status-dot is-${safeStatus(status)}` }, status === 'DOWN' || status === 'CONTENT_ERROR' ? '!' : status === 'PAUSED' ? 'Ⅱ' : status === 'SLOW' ? '!' : '▲');
  }


  function StatCard({ title, value, hint, tone, icon }) {
    const key = slugify(title || 'stat');
    const isStatus = key === 'current-status';
    const computedTone = tone || (isStatus ? statusTone(value) : '');
    return el('article', { className: `sg-stat-card sg-stat-${key} ${computedTone ? `is-${computedTone}` : ''}`.trim() },
      el('div', { className: 'sg-stat-top' },
        el('span', null, title),
        icon ? el('em', null, icon) : null
      ),
      isStatus
        ? el('div', { className: 'sg-stat-status-value' }, el(StatusDot, { status: value }), el('strong', null, statusLabel(value)))
        : el('strong', null, value),
      hint ? el('small', null, hint) : null
    );
  }

  function PanelCard({ title, children, actions, className = '' }) {
    return el('section', { className: `sg-card ${className}`.trim() },
      title || actions ? el('header', { className: 'sg-card-head' },
        title ? el('h2', null, title) : el('span', null),
        actions ? el('div', { className: 'sg-card-actions' }, actions) : null
      ) : null,
      children
    );
  }

  function Field({ label, children, hint }) {
    return el('label', { className: 'sg-field' },
      el('span', null, label),
      children,
      hint ? el('small', null, hint) : null
    );
  }

  function Modal({ title, children, onClose }) {
    const dialogRef = useRef(null);
    const titleId = useRef(`sg-modal-title-${Math.random().toString(36).slice(2)}`);

    useEffect(() => {
      const previousFocus = document.activeElement;
      const dialog = dialogRef.current;
      if (!dialog) return undefined;

      document.body.classList.add('sg-modal-open');
      const focusable = () => Array.from(dialog.querySelectorAll('button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'));
      const first = focusable()[0] || dialog;
      first.focus();

      function onKeyDown(event) {
        if (event.key === 'Escape') {
          event.preventDefault();
          if (onClose) onClose();
          return;
        }
        if (event.key !== 'Tab') return;
        const items = focusable();
        if (!items.length) {
          event.preventDefault();
          dialog.focus();
          return;
        }
        const firstItem = items[0];
        const lastItem = items[items.length - 1];
        if (event.shiftKey && document.activeElement === firstItem) {
          event.preventDefault();
          lastItem.focus();
        } else if (!event.shiftKey && document.activeElement === lastItem) {
          event.preventDefault();
          firstItem.focus();
        }
      }

      document.addEventListener('keydown', onKeyDown);
      return () => {
        document.removeEventListener('keydown', onKeyDown);
        document.body.classList.remove('sg-modal-open');
        if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
      };
    }, [onClose]);

    return el('div', { className: 'sg-modal-backdrop', onMouseDown: (e) => { if (e.target === e.currentTarget && onClose) onClose(); } },
      el('div', {
        ref: dialogRef,
        className: 'sg-modal',
        role: 'dialog',
        'aria-modal': 'true',
        'aria-labelledby': titleId.current,
        tabIndex: -1
      },
        el('header', null,
          el('h2', { id: titleId.current }, title),
          el('button', { onClick: onClose, type: 'button', 'aria-label': 'Close dialog' }, '×')
        ),
        children
      )
    );
  }

  function ConfirmDialog({ message, onConfirm, onCancel }) {
    return el(Modal, { title: 'Confirm action', onClose: onCancel },
      el('p', { className: 'sg-confirm-message' }, message),
      el('div', { className: 'sg-form-actions' },
        el(Button, { variant: 'secondary', onClick: onCancel }, 'Cancel'),
        el(Button, { variant: 'danger', onClick: onConfirm }, 'Confirm')
      )
    );
  }

  function UptimeBars({ checks, status, uptime }) {
    const items = useMemo(() => {
      if (Array.isArray(checks) && checks.length) {
        return checks.slice(-48).map((c) => ({
          status: c.status || 'UNKNOWN',
          label: `${shortDate(c.checked_at)} • ${fmt(c.status)} • ${ms(c.response_time)}`,
        }));
      }

      const current = status || 'UNKNOWN';
      const pct = Math.max(0, Math.min(100, num(uptime, current === 'DOWN' || current === 'CONTENT_ERROR' ? 92 : 100)));
      const badEvery = pct >= 99.5 ? 0 : pct >= 97 ? 13 : pct >= 90 ? 7 : 4;

      return Array.from({ length: 48 }).map((_, i) => {
        let barStatus = current;
        if ((current === 'UP' || current === 'OK') && badEvery && i % badEvery === 0) barStatus = 'DOWN';
        if (current === 'SLOW' && i % 5 === 0) barStatus = 'SLOW';
        if (current === 'DOWN' || current === 'CONTENT_ERROR') barStatus = current;
        return {
          status: barStatus,
          label: `${fmt(barStatus)} • status bar`,
        };
      });
    }, [checks, status, uptime]);
    return el('div', { className: 'sg-uptime-bars', role: 'img', 'aria-label': `Uptime history with ${items.length} measurements` }, items.map((item, i) => el('span', { key: i, className: `is-${safeStatus(item.status)}`, title: item.label, 'aria-hidden': 'true' })));
  }

  function ResponseChart({ checks }) {
    const list = (checks || []).slice(-70).reverse();
    if (!list.length) return el(EmptyState, { title: 'No measurements', text: 'The chart will appear after check history is recorded.' });
    const max = Math.max(1, ...list.map((c) => num(c.response_time)));
    return el('div', { className: 'sg-response-chart', role: 'img', 'aria-label': `Response time chart with ${list.length} measurements` }, list.map((c, i) => {
      const h = Math.max(6, Math.min(100, (num(c.response_time) / max) * 100));
      return el('span', { key: i, className: `is-${safeStatus(c.status)}`, style: { height: `${h}%` }, title: `${shortDate(c.checked_at)} • ${ms(c.response_time)} • ${fmt(c.status)}`, 'aria-hidden': 'true' });
    }));
  }


  window.SiteGuardComponents = {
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
  };
})(window);
