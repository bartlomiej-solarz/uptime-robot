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
      const request = apiFetch({
        path: `/uptime-monitor/v1${path}`,
        method: options.method || 'GET',
        data: options.body || undefined,
      });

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
          reject(err);
        });
      });
    };
  };
})(window);
