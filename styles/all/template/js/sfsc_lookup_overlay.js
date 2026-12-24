/**
 * SFS Companion: open the Who is online Whois links in an in-page
 * overlay instead of a popup window.
 *
 * Without JavaScript, or with a modifier key or middle click, the link
 * behaves as before (popup window or new tab).
 */
(function () {
	'use strict';

	var overlay = document.getElementById('sfsc-lookup-overlay');
	if (!overlay || window.phpbbmoddersSfscLookupClose) {
		return;
	}

	var frame = overlay.querySelector('.sfsc-lookup-overlay-frame');
	var closeButton = overlay.querySelector('.sfsc-lookup-overlay-close');
	var opener = null;

	// SFS Companion's route: .../sfs-companion/lookup/<32-character session id>
	var routePattern = /\/sfs-companion\/lookup\/[0-9a-f]{32}(?:[?#&]|$)/;

	function open(url, link) {
		opener = link;
		frame.src = url;
		overlay.hidden = false;
		document.body.classList.add('sfsc-lookup-overlay-open');
		closeButton.focus();
	}

	function close() {
		if (overlay.hidden) {
			return;
		}
		overlay.hidden = true;
		frame.src = 'about:blank';
		document.body.classList.remove('sfsc-lookup-overlay-open');
		if (opener) {
			opener.focus();
		}
	}

	// The lookup page's own "Close window" link calls this from inside the frame
	window.phpbbmoddersSfscLookupClose = close;

	// Capture phase, so this runs before the link's inline popup() handler
	document.addEventListener('click', function (event) {
		var link = event.target.closest ? event.target.closest('a[href]') : null;
		if (!link || !routePattern.test(link.getAttribute('href')) || overlay.contains(link)) {
			return;
		}
		if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
		open(link.href, link);
	}, true);

	closeButton.addEventListener('click', close);

	// A click on the dimmed background closes the overlay
	overlay.addEventListener('click', function (event) {
		if (event.target === overlay) {
			close();
		}
	});

	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape') {
			close();
		}
	});
})();
