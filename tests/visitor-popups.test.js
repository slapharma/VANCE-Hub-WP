/**
 * Tests for the two visitor popups on articles:
 *
 *   assets/js/vance-visitor-popups.js   the guide card and the save dialog,
 *                                       and what their buttons do
 *   single.php (the sessionStorage block)  saves the article after sign-in
 *
 * The real vance-popups.js and vance-visitor-popups.js run in one Node vm
 * context, with hand-written stubs for window, document, storage, fetch and
 * the clock. The single.php block is cut out of the template and run in its
 * own context with a stub for jQuery's $. Nothing inside the files under test
 * is mocked.
 *
 * The clock is fake: timers run only when a test advances time. Promise
 * chains (the nonce request, then the guide request) are flushed by waiting
 * for setImmediate, which is not a sleep.
 *
 * Run: cd tests && node visitor-popups.test.js
 */
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const THEME = path.join(__dirname, '..', 'wp-content', 'themes', 'vance-health-hub');
const POPUPS_SRC = fs.readFileSync(path.join(THEME, 'assets', 'js', 'vance-popups.js'), 'utf8');
const VISITOR_SRC = fs.readFileSync(path.join(THEME, 'assets', 'js', 'vance-visitor-popups.js'), 'utf8');
const SINGLE_SRC = fs.readFileSync(path.join(THEME, 'single.php'), 'utf8');

const NOW = 1800000000000;
const HOUR = 60 * 60 * 1000;
const DAY = 24 * HOUR;
const AJAX = 'https://example.test/wp-admin/admin-ajax.php';
const AGREE_ID = '0123456789ab';

let pass = 0;
const fail = [];
function check(label, cond) { if (cond) { pass++; } else { fail.push(label); } }

function flush() { return new Promise((resolve) => setImmediate(resolve)); }

/* ---- fake clock: timers run only when a test advances time ---------------- */

function makeClock(start) {
	let now = start;
	let seq = 0;
	const timers = [];
	function add(fn, ms, every) {
		const t = { id: ++seq, due: now + ms, fn: fn, every: every ? ms : 0, live: true };
		timers.push(t);
		return t.id;
	}
	function stop(id) {
		timers.forEach((t) => { if (t.id === id) { t.live = false; } });
	}
	return {
		now: () => now,
		setTimeout: (fn, ms) => add(fn, ms || 0, false),
		setInterval: (fn, ms) => add(fn, ms || 0, true),
		clearTimeout: stop,
		clearInterval: stop,
		advance(ms) {
			const target = now + ms;
			let next = null;
			while ((next = nextDue(timers, target))) {
				now = next.due;
				if (next.every) { next.due += next.every; } else { next.live = false; }
				next.fn();
			}
			now = target;
		}
	};
}

function nextDue(timers, target) {
	let best = null;
	timers.forEach((t) => {
		if (t.live && t.due <= target && (!best || t.due < best.due || (t.due === best.due && t.id < best.id))) {
			best = t;
		}
	});
	return best;
}

/* ---- DOM stubs ------------------------------------------------------------- */

/**
 * A minimal element. o.q maps a selector to the element it finds inside this
 * one, o.qa maps a selector to a list. Only the selectors the scripts use are
 * listed, so a new selector in the code fails loudly here.
 */
function node(o) {
	o = o || {};
	const attrs = Object.assign({}, o.attrs || {});
	const classes = new Set(o.classes || []);
	const listeners = {};
	const n = {
		id: o.id || '',
		hidden: !!o.hidden,
		disabled: false,
		textContent: o.text || '',
		value: o.value || '',
		checked: !!o.checked,
		open: false,
		modals: 0,
		focused: 0,
		offsetWidth: 0,
		classList: {
			add: (c) => { classes.add(c); },
			remove: (c) => { classes.delete(c); },
			contains: (c) => classes.has(c),
			toggle: (c, on) => { if (on) { classes.add(c); } else { classes.delete(c); } }
		},
		getAttribute: (name) => (Object.prototype.hasOwnProperty.call(attrs, name) ? attrs[name] : null),
		querySelector: (sel) => ((o.q && o.q[sel]) || null),
		querySelectorAll: (sel) => ((o.qa && o.qa[sel]) || []),
		addEventListener: (type, fn) => { (listeners[type] = listeners[type] || []).push(fn); },
		fire: (type, ev) => { (listeners[type] || []).slice().forEach((fn) => fn(ev || {})); },
		listenerCount: (type) => (listeners[type] || []).length,
		focus: () => { n.focused++; },
		showModal: () => { n.open = true; n.modals++; },
		close: () => { n.open = false; }
	};
	return n;
}

