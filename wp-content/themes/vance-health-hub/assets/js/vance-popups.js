/**
 * One rule for every site popup.
 *
 * A popup calls VancePopups.arm() with:
 *   id          name, stored as "the last popup this browser saw"
 *   priority    lower opens first when two popups could open
 *   allowed     function: may this popup show now? (its own frequency)
 *   ignoreRest  true to skip the rest time (the welcome after sign-up)
 *   show        function that opens it
 *   who         optional: the member it is for, stored with the showing
 *   preview     true in the Customizer preview: the showing is not stored
 *   when        what makes it ready to open:
 *                 'scroll' (default)  the first scroll
 *                 'depth'             half of depthOf is above the bottom of the screen
 *                 'exit'              the mouse leaves through the top of the window
 *   depthOf     for 'depth': the element that is read
 *
 * After the first scroll, the cookie choice and a short delay, ONE popup that
 * is ready opens. After that, no other popup opens in this page view, and a
 * different popup waits for the rest time (Customizer, "Popups").
 *
 * Popups take turns. The popup that showed last gives way when another one on
 * this page may open. Without this, a popup with a low priority number and a
 * short frequency opens every time, and the others never do. It gives way for
 * a week at most: the other one may wait for something that never happens.
 */
(function () {
	'use strict';

	if (window.VancePopups) {
		return;
	}

	var LAST_KEY = 'vancePopupLast';
	var DELAY = 1400;
	// A mouse that comes in from the address bar is not a reader who leaves.
	var EXIT_AFTER = 5000;
	var GIVES_WAY_HOURS = 7 * 24;
	var cfg = window.vancePopupsCfg || {};
	var restHours = parseInt(cfg.restHours, 10);
	if (isNaN(restHours)) {
		restHours = 24;
	}

	var armed = [];
	var watching = false;
	var opened = false;
	// True after the first scroll, the cookie choice and the delay.
	var ready = false;
	var loadedAt = Date.now();

	function readLast() {
		try {
			var rec = JSON.parse(window.localStorage.getItem(LAST_KEY));
			return (rec && 'object' === typeof rec) ? rec : null;
		} catch (e) {
			return null;
		}
	}

	function writeLast(id, who) {
		try {
			window.localStorage.setItem(LAST_KEY, JSON.stringify({ id: id, at: Date.now(), who: who || '' }));
		} catch (e) {}
	}

	function withinHours(rec, hours) {
		return (Date.now() - (Number(rec.at) || 0)) < hours * 60 * 60 * 1000;
	}

	/** A different popup showed inside the rest time. */
	function isResting(id) {
		var rec = readLast();
		return !!rec && rec.id !== id && withinHours(rec, restHours);
	}

	/**
	 * True while any other full-screen site modal (health quiz, clinical info,
	 * the unified tool modal, guest save, or quick register) is on screen. The
	 * VANCE-Ai intro overlay sits at a very high z-index and covers the whole
	 * viewport, so opening it over one of these silently eats every click on
	 * it. Checked right before a popup opens, not just at page load, since a
	 * reader can still be mid-quiz well past the delay.
	 */
	function otherModalIsOpen() {
		// The quiz and clinical modals moved to the shared modal kit, which
		// toggles an `is-open` class rather than an inline display style.
		var ids = ['vance-quiz-modal', 'vance-clinical-info-modal', 'vance-tool-modal', 'vance-reg-overlay'];
		for (var i = 0; i < ids.length; i++) {
			var modal = document.getElementById(ids[i]);
			if (modal && modal.classList.contains('is-open')) { return true; }
		}
		var guestModal = document.getElementById('guest-save-modal');
		if (guestModal && guestModal.style.display === 'flex') { return true; }
		return !consentIsResolved();
	}

	/**
	 * True once the reader has made a cookie choice (or there was never a
	 * banner to answer — a returning visitor with consent already stored,
	 * where Complianz never adds .cmplz-show at all).
	 *
	 * The banner renders server-side with .cmplz-hidden already on it, and
	 * .cmplz-hidden is never touched again once the banner has been shown once
	 * (live DOM inspection, 2026-09-02: cmplz-show -> cmplz-dismissed). So the
	 * check is for .cmplz-show, never for the absence of .cmplz-hidden.
	 */
	function consentIsResolved() {
		var cookieBanner = document.querySelector('.cmplz-cookiebanner');
		return !cookieBanner || !cookieBanner.classList.contains('cmplz-show');
	}

	/** May this popup show now: its own frequency, then the rest time. */
	function mayOpen(popup) {
		return popup.allowed() && (popup.ignoreRest || !isResting(popup.id));
	}

	/** It showed last, and another popup on this page may open: let that one. */
	function givesWay(popup) {
		var rec = readLast();
		return !popup.ignoreRest && !!rec && rec.id === popup.id && withinHours(rec, GIVES_WAY_HOURS) && armed.some(function (other) {
			return other !== popup && mayOpen(other);
		});
	}

	function openOne() {
		if (opened) {
			return;
		}
		// Don't interrupt someone who is already chatting, or who is mid-quiz,
		// mid-form or mid-signup. Nothing is recorded, so the popup is still
		// free to show on a later page view.
		if (document.body.classList.contains('vance-askai-open') || otherModalIsOpen()) {
			return;
		}
		armed.sort(function (a, b) { return a.priority - b.priority; });
		for (var i = 0; i < armed.length; i++) {
			var popup = armed[i];
			// Before the first scroll only an 'exit' popup may open.
			if (!popup.fired || (!ready && 'exit' !== popup.when) || !mayOpen(popup) || givesWay(popup)) {
				continue;
			}
			opened = true;
			if (!popup.preview) {
				writeLast(popup.id, popup.who);
			}
			popup.show();
			return;
		}
	}

	function settled() {
		ready = true;
		openOne();
	}

	/** Open a 'depth' popup when half of its element has been on screen. */
	function watchDepth(popup) {
		function onDepth() {
			var box = popup.depthOf.getBoundingClientRect();
			if (!box.height || window.innerHeight - box.top < box.height / 2) {
				return;
			}
			window.removeEventListener('scroll', onDepth);
			popup.fired = true;
			if (ready) {
				openOne();
			}
		}
		window.addEventListener('scroll', onDepth, { passive: true });
	}

	/** Open an 'exit' popup when the mouse leaves through the top. */
	function watchExit(popup) {
		document.addEventListener('mouseout', function (event) {
			if (event.relatedTarget || event.clientY > 0 || Date.now() - loadedAt < EXIT_AFTER) {
				return;
			}
			popup.fired = true;
			openOne();
			// The moment has passed. It must not open later, on a scroll.
			popup.fired = false;
		});
	}

	function onScroll() {
		window.removeEventListener('scroll', onScroll);
		// A popup that registers after this scroll waits for the next one.
		watching = false;
		if (consentIsResolved()) {
			window.setTimeout(settled, DELAY);
			return;
		}
		var consentPoll = window.setInterval(function () {
			if (consentIsResolved()) {
				window.clearInterval(consentPoll);
				window.setTimeout(settled, DELAY);
			}
		}, 300);
	}

	function arm(popup) {
		armed.push(popup);
		if ('exit' === popup.when) {
			watchExit(popup);
			return;
		}
		if ('depth' === popup.when) {
			watchDepth(popup);
		} else {
			popup.fired = true;
		}
		if (!watching) {
			watching = true;
			window.addEventListener('scroll', onScroll, { passive: true });
		}
	}

	/** True while the reader types: a popup that takes the focus must wait. */
	function isTyping() {
		var at = document.activeElement;
		return !!at && (/^(INPUT|TEXTAREA|SELECT|IFRAME)$/.test(at.tagName) || at.isContentEditable);
	}

	window.VancePopups = { arm: arm, isTyping: isTyping };

	// =====================================================================
	// Member popup (markup: inc/hub-popups.php)
	// =====================================================================

	function initMemberPopup() {
		var el = document.getElementById('vance-member-popup');
		if (!el) {
			return;
		}

		function close() {
			el.close();
		}

		function record() {
			var url = el.getAttribute('data-record');
			if (!url || !window.fetch) {
				return;
			}
			var body = new URLSearchParams();
			body.append('action', 'vance_member_popup_seen');
			body.append('nonce', el.getAttribute('data-nonce') || '');
			// keepalive: the member may follow the button at once.
			window.fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true, body: body }).catch(function () {});
		}

		Array.prototype.forEach.call(el.querySelectorAll('[data-mpop-close]'), function (btn) {
			btn.addEventListener('click', close);
		});
		// The card fills the dialog, so a click on the dialog itself is a click
		// on the dimmed page behind it. The press must start there too: a text
		// selection that ends outside the card is not a close. Escape is
		// handled by the browser.
		var pressedOutside = false;
		el.addEventListener('mousedown', function (event) {
			pressedOutside = event.target === el;
		});
		el.addEventListener('click', function (event) {
			if (pressedOutside && event.target === el) {
				close();
			}
		});

		var who = el.getAttribute('data-member') || '';

		arm({
			id: 'member',
			who: who,
			priority: 10,
			ignoreRest: '1' === el.getAttribute('data-welcome'),
			preview: !el.getAttribute('data-record'),
			// The server already applied the frequency. This only covers a
			// failed record request: the same member does not see it twice in one
			// day in one browser. Another member on this browser still can.
			allowed: function () {
				if (!el.showModal || isTyping()) {
					return false;
				}
				var rec = readLast();
				return !(rec && 'member' === rec.id && (rec.who || '') === who && withinHours(rec, 24)) || !el.getAttribute('data-record');
			},
			show: function () {
				el.showModal();
				// Not on the close button, where the browser puts it: a key press
				// in progress must not close the popup.
				el.focus();
				record();
			}
		});
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', initMemberPopup);
	} else {
		initMemberPopup();
	}
})();
