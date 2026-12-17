/**
 * The two visitor popups on articles (markup: inc/visitor-popups.php).
 *
 *   guide  "Get this guide by email". A card that slides in at the edge, after
 *          half of the article. It does not take the focus or cover the page.
 *   save   "Save this article for later". A dialog, desktop only, when the
 *          mouse leaves through the top of the window.
 *
 * vance-popups.js decides when one of them may open. This file only says how
 * often each one may return (per browser) and what its buttons do.
 */
(function () {
	'use strict';

	var DAY = 24 * 60 * 60 * 1000;

	function read(key) {
		try {
			return JSON.parse(window.localStorage.getItem(key)) || {};
		} catch (e) {
			return {};
		}
	}

	function write(key, rec) {
		try {
			window.localStorage.setItem(key, JSON.stringify(rec));
		} catch (e) {}
	}

	/** True when the days in data-days have passed since the last showing. */
	function isDue(el, rec) {
		return Date.now() - (Number(rec.at) || 0) >= (parseInt(el.getAttribute('data-days'), 10) || 30) * DAY;
	}

	function isPreview(el) {
		return '1' === el.getAttribute('data-preview');
	}

	function onEach(el, selector, type, fn) {
		Array.prototype.forEach.call(el.querySelectorAll(selector), function (node) {
			node.addEventListener(type, fn);
		});
	}

	// =====================================================================
	// Free guide by email
	// =====================================================================

	function initGuide() {
		var el = document.getElementById('vance-guide-popup');
		var article = document.querySelector('.oped-article-body');
		if (!el || !article) {
			return;
		}
		var KEY = 'vanceGuidePopup';
		var form = el.querySelector('form');
		var email = form.querySelector('[name="email"]');
		var updates = form.querySelector('[name="updates"]');
		var button = form.querySelector('[type="submit"]');
		var buttonText = button.textContent;
		var message = el.querySelector('[data-vpop-message]');
		var guide = el.getAttribute('data-guide');

		function close() {
			el.classList.remove('is-open');
			el.hidden = true;
		}

		function say(text, isError) {
			message.textContent = text;
			message.classList.toggle('is-error', !!isError);
		}

		function fail(text) {
			button.disabled = false;
			button.textContent = buttonText;
			say(text || el.getAttribute('data-error'), true);
		}

		function post(action, fields) {
			var body = new URLSearchParams();
			body.append('action', action);
			Object.keys(fields).forEach(function (name) {
				body.append(name, fields[name]);
			});
			return window.fetch(el.getAttribute('data-ajax'), { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (response) { return response.json(); });
		}

		function send() {
			button.disabled = true;
			button.textContent = button.getAttribute('data-busy');
			say('');
			// The page can come from the page cache, so a nonce in it can be old.
			post('vance_refresh_auth_nonces', {}).then(function (fresh) {
				return post('vance_guide_request', {
					nonce: fresh.data.guide,
					guide: guide,
					email: email.value.trim(),
					updates: updates.checked ? '1' : '',
					// The exact wording this reader saw, so a cached page cannot
					// record agreement to newer words.
					wording: el.getAttribute('data-wording'),
					website: form.querySelector('[name="website"]').value
				});
			}).then(function (result) {
				if (!result || !result.success) {
					fail(result && result.data && result.data.message);
					return;
				}
				write(KEY, { at: Date.now(), done: guide });
				form.hidden = true;
				say(result.data.message);
				message.focus();
			}).catch(function () { fail(); });
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			if (!email.value.trim() || !email.checkValidity()) {
				say(email.getAttribute('data-invalid'), true);
				email.focus();
				return;
			}
			if (isPreview(el)) {
				say(el.getAttribute('data-preview-text'));
				return;
			}
			send();
		});
		onEach(el, '[data-vpop-close]', 'click', close);
		el.addEventListener('keydown', function (event) {
			if ('Escape' === event.key) {
				close();
			}
		});

		window.VancePopups.arm({
			id: 'guide',
			priority: 30,
			when: 'depth',
			depthOf: article,
			ignoreRest: isPreview(el),
			preview: isPreview(el),
			allowed: function () {
				var rec = read(KEY);
				// A reader who has this guide is not asked again.
				return isPreview(el) || (rec.done !== guide && isDue(el, rec));
			},
			show: function () {
				if (!isPreview(el)) {
					write(KEY, { at: Date.now(), done: read(KEY).done || '' });
				}
				el.hidden = false;
				// Read the size first, so the browser animates from the start position.
				void el.offsetWidth;
				el.classList.add('is-open');
				// The focus stays where it is. Tell a screen reader that the card is here.
				el.querySelector('[data-vpop-announce]').textContent = el.getAttribute('data-announce');
			}
		});
	}

	// =====================================================================
	// Save this article for later
	// =====================================================================

	function initSave() {
		var el = document.getElementById('vance-save-popup');
		// Desktop only: a wide window and a real mouse.
		if (!el || !el.showModal || !window.matchMedia('(min-width: 1024px) and (hover: hover) and (pointer: fine)').matches) {
			return;
		}
		var KEY = 'vanceSavePopup';

		function close() {
			el.close();
		}

		onEach(el, '[data-vpop-close]', 'click', close);
		// The card fills the dialog, so a click on the dialog itself is on the
		// dimmed page. The press must start there too, as in the member popup.
		var pressedOutside = false;
		el.addEventListener('mousedown', function (event) {
			pressedOutside = event.target === el;
		});
		el.addEventListener('click', function (event) {
			if (pressedOutside && event.target === el) {
				close();
			}
		});
		// The reader asked for this article to be saved. single.php saves it when
		// they come back signed in, in this tab, within an hour.
		onEach(el, '[data-vpop-join]', 'click', function (event) {
			if (isPreview(el)) {
				event.preventDefault();
				return;
			}
			try {
				window.sessionStorage.setItem('vanceSaveAfterJoin', JSON.stringify({ id: el.getAttribute('data-post'), at: Date.now() }));
			} catch (e) {}
		});

		window.VancePopups.arm({
			id: 'save',
			priority: 40,
			when: 'exit',
			ignoreRest: isPreview(el),
			preview: isPreview(el),
			allowed: function () {
				return !window.VancePopups.isTyping() && (isPreview(el) || isDue(el, read(KEY)));
			},
			show: function () {
				if (!isPreview(el)) {
					write(KEY, { at: Date.now() });
				}
				el.showModal();
				el.focus();
			}
		});
	}

	function init() {
		if (!window.VancePopups) {
			return;
		}
		initGuide();
		initSave();
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