/** A click or key event that records whether the script stopped its default. */
function event(extra) {
	const ev = Object.assign({ prevented: false }, extra || {});
	ev.preventDefault = function () { ev.prevented = true; };
	return ev;
}

/** The guide card, as inc/visitor-popups.php prints it (hidden, no nonce). */
function guideCard(o) {
	o = o || {};
	const btn = node({ text: 'Email me the guide', attrs: { 'data-busy': 'Sending…', type: 'submit' } });
	const email = node({ value: o.email === undefined ? '' : o.email, attrs: { 'data-invalid': 'Please enter a valid email address.' } });
	// A real input checks the shape of the address. This stub checks for an @ away from the start.
	email.checkValidity = () => email.value.indexOf('@') > 0;
	const updates = node({ checked: !!o.updates });
	const website = node({ value: o.website || '' });
	const message = node({});
	const announce = node({});
	const form = node({ q: { '[name="email"]': email, '[name="updates"]': updates, '[type="submit"]': btn, '[name="website"]': website } });
	const close = node({ attrs: { 'data-vpop-close': '' } });
	const card = node({
		id: 'vance-guide-popup',
		hidden: true,
		attrs: {
			'data-guide': '7',
			'data-days': o.days === undefined ? '30' : String(o.days),
			'data-ajax': AJAX,
			'data-wording': AGREE_ID,
			'data-preview': o.preview ? '1' : '0',
			'data-preview-text': 'Preview only. Nothing was sent.',
			'data-announce': 'A free guide is offered at the end of this page.',
			'data-error': 'We could not send the guide. Please try again, or open it on the site.'
		},
		q: { form: form, '[data-vpop-announce]': announce, '[data-vpop-message]': message },
		qa: { '[data-vpop-close]': [close] }
	});
	return { card: card, form: form, email: email, updates: updates, button: btn, message: message, announce: announce, close: close, website: website };
}

/** The save dialog, as inc/visitor-popups.php prints it. Two links join. */
function saveDialog(o) {
	o = o || {};
	const close = node({ attrs: { 'data-vpop-close': '' } });
	const later = node({ attrs: { 'data-vpop-close': '' } });
	const join1 = node({ attrs: { 'data-vpop-join': '' } });
	const join2 = node({ attrs: { 'data-vpop-join': '' } });
	const el = node({
		id: 'vance-save-popup',
		attrs: { 'data-post': '8', 'data-days': o.days === undefined ? '30' : String(o.days), 'data-preview': o.preview ? '1' : '0' },
		qa: { '[data-vpop-close]': [close, later], '[data-vpop-join]': [join1, join2] }
	});
	return { el: el, close: close, later: later, join1: join1, join2: join2 };
}

