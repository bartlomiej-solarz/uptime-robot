(function (window) {
  if (!window.wp || !window.wp.element || !window.SiteGuardAPI || !window.SiteGuardFormatters || !window.SiteGuardComponents) return;

  const el = window.wp.element.createElement;
  const { useEffect, useState } = window.wp.element;
  const api = window.SiteGuardAPI.createApi(window.SUM_ADMIN || {});
  const { normalizeMonitorTarget } = window.SiteGuardFormatters;
  const { Button, Field } = window.SiteGuardComponents;

  const emptyForm = {
    name: '', url: '', type: 'http', interval_minutes: 5, timeout_seconds: 10,
    response_time_threshold_ms: 3000, accepted_status_codes: '200-399', http_method: 'GET',
    follow_redirects: true, retry_count: 1, retry_delay_ms: 250,
    notifications_enabled: true, notification_email: '', description: '', tags: '',
    required_keyword: '', forbidden_keyword: '', content_check_enabled: false,
    content_case_sensitive: false, content_error_mode: 'content_error', group_id: 0,
  };

  const payloadKeys = [
    'name', 'url', 'type', 'interval_minutes', 'timeout_seconds',
    'response_time_threshold_ms', 'accepted_status_codes', 'http_method',
    'follow_redirects', 'retry_count', 'retry_delay_ms',
    'notifications_enabled', 'notification_email', 'description', 'tags',
    'required_keyword', 'forbidden_keyword', 'content_case_sensitive',
    'content_error_mode', 'client_name', 'group_id', 'assigned_user_ids'
  ];

  function monitorPayload(form) {
    const payload = {};
    payloadKeys.forEach((key) => {
      if (Object.prototype.hasOwnProperty.call(form, key)) payload[key] = form[key];
    });

    const isHttp = String(form.type || 'http') === 'http';
    payload.name = String(form.name || '').trim();
    payload.type = String(form.type || 'http');
    payload.url = normalizeMonitorTarget(form.url, payload.type);
    payload.interval_minutes = [5, 10, 30, 60].includes(Number(form.interval_minutes)) ? Number(form.interval_minutes) : 5;
    payload.timeout_seconds = Number(form.timeout_seconds ?? 10);
    payload.response_time_threshold_ms = Number(form.response_time_threshold_ms ?? 0);
    payload.required_keyword = isHttp ? String(form.required_keyword || '').trim() : '';
    payload.forbidden_keyword = isHttp ? String(form.forbidden_keyword || '').trim() : '';
    payload.content_check_enabled = isHttp && (payload.required_keyword.length > 0 || payload.forbidden_keyword.length > 0);
    payload.accepted_status_codes = String(form.accepted_status_codes || '200-399').trim();
    payload.http_method = String(form.http_method || 'GET').toUpperCase();
    payload.follow_redirects = !!form.follow_redirects;
    payload.retry_count = Number(form.retry_count ?? 0);
    payload.retry_delay_ms = Number(form.retry_delay_ms ?? 0);
    payload.notifications_enabled = !!form.notifications_enabled;
    payload.group_id = Number(form.group_id ?? 0);
    payload.assigned_user_ids = Array.isArray(form.assigned_user_ids)
      ? form.assigned_user_ids.join(',')
      : String(form.assigned_user_ids || '');
    payload.content_error_mode = String(form.content_error_mode || 'content_error').toLowerCase();
    return payload;
  }

  function MonitorForm({ initial, onSaved, onCancel }) {
    const initialForm = Object.assign({}, emptyForm, initial || {});
    initialForm.interval_minutes = [5, 10, 30, 60].includes(Number(initialForm.interval_minutes))
      ? Number(initialForm.interval_minutes)
      : 5;

    const [form, setForm] = useState(initialForm);
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);
    const [groups, setGroups] = useState([]);

    useEffect(() => { api('/groups?lite=1').then(setGroups).catch(() => {}); }, []);

    function set(key, value) {
      setForm((current) => Object.assign({}, current, { [key]: value }));
    }

    function submit(event) {
      event.preventDefault();
      setSaving(true);
      setError('');
      const payload = monitorPayload(form);

      api(form.id ? `/monitors/${form.id}` : '/monitors', { method: 'POST', body: payload })
        .then((saved) => {
          if (!saved || !saved.id) throw new Error('The server did not confirm that the monitor was saved.');
          if (Number(saved.interval_minutes) !== Number(payload.interval_minutes)) {
            throw new Error('The monitor was returned with a different interval than the one selected.');
          }
          setSaving(false);
          if (onSaved) onSaved(saved);
        })
        .catch((requestError) => {
          setSaving(false);
          setError(requestError.message || 'Could not save the monitor.');
        });
    }

    const isHttp = form.type === 'http';
    return el('form', { className: 'sg-form', onSubmit: submit },
      error ? el('div', { className: 'sg-inline-error', role: 'alert' }, error) : null,
      el('div', { className: 'sg-form-grid' },
        el(Field, { label: 'Monitor name' }, el('input', { value: form.name || '', maxLength: 190, onChange: (e) => set('name', e.target.value), required: true, placeholder: 'e.g. Homepage' })),
        el(Field, { label: 'URL / host' }, el('input', { value: form.url || '', maxLength: 2048, onChange: (e) => set('url', e.target.value), required: true, placeholder: form.type === 'tcp' ? 'example.com:443' : 'https://example.com' })),
        el(Field, { label: 'Monitor type' }, el('select', { value: form.type || 'http', onChange: (e) => set('type', e.target.value) },
          el('option', { value: 'http' }, 'HTTP/HTTPS'),
          el('option', { value: 'ping' }, 'Ping / host'),
          el('option', { value: 'tcp' }, 'TCP Port')
        )),
        el(Field, { label: 'Interval' }, el('select', { value: form.interval_minutes || 5, onChange: (e) => set('interval_minutes', Number(e.target.value)) },
          [5, 10, 30, 60].map((value) => el('option', { key: value, value }, `${value} min`))
        )),
        el(Field, { label: 'Timeout / seconds' }, el('input', { type: 'number', min: 1, max: 60, value: form.timeout_seconds || 10, onChange: (e) => set('timeout_seconds', Number(e.target.value)) })),
        el(Field, { label: 'SLOW threshold / ms' }, el('input', { type: 'number', min: 0, max: 120000, value: form.response_time_threshold_ms || 0, onChange: (e) => set('response_time_threshold_ms', Number(e.target.value)) })),
        isHttp ? el(Field, { label: 'Accepted HTTP codes', hint: 'Ranges and lists, e.g. 200-399 or 200,204,301,302,403.' }, el('input', { value: form.accepted_status_codes || '200-399', onChange: (e) => set('accepted_status_codes', e.target.value), placeholder: '200-399' })) : null,
        isHttp ? el(Field, { label: 'HTTP method' }, el('select', { value: form.http_method || 'GET', onChange: (e) => set('http_method', e.target.value) }, el('option', { value: 'GET' }, 'GET'), el('option', { value: 'HEAD' }, 'HEAD'))) : null,
        isHttp ? el(Field, { label: 'Retry count' }, el('input', { type: 'number', min: 0, max: 3, value: form.retry_count ?? 1, onChange: (e) => set('retry_count', Number(e.target.value)) })) : null,
        isHttp ? el(Field, { label: 'Retry delay / ms' }, el('input', { type: 'number', min: 0, max: 5000, value: form.retry_delay_ms ?? 250, onChange: (e) => set('retry_delay_ms', Number(e.target.value)) })) : null,
        isHttp ? el(Field, { label: 'Required keyword on page', hint: 'Optional. Content checks always use GET and inspect at most 5 MiB.' }, el('input', { value: form.required_keyword || '', maxLength: 500, onChange: (e) => set('required_keyword', e.target.value), placeholder: 'e.g. Contact, Pricing, SiteGuard' })) : null,
        isHttp ? el(Field, { label: 'Forbidden keyword on page' }, el('input', { value: form.forbidden_keyword || '', maxLength: 500, onChange: (e) => set('forbidden_keyword', e.target.value), placeholder: 'e.g. Fatal error' })) : null,
        el(Field, { label: 'Notification email' }, el('input', { type: 'email', value: form.notification_email || '', onChange: (e) => set('notification_email', e.target.value), placeholder: 'alerts@example.com' })),
        el(Field, { label: 'Tags' }, el('input', { value: form.tags || '', onChange: (e) => set('tags', e.target.value), placeholder: 'prod, client-a' })),
        el(Field, { label: 'Group' }, el('select', { value: form.group_id || 0, onChange: (e) => set('group_id', Number(e.target.value)) }, el('option', { value: 0 }, 'No group'), groups.map((group) => el('option', { key: group.id, value: group.id }, group.name))))
      ),
      el(Field, { label: 'Description' }, el('textarea', { rows: 3, value: form.description || '', onChange: (e) => set('description', e.target.value), placeholder: 'Optional monitor description' })),
      isHttp ? el('label', { className: 'sg-check' }, el('input', { type: 'checkbox', checked: !!form.follow_redirects, onChange: (e) => set('follow_redirects', e.target.checked) }), el('span', null, 'Follow HTTP redirects')) : null,
      isHttp ? el('label', { className: 'sg-check' }, el('input', { type: 'checkbox', checked: !!form.content_case_sensitive, onChange: (e) => set('content_case_sensitive', e.target.checked) }), el('span', null, 'Match keywords case-sensitively')) : null,
      el('label', { className: 'sg-check' }, el('input', { type: 'checkbox', checked: !!form.notifications_enabled, onChange: (e) => set('notifications_enabled', e.target.checked) }), el('span', null, 'Enable email notifications for this monitor')),
      el('div', { className: 'sg-form-actions' },
        el(Button, { type: 'submit', disabled: saving }, saving ? 'Saving...' : 'Save monitor'),
        onCancel ? el(Button, { variant: 'secondary', onClick: onCancel }, 'Cancel') : null
      )
    );
  }

  window.SiteGuardMonitorForm = { MonitorForm, monitorPayload, emptyForm };
})(window);
