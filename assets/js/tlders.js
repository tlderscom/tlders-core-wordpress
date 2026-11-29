/* TLDers Core front-end helpers. Exposes window.TLDers. */
(function () {
	'use strict';

	var cfg = window.TLDersConfig || { restUrl: '/wp-json/tlders/v1/', i18n: {} };
	var map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return map[c]; });
	}

	function api(path, params) {
		// URL() keeps working with plain permalinks (?rest_route=/tlders/v1/...).
		var url = new URL(cfg.restUrl + String(path).replace(/^\//, ''), window.location.href);
		Object.keys(params || {}).forEach(function (k) {
			if (params[k] !== '' && params[k] != null) url.searchParams.set(k, params[k]);
		});
		return fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (data) {
				if (!res.ok) throw new Error(data.message || cfg.i18n.error);
				return data;
			});
		});
	}

	function bindTool(root, path, render) {
		var form = root.querySelector('form');
		var out = root.querySelector('.tlders-tool__results');
		if (!form || !out) return;

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var params = Object.fromEntries(new FormData(form));
			var btn = form.querySelector('[type=submit]');
			btn.disabled = true;
			out.setAttribute('aria-busy', 'true');
			out.innerHTML = '<p class="tlders-loading">' + esc(cfg.i18n.loading) + '</p>';

			api(typeof path === 'function' ? path(params) : path, params)
				.then(function (data) { out.innerHTML = render(data, params); })
				.catch(function (err) { out.innerHTML = '<p class="tlders-error" role="alert">' + esc(err.message) + '</p>'; })
				.finally(function () { btn.disabled = false; out.removeAttribute('aria-busy'); });
		});
	}

	function initAll(selector, path, render) {
		document.querySelectorAll(selector).forEach(function (el) { bindTool(el, path, render); });
	}

	/** Render [[label, value], ...] as a definition table; empty values are skipped. */
	function table(rows) {
		return '<table class="tlders-table"><tbody>' + rows.filter(function (r) {
			return r[1] !== '' && r[1] != null && !(Array.isArray(r[1]) && !r[1].length);
		}).map(function (r) {
			var v = Array.isArray(r[1]) ? r[1].map(esc).join('<br>') : esc(r[1]);
			return '<tr><th scope="row">' + esc(r[0]) + '</th><td>' + v + '</td></tr>';
		}).join('') + '</tbody></table>';
	}

	function badge(text, tone) {
		return '<span class="tlders-badge tlders-badge--' + esc(tone || 'neutral') + '">' + esc(text) + '</span>';
	}

	window.TLDers = { api: api, bindTool: bindTool, initAll: initAll, esc: esc, table: table, badge: badge, i18n: cfg.i18n };
})();