/** One page view. o: stored (object of raw values by key), desktop, active, preview, answer, guide, save, article. */
function makeVisitorEnv(o) {
	o = o || {};
	const clock = makeClock(NOW);
	const store = new Map();
	Object.keys(o.stored || {}).forEach((k) => { store.set(k, o.stored[k]); });
	const session = new Map();
	const localStorage = { getItem: (k) => (store.has(k) ? store.get(k) : null), setItem: (k, v) => { store.set(k, String(v)); } };
	const sessionStorage = { getItem: (k) => (session.has(k) ? session.get(k) : null), setItem: (k, v) => { session.set(k, String(v)); }, removeItem: (k) => { session.delete(k); } };

	const guide = o.guide || guideCard({ preview: o.preview });
	const save = o.save || saveDialog({ preview: o.preview });
	const article = node({});
	article.height = 1000;
	article.top = 900;
	article.getBoundingClientRect = () => ({ top: article.top, height: article.height });

	const byId = {};
	[guide.card, save.el].forEach((e) => { byId[e.id] = e; });
	const bodyClasses = new Set(o.active === 'askai' ? ['vance-askai-open'] : []);
	const listeners = {};
	const doc = {
		readyState: 'complete',
		activeElement: o.active && o.active !== 'askai' ? { tagName: o.active } : null,
		body: { classList: { contains: (c) => bodyClasses.has(c) } },
		getElementById: (id) => (Object.prototype.hasOwnProperty.call(byId, id) ? byId[id] : null),
		querySelector: (sel) => (sel === '.oped-article-body' ? (o.article === false ? null : article) : null),
		addEventListener: (type, fn) => { (listeners[type] = listeners[type] || []).push(fn); },
		removeEventListener: () => {},
		fire: (type, ev) => { (listeners[type] || []).slice().forEach((fn) => fn(ev || {})); },
		listenerCount: (type) => (listeners[type] || []).length
	};

	const fetchCalls = [];
	const winListeners = {};
	const win = {
		localStorage: localStorage,
		sessionStorage: sessionStorage,
		vancePopupsCfg: { restHours: 24 },
		innerHeight: 800,
		setTimeout: clock.setTimeout,
		clearTimeout: clock.clearTimeout,
		setInterval: clock.setInterval,
		clearInterval: clock.clearInterval,
		matchMedia: () => ({ matches: o.desktop !== false }),
		addEventListener: (type, fn) => { (winListeners[type] = winListeners[type] || []).push(fn); },
		removeEventListener: (type, fn) => { winListeners[type] = (winListeners[type] || []).filter((f) => f !== fn); },
		fetch: (url, init) => {
			const action = init.body.get('action');
			fetchCalls.push({ url: url, init: init, action: action });
			const answer = o.answer ? o.answer(action, init.body) : defaultAnswer(action, init.body);
			if (answer === 'network') { return Promise.reject(new Error('offline')); }
			return Promise.resolve({ json: () => Promise.resolve(answer) });
		}
	};

	const ctx = { window: win, document: doc, Date: { now: clock.now }, URLSearchParams: URLSearchParams };
	vm.createContext(ctx);
	vm.runInContext(POPUPS_SRC, ctx, { filename: 'vance-popups.js' });
	vm.runInContext(VISITOR_SRC, ctx, { filename: 'vance-visitor-popups.js' });

	return {
		clock: clock,
		store: store,
		session: session,
		guide: guide,
		save: save,
		article: article,
		doc: doc,
		fetchCalls: fetchCalls,
		scroll: () => { (winListeners.scroll || []).slice().forEach((fn) => fn({})); },
		/** Scroll until half of the article is on screen (top 300 of 800, height 1000). */
		readHalf: () => { article.top = 300; (winListeners.scroll || []).slice().forEach((fn) => fn({})); },
		listeners: winListeners
	};
}

/**
 * The server's replies when nothing else is said. The nonce endpoint gives
 * 'fresh-1'. The guide request is accepted only with that nonce, as the real
 * handler refuses any other with 403.
 */
function defaultAnswer(action, body) {
	if (action === 'vance_refresh_auth_nonces') { return { success: true, data: { guide: 'fresh-1' } }; }
	if (body.get('nonce') !== 'fresh-1') { return { success: false, data: { message: 'This page is out of date. Reload it and try again.' } }; }
	return { success: true, data: { message: 'Thank you. Check your inbox for the guide.' } };
}

/* ---- the single.php block --------------------------------------------------- */

const BLOCK = SINGLE_SRC.match(/\/\/ A visitor chose "save this for later"[\s\S]*?\}\)\(\);/);
if (!BLOCK) {
	console.log('FAILED: could not find the save-after-sign-in block in single.php');
	process.exit(1);
}

/**
 * Run the block on one page view. The session storage is passed in, so two
 * page views in one tab share it, as they do in a browser.
 */
function runSingleBlock(session, btns) {
	const clock = makeClock(NOW);
	const ctx = {
		window: {
			sessionStorage: {
				getItem: (k) => (session.has(k) ? session.get(k) : null),
				setItem: (k, v) => { session.set(k, String(v)); },
				removeItem: (k) => { session.delete(k); }
			}
		},
		Date: { now: clock.now },
		$: (sel) => wrap(sel === '.vance-save-btn' ? btns : [])
	};
	vm.createContext(ctx);
	vm.runInContext(BLOCK[0], ctx, { filename: 'single.php (save after sign-in)' });
}

/** The tab's session storage, holding a pending save when one is given. */
function tabSession(pendingValue) {
	const session = new Map();
	if (pendingValue !== undefined) { session.set('vanceSaveAfterJoin', pendingValue); }
	return session;
}

function wrap(nodes) {
	return {
		length: nodes.length,
		first: () => wrap(nodes.slice(0, 1)),
		attr: (name) => (nodes[0] ? nodes[0].attrs[name] : undefined),
		hasClass: (c) => !!nodes[0] && nodes[0].classes.has(c),
		trigger: (ev) => { if (ev === 'click' && nodes[0]) { nodes[0].clicks++; } }
	};
}

