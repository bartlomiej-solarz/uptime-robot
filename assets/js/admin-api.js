(function (window) {
  if (!window.wp || !window.wp.apiFetch) return;

  window.SiteGuardAPI = window.SiteGuardAPI || {};

  window.SiteGuardAPI.createApi = function createApi(config) {
    const cfg = config || {};
    const apiFetch = window.wp.apiFetch;

    if (cfg.nonce && apiFetch.createNonceMiddleware && !window.SiteGuardAPI.nonceMiddlewareRegistered) {
      apiFetch.use(apiFetch.createNonceMiddleware(cfg.nonce));
      window.SiteGuardAPI.nonceMiddlewareRegistered = true;
    }

    return function api(path, options = {}) {
      const timeout = Number(options.timeout || 45000);
      const requestOptions = {
        path: `/uptime-monitor/v1${path}`,
        method: options.method || 'GET',
        data: options.body || undefined,
      };

      // Add the nonce explicitly as well as through apiFetch middleware. This
      // keeps write requests working on installations where another plugin
      // replaces/reset apiFetch middleware after SiteGuard has loaded.
      if (cfg.nonce) {
        requestOptions.headers = Object.assign({}, options.headers || {}, {
          'X-WP-Nonce': cfg.nonce,
        });
      } else if (options.headers) {
        requestOptions.headers = options.headers;
      }

      const request = apiFetch(requestOptions);

      return new Promise((resolve, reject) => {
        let done = false;
        const timer = window.setTimeout(() => {
          if (done) return;
          done = true;
          reject(new Error('The API did not respond in time. Refresh the page or check whether REST API / WP-Cron is blocked.'));
        }, timeout);

        request.then((res) => {
          if (done) return;
          done = true;
          window.clearTimeout(timer);
          resolve(res);
        }).catch((err) => {
          if (done) return;
          done = true;
          window.clearTimeout(timer);
          const message = err && err.message
            ? err.message
            : (err && err.data && err.data.message ? err.data.message : 'API request failed.');
          const normalized = err instanceof Error ? err : new Error(message);
          if (err && err.code) normalized.code = err.code;
          if (err && err.data) normalized.data = err.data;
          reject(normalized);
        });
      });
    };
  };
})(window);
