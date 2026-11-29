/* TLDers deals: "Show code" reveals the coupon, opens the deal in a new tab, and offers a copy button. */
(function () {
	'use strict';

	function copy(text, btn) {
		if (!navigator.clipboard) return;
		navigator.clipboard.writeText(text).then(function () {
			var label = btn.textContent;
			btn.textContent = btn.getAttribute('data-copied') || 'Copied';
			setTimeout(function () { btn.textContent = label; }, 1500);
		});
	}

	document.addEventListener('click', function (e) {
		var reveal = e.target.closest && e.target.closest('.tlders-deal__reveal');
		if (reveal) {
			var code = reveal.getAttribute('data-code');
			var wrap = document.createElement('span');
			wrap.className = 'tlders-deal__code';
			var codeEl = document.createElement('code');
			codeEl.textContent = code;
			var copyBtn = document.createElement('button');
			copyBtn.type = 'button';
			copyBtn.className = 'tlders-deal__copy';
			copyBtn.textContent = reveal.getAttribute('data-copy') || 'Copy';
			copyBtn.setAttribute('data-copied', reveal.getAttribute('data-copied') || 'Copied');
			copyBtn.setAttribute('data-code', code);
			wrap.appendChild(codeEl);
			wrap.appendChild(copyBtn);
			reveal.replaceWith(wrap);
			copy(code, copyBtn);
			var href = reveal.getAttribute('data-href');
			if (href) window.open(href, '_blank', 'noopener');
			return;
		}
		var c = e.target.closest && e.target.closest('.tlders-deal__copy');
		if (c) copy(c.getAttribute('data-code'), c);
	});
})();