/** A save button as single.php prints it. */
function saveButton(o) {
	return {
		attrs: { 'data-post-id': o.postId === undefined ? '8' : o.postId, 'data-logged-in': o.loggedIn === undefined ? '1' : o.loggedIn },
		classes: new Set(o.saved ? ['is-saved'] : []),
		clicks: 0
	};
}

/** The pending save an earlier page wrote, as JSON. */
function pending(id, at) { return JSON.stringify({ id: id, at: at }); }

(async () => {

/* ===================================================================== */
// 1. the guide card: when it opens

{
	const env = makeVisitorEnv({});
	env.readHalf();
	env.clock.advance(1399);
	check('guide: does not open 1399 ms after half of the article is read', env.guide.card.hidden === true);
	env.clock.advance(1);
	check('guide: opens exactly 1400 ms after half of the article is read', env.guide.card.hidden === false && env.guide.card.classList.contains('is-open'));
	check('guide: the screen reader is told the guide is here', env.guide.announce.textContent === 'A free guide is offered at the end of this page.');
	check('guide: the focus stays where it was (the card does not take it)', env.guide.button.focused === 0 && env.guide.message.focused === 0);
}

{
	const env = makeVisitorEnv({});
	env.article.top = 301;
	env.scroll();
	env.clock.advance(5000);
	check('guide: not opened while 499 of the 1000 px article height is on screen (half is not yet read)', env.guide.card.hidden === true);
}

{
	const env = makeVisitorEnv({});
	env.article.top = 300;
	env.scroll();
	env.clock.advance(1400);
	check('guide: opens with exactly half of the article on screen (the boundary)', env.guide.card.hidden === false);
}

{
	const env = makeVisitorEnv({});
	env.clock.advance(60000);
	check('guide: nothing opens with no scroll at all, however long the reader waits', env.guide.card.hidden === true);
	env.readHalf();
	env.clock.advance(1400);
	check('guide: opens after the first scroll that reaches half, however long the page was open before it', env.guide.card.hidden === false);
}

{
	const env = makeVisitorEnv({ article: false });
	env.readHalf();
	env.clock.advance(5000);
	check('guide: no article on the page means no guide and no error', env.guide.card.hidden === true);
}

/* ===================================================================== */
// 2. the guide card: never asked again, and the days

{
	const env = makeVisitorEnv({ stored: { vanceGuidePopup: JSON.stringify({ at: NOW - 400 * DAY, done: '7' }) } });
	env.readHalf();
	env.clock.advance(5000);
	check('done: a reader who has this guide is never asked again, even after a year', env.guide.card.hidden === true);
}

{
	const env = makeVisitorEnv({ stored: { vanceGuidePopup: JSON.stringify({ at: NOW - 40 * DAY, done: '9' }) } });
	env.readHalf();
	env.clock.advance(1400);
	check('done: a different guide already had (done 9) does not stop this one (control)', env.guide.card.hidden === false);
}

{
	const env = makeVisitorEnv({ stored: { vanceGuidePopup: JSON.stringify({ at: NOW - 6 * DAY, done: '' }) }, guide: guideCard({ days: 7 }) });
	env.readHalf();
	env.clock.advance(5000);
	check('days: a weekly guide is not shown six days after the last showing', env.guide.card.hidden === true);
}

{
	const env = makeVisitorEnv({ stored: { vanceGuidePopup: JSON.stringify({ at: NOW - 7 * DAY, done: '' }) }, guide: guideCard({ days: 7 }) });
	env.readHalf();
	env.clock.advance(1400);
	check('days: a weekly guide is shown again exactly seven days after the last showing', env.guide.card.hidden === false);
}

{
	const env = makeVisitorEnv({ stored: { vanceGuidePopup: JSON.stringify({ at: NOW - 29 * DAY, done: '' }) } });
	env.readHalf();
	env.clock.advance(5000);
	check('days: a monthly guide is not shown twenty-nine days after the last showing', env.guide.card.hidden === true);
}

{
	const env = makeVisitorEnv({ stored: { vanceGuidePopup: JSON.stringify({ at: NOW - 30 * DAY, done: '' }) } });
	env.readHalf();
	env.clock.advance(1400);
	check('days: a monthly guide is shown again thirty days after the last showing', env.guide.card.hidden === false);
}

{
	const env = makeVisitorEnv({ stored: { vanceGuidePopup: 'not json {' } });
	env.readHalf();
	env.clock.advance(1400);
	check('days: a damaged guide record is treated as never shown', env.guide.card.hidden === false);
}

{
	const env = makeVisitorEnv({ stored: { vancePopupLast: JSON.stringify({ id: 'member', at: NOW - HOUR, who: '' }) } });
	env.readHalf();
	env.clock.advance(5000);
	check('rest: the guide waits inside the rest time after another popup (control for the preview below)', env.guide.card.hidden === true);
}

/* ===================================================================== */
// 3. the guide card: the preview sends nothing

{
	const env = makeVisitorEnv({ preview: true, stored: { vancePopupLast: JSON.stringify({ id: 'member', at: NOW - HOUR, who: '' }) } });
	env.readHalf();
	env.clock.advance(1400);
	check('preview: the guide opens in the Customizer even inside the rest time', env.guide.card.hidden === false);
	check('preview: the guide leaves the shared rest record as it was', JSON.parse(env.store.get('vancePopupLast')).id === 'member');
	env.guide.email.value = 'ruth@example.test';
	const ev = event();
	env.guide.form.fire('submit', ev);
	check('preview: submitting shows the preview wording', env.guide.message.textContent === 'Preview only. Nothing was sent.');
	check('preview: submitting sends no request at all', env.fetchCalls.length === 0);
	check('preview: submitting stops the default submit', ev.prevented === true);
	check('preview: the guide is not recorded as done', env.store.has('vanceGuidePopup') === false);
}

/* ===================================================================== */
// 4. the guide card: the form

{
	const env = makeVisitorEnv({});
	env.readHalf();
	env.clock.advance(1400);
	env.guide.email.value = '   ';
	env.guide.form.fire('submit', event());
	check('form: a blank address is not sent and is asked for again', env.fetchCalls.length === 0 && env.guide.message.textContent === 'Please enter a valid email address.');
	check('form: a blank address shows the message as an error', env.guide.message.classList.contains('is-error') && env.guide.email.focused === 1);
}

{
	const env = makeVisitorEnv({});
	env.readHalf();
	env.clock.advance(1400);
	env.guide.email.value = 'not-an-address';
	env.guide.form.fire('submit', event());
	check('form: an address without an @ is not sent', env.fetchCalls.length === 0);
}

{
	const env = makeVisitorEnv({});
	env.readHalf();
	env.clock.advance(1400);
	env.guide.email.value = '  ruth@example.test  ';
	env.guide.button.textContent = 'Email me the guide';
	env.guide.form.fire('submit', event());
	check('form: while the request is on its way the button is off and says Sending', env.guide.button.disabled === true && env.guide.button.textContent === 'Sending…');
	check('form: the first request is the fresh nonce, and the guide request is not sent yet', env.fetchCalls.length === 1 && env.fetchCalls[0].action === 'vance_refresh_auth_nonces');
	await flush();
	check('form: the guide request is sent only after the fresh nonce comes back', env.fetchCalls.length === 2 && env.fetchCalls[1].action === 'vance_guide_request');
	check('form: the guide request carries the nonce that came back, not one from the page', env.fetchCalls[1].init.body.get('nonce') === 'fresh-1');
	check('form: the guide request carries the trimmed address', env.fetchCalls[1].init.body.get('email') === 'ruth@example.test');
	check('form: the guide request names the guide the reader saw', env.fetchCalls[1].init.body.get('guide') === '7');
	check('form: the guide request carries the wording the reader saw', env.fetchCalls[1].init.body.get('wording') === AGREE_ID);
	check('form: the guide request carries an empty honeypot field', env.fetchCalls[1].init.body.get('website') === '');
	check('form: the guide request posts to the admin-ajax address', env.fetchCalls[1].url === AJAX && env.fetchCalls[1].init.method === 'POST');
	check('form: an unticked box is sent as an empty updates field', env.fetchCalls[1].init.body.get('updates') === '');
}

{
	const env = makeVisitorEnv({});
	env.readHalf();
	env.clock.advance(1400);
	env.guide.email.value = 'ruth@example.test';
	env.guide.updates.checked = true;
	env.guide.form.fire('submit', event());
	await flush();
	check('form: a ticked box is sent as 1', env.fetchCalls[1].init.body.get('updates') === '1');
}

{
	const env = makeVisitorEnv({});
	env.readHalf();
	env.clock.advance(1400);
	env.guide.email.value = 'ruth@example.test';
	env.guide.website.value = 'http://spam.example';
	env.guide.form.fire('submit', event());
	await flush();
	check('form: whatever is in the honeypot is sent, for the server to drop', env.fetchCalls[1].init.body.get('website') === 'http://spam.example');
}

{
	const env = makeVisitorEnv({});
	env.readHalf();
	env.clock.advance(1400);
	env.guide.email.value = 'ruth@example.test';
	env.guide.form.fire('submit', event());
	await flush();
	check('success: the form is hidden and the server message is shown', env.guide.form.hidden === true && env.guide.message.textContent === 'Thank you. Check your inbox for the guide.');
	check('success: the message takes the focus so a screen reader reads it', env.guide.message.focused === 1);
	check('success: the guide is recorded as done for this browser, with its id', JSON.parse(env.store.get('vanceGuidePopup')).done === '7');
	check('success: the time of the showing is recorded too', JSON.parse(env.store.get('vanceGuidePopup')).at === env.clock.now());
}

{
	const env = makeVisitorEnv({ answer: (action) => (action === 'vance_refresh_auth_nonces' ? { success: true, data: { guide: 'fresh-1' } } : { success: false, data: { message: 'Too many tries. Please wait a few minutes.' } }) });
	env.readHalf();
	env.clock.advance(1400);
	env.guide.email.value = 'ruth@example.test';
	env.guide.button.textContent = 'Email me the guide';
	env.guide.form.fire('submit', event());
	await flush();
	check('failure: a refused request turns the button back on', env.guide.button.disabled === false && env.guide.button.textContent === 'Email me the guide');
	check('failure: the server message is shown as an error', env.guide.message.textContent === 'Too many tries. Please wait a few minutes.' && env.guide.message.classList.contains('is-error'));
	check('failure: the form stays open so the reader can try again', env.guide.form.hidden === false);
	check('failure: the showing is recorded but the guide is not recorded as done, so the reader is asked again', JSON.parse(env.store.get('vanceGuidePopup')).done === '');
}

{
	const env = makeVisitorEnv({ answer: (action) => (action === 'vance_refresh_auth_nonces' ? { success: true, data: { guide: 'fresh-1' } } : 'network') });
	env.readHalf();
	env.clock.advance(1400);
	env.guide.email.value = 'ruth@example.test';
	env.guide.form.fire('submit', event());
	await flush();
	check('failure: a dropped connection turns the button back on', env.guide.button.disabled === false && env.guide.button.textContent === 'Email me the guide');
	check('failure: a dropped connection shows the stored error text', env.guide.message.textContent === 'We could not send the guide. Please try again, or open it on the site.' && env.guide.message.classList.contains('is-error'));
}

{
	const env = makeVisitorEnv({ answer: (action) => (action === 'vance_refresh_auth_nonces' ? 'network' : defaultAnswer(action)) });
	env.readHalf();
	env.clock.advance(1400);
	env.guide.email.value = 'ruth@example.test';
	env.guide.form.fire('submit', event());
	await flush();
	check('failure: a failed nonce request stops the send and turns the button back on', env.fetchCalls.length === 1 && env.guide.button.disabled === false);
}

{
	const env = makeVisitorEnv({ answer: (action, body) => (action === 'vance_refresh_auth_nonces' ? { success: true, data: {} } : defaultAnswer(action, body)) });
	env.readHalf();
	env.clock.advance(1400);
	env.guide.email.value = 'ruth@example.test';
	env.guide.form.fire('submit', event());
	await flush();
	check('failure: a nonce reply with no guide nonce is refused by the server and the button comes back', env.guide.button.disabled === false && env.guide.message.classList.contains('is-error'));
	// Worth knowing: the script still posts the word 'undefined' as the nonce here. The server refuses it, so the reader is not harmed.
	check('failure: with no guide nonce in the reply, the request carries the text undefined (the server refuses it)', env.fetchCalls[1].init.body.get('nonce') === 'undefined');
}

{
	const env = makeVisitorEnv({});
	env.readHalf();
	env.clock.advance(1400);
	env.guide.close.fire('click');
	check('close: the close button hides the guide', env.guide.card.hidden === true && !env.guide.card.classList.contains('is-open'));
}

{
	const env = makeVisitorEnv({});
	env.readHalf();
	env.clock.advance(1400);
	env.guide.card.fire('keydown', { key: 'Escape' });
	check('close: Escape hides the guide', env.guide.card.hidden === true);
}

{
	const env = makeVisitorEnv({});
	env.readHalf();
	env.clock.advance(1400);
	env.guide.card.fire('keydown', { key: 'Enter' });
	check('close: any other key leaves the guide open (control)', env.guide.card.hidden === false);
}

/* ===================================================================== */
// 5. the save dialog: when it may open

{
	const env = makeVisitorEnv({ desktop: false });
	check('save: on a touch screen or a narrow window the exit rule is not armed at all', env.doc.listenerCount('mouseout') === 0);
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	check('save: on a touch screen or a narrow window the dialog does not open when the mouse leaves', env.save.el.open === false);
}

{
	const env = makeVisitorEnv({ desktop: true });
	check('save: on a desktop the exit rule is armed', env.doc.listenerCount('mouseout') === 1);
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	check('save: on a desktop the dialog opens when the mouse leaves through the top after five seconds', env.save.el.open === true && env.save.el.modals === 1);
	check('save: the dialog takes the focus', env.save.el.focused === 1);
	check('save: the showing is recorded for this browser', JSON.parse(env.store.get('vanceSavePopup')).at === env.clock.now());
}

{
	const env = makeVisitorEnv({ desktop: true });
	env.clock.advance(4999);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	check('save: a mouse that leaves before five seconds is not a reader leaving (4999 ms)', env.save.el.open === false);
}

{
	const env = makeVisitorEnv({ desktop: true });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: {}, clientY: 0 });
	check('save: a mouse that moves onto another element is not a reader leaving', env.save.el.open === false);
}

