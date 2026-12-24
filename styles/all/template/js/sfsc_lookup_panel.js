/**
 * SFS Companion: load the IP lookup panel under the post text in the MCP.
 *
 * The lookups ask outside services, so they run after the MCP page has
 * loaded instead of holding it up. Without JavaScript the panel keeps its
 * link to the full IP lookup page.
 */
(function () {
	'use strict';

	var panels = document.querySelectorAll('.sfsc-lookup-panel[data-url]');

	Array.prototype.forEach.call(panels, function (panel) {
		var inner = panel.querySelector('.inner');
		var fallback = inner.innerHTML;
		var request = new XMLHttpRequest();

		function failed() {
			panel.removeAttribute('aria-busy');
			inner.innerHTML = fallback;
			inner.querySelector('p').firstChild.textContent = panel.getAttribute('data-failed') + ' ';
		}

		request.open('GET', panel.getAttribute('data-url'));
		request.timeout = 60000;
		request.onload = function () {
			if (request.status !== 200) {
				failed();
				return;
			}
			// The panel's HTML comes from the board's own template, already escaped
			inner.innerHTML = request.responseText;
			panel.removeAttribute('aria-busy');
		};
		request.onerror = failed;
		request.ontimeout = failed;
		request.send();
	});
}());