{
	const env = makeVisitorEnv({ desktop: true });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 300 });
	check('save: a mouse that leaves through the side or bottom does not open it', env.save.el.open === false);
}

{
	const env = makeVisitorEnv({ desktop: true, active: 'INPUT' });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	check('save: a reader who is typing is not interrupted', env.save.el.open === false);
}

{
	const env = makeVisitorEnv({ desktop: true, stored: { vanceSavePopup: JSON.stringify({ at: NOW - 29 * DAY }) } });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	check('save: a monthly dialog is not shown twenty-nine days after the last showing', env.save.el.open === false);
}

{
	const env = makeVisitorEnv({ desktop: true, stored: { vanceSavePopup: JSON.stringify({ at: NOW - 30 * DAY }) } });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	check('save: a monthly dialog is shown again thirty days after the last showing', env.save.el.open === true);
}

{
	const env = makeVisitorEnv({ desktop: true, preview: true, stored: { vanceSavePopup: JSON.stringify({ at: NOW - HOUR }) } });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	check('save: the preview opens the dialog even when it was just shown', env.save.el.open === true);
}

{
	const env = makeVisitorEnv({ desktop: true, preview: true });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	check('save: the preview records no showing for the frequency', env.store.has('vanceSavePopup') === false);
	check('save: the preview writes no shared rest record', env.store.has('vancePopupLast') === false);
}

{
	const env = makeVisitorEnv({ desktop: true });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	env.save.el.fire('mousedown', { target: {} });
	env.save.el.fire('click', { target: env.save.el });
	check('save: a text selection that ends outside the card does not close the dialog', env.save.el.open === true);
	env.save.el.fire('mousedown', { target: env.save.el });
	env.save.el.fire('click', { target: env.save.el });
	check('save: a click on the dimmed page closes the dialog', env.save.el.open === false);
}

{
	const env = makeVisitorEnv({ desktop: true });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	env.save.close.fire('click');
	check('save: the close button closes the dialog', env.save.el.open === false);
}

/* ===================================================================== */
// 6. the save dialog: the pending save is written on join only

{
	const env = makeVisitorEnv({ desktop: true });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	const ev = event();
	env.save.join1.fire('click', ev);
	const want = JSON.parse(env.session.get('vanceSaveAfterJoin'));
	check('join: the sign-up link writes the pending save with this article id', want.id === '8' && want.at === env.clock.now());
	check('join: the sign-up link still navigates (the default is not stopped)', ev.prevented === false);
}

{
	const env = makeVisitorEnv({ desktop: true });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	env.save.join2.fire('click', event());
	check('join: the sign-in link writes the pending save too', JSON.parse(env.session.get('vanceSaveAfterJoin')).id === '8');
}

{
	const env = makeVisitorEnv({ desktop: true });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	env.save.close.fire('click');
	env.save.later.fire('click');
	check('join: "No thanks" and the close button write no pending save', env.session.has('vanceSaveAfterJoin') === false);
}

{
	const env = makeVisitorEnv({ desktop: true, preview: true });
	env.clock.advance(5000);
	env.doc.fire('mouseout', { relatedTarget: null, clientY: 0 });
	const ev = event();
	env.save.join1.fire('click', ev);
	check('join: in the preview the link does nothing (the default is stopped)', ev.prevented === true);
	check('join: in the preview no pending save is written', env.session.has('vanceSaveAfterJoin') === false);
}

/* ===================================================================== */
// 7. the single.php block: saves the article after sign-in, once

{
	const btn = saveButton({ postId: '8', loggedIn: '1' });
	const session = tabSession(pending('8', NOW - 5 * 60000));
	runSingleBlock(session, [btn]);
	check('single: a signed-in reader who came back is saved to the article they asked for', btn.clicks === 1);
	check('single: the pending save is removed once it has been used', session.has('vanceSaveAfterJoin') === false);
}

{
	const btn = saveButton({ postId: '8', loggedIn: '1' });
	const session = tabSession(pending('8', NOW - 5 * 60000));
	runSingleBlock(session, [btn]);
	runSingleBlock(session, [btn]);
	check('single: a second run of the block in the same tab does not save again', btn.clicks === 1);
}

{
	const btn = saveButton({ postId: '9', loggedIn: '1' });
	const session = tabSession(pending('8', NOW - 60000));
	runSingleBlock(session, [btn]);
	check('single: a pending save for another article is not clicked on this one', btn.clicks === 0);
	check('single: a pending save for another article is kept for its own page', session.has('vanceSaveAfterJoin') === true);
}

{
	const btn = saveButton({ postId: '8', loggedIn: '0' });
	const session = tabSession(pending('8', NOW - 60000));
	runSingleBlock(session, [btn]);
	check('single: a reader still signed out is not saved', btn.clicks === 0);
}

{
	const btn = saveButton({ postId: '8', loggedIn: '1' });
	runSingleBlock(tabSession(pending('8', NOW - (HOUR - 60000))), [btn]);
	check('single: a pending save from 59 minutes ago is saved (inside the hour)', btn.clicks === 1);
}

{
	const btn = saveButton({ postId: '8', loggedIn: '1' });
	const session = tabSession(pending('8', NOW - HOUR));
	runSingleBlock(session, [btn]);
	check('single: a pending save from exactly one hour ago is not saved (the boundary)', btn.clicks === 0);
	check('single: an old pending save is removed, so it cannot fire later', session.has('vanceSaveAfterJoin') === false);
}

{
	const btn = saveButton({ postId: '8', loggedIn: '1', saved: true });
	const session = tabSession(pending('8', NOW - 60000));
	runSingleBlock(session, [btn]);
	check('single: an article already saved is not clicked again', btn.clicks === 0);
	check('single: the pending save is cleared when the article is already saved', session.has('vanceSaveAfterJoin') === false);
}

{
	const session = tabSession(pending('8', NOW - 60000));
	runSingleBlock(session, []);
	check('single: no save button on the page: nothing happens and no error is raised', session.has('vanceSaveAfterJoin') === true);
}

{
	const btn = saveButton({ postId: '8', loggedIn: '1' });
	const session = tabSession('not json {');
	runSingleBlock(session, [btn]);
	check('single: a damaged pending save is ignored without an error', btn.clicks === 0);
}

{
	const btn = saveButton({ postId: '8', loggedIn: '1' });
	runSingleBlock(tabSession(), [btn]);
	check('single: no pending save means no click', btn.clicks === 0);
}

// The save is the one the reader asked for: a pending save with the same id as the button, not the one next to it.
{
	const btn = saveButton({ postId: '8', loggedIn: '1' });
	const session = tabSession(pending(8, NOW - 60000));
	runSingleBlock(session, [btn]);
	check('single: the id is compared as text, so a number in the pending save still matches (control)', btn.clicks === 1);
}

/* ===================================================================== */
// 8. the lifted block is the real one, once, in the template

check('single: the lifted block is the one that reads vanceSaveAfterJoin', BLOCK[0].includes("getItem('vanceSaveAfterJoin')"));
check('single: the lifted block ends with its own closing call', /\}\)\(\);$/.test(BLOCK[0]));
check('single: the block appears exactly once in the template', SINGLE_SRC.split(BLOCK[0]).length === 2);

/* ---- result ----------------------------------------------------------------- */

if (fail.length) {
	console.log(fail.length + ' FAILED of ' + (pass + fail.length) + ':');
	fail.forEach((f) => console.log('  x  ' + f));
	process.exit(1);
}
console.log('OK — ' + pass + ' checks passed.');

})().catch((e) => {
	console.log('FAILED: the suite threw: ' + (e && e.stack ? e.stack : e));
	process.exit(1);
});
