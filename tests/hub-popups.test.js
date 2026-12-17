/**
 * Tests for the shared popup rule in assets/js/vance-popups.js, and for the
 * VANCE-Ai intro's arming in assets/js/vance-askai.js (initArticleIntro).
 *
 * The real vance-popups.js is run inside a Node vm context with hand-written
 * stubs for window, document, localStorage, fetch and the clock. Nothing is
 * mocked inside the file under test. The clock is fake: setTimeout and
 * setInterval only run when a test advances time, so no test sleeps.
 *
 * The askai check runs the real initArticleIntro() source, cut out of
 * vance-askai.js, in its own context. The rest of that 1900-line file needs a
 * full DOM, so only that one function is run.
 *
 * Run: cd tests && node hub-popups.test.js
 */
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const THEME = path.join(__dirname, '..', 'wp-content', 'themes', 'vance-health-hub');
const POPUPS_SRC = fs.readFileSync(path.join(THEME, 'assets', 'js', 'vance-popups.js'), 'utf8');
const ASKAI_SRC = fs.readFileSync(path.join(THEME, 'assets', 'js', 'vance-askai.js'), 'utf8');

const NOW = 1800000000000;
const HOUR = 60 * 60 * 1000;
const KEY = 'vancePopupLast';
const AJAX = 'https://example.test/wp-admin/admin-ajax.php';

let pass = 0;
const fail = [];
function check(label, cond) { if (cond) { pass++; } else { fail.push(label); } }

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

function classListOf(set) {
	return {
		add: (c) => { set.add(c); },
		remove: (c) => { set.delete(c); },
		contains: (c) => set.has(c)
	};
}

function element(id, o) {
	o = o || {};
	const classes = new Set(o.classes || []);
	const attrs = Object.assign({}, o.attrs || {});
	const listeners = {};
	return {
		id: id,
		hidden: !!o.hidden,
		offsetWidth: 0,
		style: Object.assign({}, o.style || {}),
		classList: classListOf(classes),
		getAttribute: (name) => (Object.prototype.hasOwnProperty.call(attrs, name) ? attrs[name] : null),
		// The popup script asks only for '[data-mpop-close]'.
		querySelectorAll: () => (o.buttons || []),
		addEventListener: (type, fn) => { (listeners[type] = listeners[type] || []).push(fn); },
		fire: (type, ev) => { (listeners[type] || []).slice().forEach((fn) => fn(ev || {})); },
		listenerCount: (type) => (listeners[type] || []).length
	};
}

function makeDocument(elements, bodyClasses, banner, active) {
	const byId = {};
	elements.forEach((e) => { byId[e.id] = e; });
	const listeners = {};
	return {
		readyState: 'complete',
		activeElement: active || null,
		body: { classList: classListOf(new Set(bodyClasses)) },
		getElementById: (id) => (Object.prototype.hasOwnProperty.call(byId, id) ? byId[id] : null),
		querySelector: (sel) => (sel === '.cmplz-cookiebanner' ? banner : null),
		addEventListener: (type, fn) => { (listeners[type] = listeners[type] || []).push(fn); },
		removeEventListener: (type, fn) => { listeners[type] = (listeners[type] || []).filter((f) => f !== fn); },
		fire: (type, ev) => { (listeners[type] || []).slice().forEach((fn) => fn(ev || {})); },
		listenerCount: (type) => (listeners[type] || []).length
	};
}

/**
 * One browser page view. o: cfg (window.vancePopupsCfg), stored (raw value
 * under the popup key), lsThrows, banner (cookie banner showing), bodyClasses,
 * elements (DOM elements the page has).
 */
function makeEnv(o) {
	o = o || {};
	const clock = makeClock(NOW);
	const store = new Map();
	if (o.stored !== undefined) { store.set(KEY, o.stored); }
	const localStorage = o.lsThrows
		? { getItem: () => { throw new Error('storage denied'); }, setItem: () => { throw new Error('storage denied'); } }
		: { getItem: (k) => (store.has(k) ? store.get(k) : null), setItem: (k, v) => { store.set(k, String(v)); } };
	const banner = o.banner ? element('', { classes: ['cmplz-cookiebanner', 'cmplz-show'] }) : null;
	const document = makeDocument(o.elements || [], o.bodyClasses || [], banner, o.active);
	const fetchCalls = [];
	const win = {
		localStorage: localStorage,
		vancePopupsCfg: o.cfg,
		// The depth rule reads the window height. 800 px, unless a test says otherwise.
		innerHeight: o.innerHeight === undefined ? 800 : o.innerHeight,
		setTimeout: clock.setTimeout,
		clearTimeout: clock.clearTimeout,
		setInterval: clock.setInterval,
		clearInterval: clock.clearInterval,
		fetch: (url, init) => { fetchCalls.push({ url: url, init: init }); return Promise.resolve({ ok: true }); }
	};
	const winListeners = {};
	win.addEventListener = (type, fn) => { (winListeners[type] = winListeners[type] || []).push(fn); };
	win.removeEventListener = (type, fn) => { winListeners[type] = (winListeners[type] || []).filter((f) => f !== fn); };

	const ctx = { window: win, document: document, Date: { now: clock.now }, URLSearchParams: URLSearchParams };
	vm.createContext(ctx);
	vm.runInContext(POPUPS_SRC, ctx, { filename: 'vance-popups.js' });

	return {
		clock: clock,
		store: store,
		fetchCalls: fetchCalls,
		banner: banner,
		document: document,
		scroll: () => { (winListeners.scroll || []).slice().forEach((fn) => fn({})); },
		arm: (spec) => win.VancePopups.arm(spec)
	};
}

/** A popup that records how often its rules and its show() ran. */
function spy(o) {
	const s = { shows: 0, asked: 0 };
	s.spec = {
		id: o.id,
		priority: o.priority,
		when: o.when,
		depthOf: o.depthOf,
		ignoreRest: !!o.ignoreRest,
		allowed: () => { s.asked++; return o.allowed === undefined ? true : o.allowed; },
		show: () => { s.shows++; }
	};
	return s;
}

/** The member popup markup, as inc/hub-popups.php prints it. */
function memberPopup(o) {
	o = o || {};
	const close = element('', { attrs: { 'data-mpop-close': '' }, classes: ['vance-mpop__close'] });
	const later = element('', { attrs: { 'data-mpop-close': '' }, classes: ['vance-mpop__later'] });
	// A native dialog: the browser owns open, Escape, the focus and the dimming.
	const el = element('vance-member-popup', {
		attrs: {
			'data-welcome': o.welcome ? '1' : '0',
			'data-member': o.member === undefined ? 'm-a' : o.member,
			'data-record': o.record === undefined ? AJAX : o.record,
			'data-nonce': o.nonce === undefined ? 'n-123' : o.nonce
		},
		buttons: [close, later]
	});
	el.open = false;
	el.modals = 0;
	el.focused = 0;
	el.focus = () => { el.focused += el.open ? 1 : 0; };
	if (!o.oldBrowser) {
		el.showModal = () => { el.open = true; el.modals++; };
	}
	el.close = () => { el.open = false; };
	return el;
}
function memberButtons(el) { return el.querySelectorAll('[data-mpop-close]'); }

/* ---- 1. the normal case, timing and nothing before scroll ------------------ */

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.clock.advance(60000);
	check('nothing opens before the first scroll', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1399);
	check('a popup does not open 1399 ms after the scroll', p.shows === 0);
	env.clock.advance(1);
	check('a popup opens exactly 1400 ms after the first scroll', p.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	env.scroll();
	env.clock.advance(60000);
	check('a second scroll does not open the popup again', p.shows === 1);
}

/* ---- 2. the cookie banner guard -------------------------------------------- */

{
	const env = makeEnv({ cfg: { restHours: 24 }, banner: true });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(5000);
	check('does not open while the cookie banner is showing', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, banner: true });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(2999);
	env.banner.classList.remove('cmplz-show');
	env.clock.advance(1);
	check('the poll sees the answered banner at 3000 ms and opens nothing yet', p.shows === 0);
	env.clock.advance(1399);
	check('opens 1400 ms after the banner was answered (not before)', p.shows === 0);
	env.clock.advance(1);
	check('opens 1400 ms after the banner was answered', p.shows === 1);
}

/* ---- 3. the other modals and the VANCE-Ai chat ----------------------------- */

{
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [element('vance-quiz-modal', { classes: ['is-open'] })] });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('does not open over an open quiz modal', p.shows === 0);
	check('does not record a showing it did not make', !env.store.has(KEY));
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [element('vance-clinical-info-modal', { classes: ['is-open'] })] });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('does not open over an open clinical info modal', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [element('vance-tool-modal', { classes: ['is-open'] })] });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('does not open over an open tool modal', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [element('vance-reg-overlay', { classes: ['is-open'] })] });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('does not open over an open quick register overlay', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [element('guest-save-modal', { style: { display: 'flex' } })] });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('does not open over the guest save modal while it is shown (display flex)', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [element('guest-save-modal', { style: { display: 'none' } })] });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('a hidden guest save modal (display none) does not block the popup', p.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, bodyClasses: ['vance-askai-open'] });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('does not open while the VANCE-Ai chat is open (body.vance-askai-open)', p.shows === 0);
}

/* ---- 4. one popup per page view, lowest priority first --------------------- */

{
	const env = makeEnv({ cfg: { restHours: 0 } });
	const a = spy({ id: 'askai', priority: 20 });
	const b = spy({ id: 'member', priority: 10 });
	env.arm(a.spec);
	env.arm(b.spec);
	env.scroll();
	env.clock.advance(1400);
	check('only one popup opens per page view: the lower priority number opens', b.shows === 1);
	check('the other popup does not open in the same page view', a.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 0 } });
	const a = spy({ id: 'askai', priority: 20 });
	const b = spy({ id: 'member', priority: 10 });
	env.arm(a.spec);
	env.arm(b.spec);
	env.scroll();
	env.clock.advance(1400);
	env.clock.advance(2 * HOUR);
	check('the second popup still does not open later in the same page view (rest is 0)', a.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 0 } });
	const first = spy({ id: 'member', priority: 10, allowed: false });
	const second = spy({ id: 'askai', priority: 20 });
	env.arm(first.spec);
	env.arm(second.spec);
	env.scroll();
	env.clock.advance(1400);
	check('an ineligible first popup lets the second one open', second.shows === 1);
	check('the ineligible popup was asked and did not open', first.shows === 0 && first.asked === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const a = spy({ id: 'askai', priority: 20 });
	const b = spy({ id: 'member', priority: 10 });
	env.arm(a.spec);
	env.arm(b.spec);
	env.scroll();
	env.clock.advance(1400);
	check('the record names the popup that opened', JSON.parse(env.store.get(KEY)).id === 'member');
}

/* ---- 5. the rest time between two different popups ------------------------- */

{
	const env = makeEnv({ cfg: { restHours: 24 }, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const p = spy({ id: 'member', priority: 10 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('a different popup waits inside the rest time (shown an hour ago, rest 24 h)', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, stored: JSON.stringify({ id: 'member', at: NOW - HOUR }) });
	const p = spy({ id: 'member', priority: 10 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('the same popup is not held back by its own earlier showing', p.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const p = spy({ id: 'member', priority: 10, ignoreRest: true });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('ignoreRest lets a popup open inside another popup\'s rest time', p.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, stored: JSON.stringify({ id: 'askai', at: NOW - 25 * HOUR }) });
	const p = spy({ id: 'member', priority: 10 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('the rest time is over after restHours (shown 25 h ago, rest 24 h)', p.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 0 }, stored: JSON.stringify({ id: 'askai', at: NOW }) });
	const p = spy({ id: 'member', priority: 10 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('restHours 0 means no rest: a different popup opens at once', p.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: '0' }, stored: JSON.stringify({ id: 'askai', at: NOW }) });
	const p = spy({ id: 'member', priority: 10 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('restHours given as the string "0" (wp_localize_script) also means no rest', p.shows === 1);
}

{
	const env = makeEnv({ cfg: {}, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const p = spy({ id: 'member', priority: 10 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('a missing restHours falls back to 24 hours', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'member', priority: 10 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('records the popup id and the time it opened', JSON.parse(env.store.get(KEY)).at === NOW + 1400);
}

/* ---- 6. storage that is corrupt or throws ---------------------------------- */

{
	const env = makeEnv({ cfg: { restHours: 24 }, stored: 'not json {' });
	const p = spy({ id: 'member', priority: 10 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('a corrupt stored record counts as no record: the popup opens', p.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, stored: JSON.stringify({ id: 'askai' }) });
	const p = spy({ id: 'member', priority: 10 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('a stored record with no time does not hold a popup back', p.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, lsThrows: true });
	const p = spy({ id: 'member', priority: 10 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('a throwing localStorage does not stop the popup opening', p.shows === 1);
}

/* ---- 7. the member popup ---------------------------------------------------- */

{
	const el = memberPopup();
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el] });
	env.scroll();
	env.clock.advance(1400);
	check('the member popup opens after the delay', el.open === true && el.modals === 1);
}

{
	const el = memberPopup();
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el] });
	env.scroll();
	env.clock.advance(1400);
	const body = env.fetchCalls[0].init.body;
	check('the member popup POSTs the seen action to the record address', env.fetchCalls.length === 1 && env.fetchCalls[0].url === AJAX && env.fetchCalls[0].init.method === 'POST');
	check('the POST carries action vance_member_popup_seen', body.get('action') === 'vance_member_popup_seen');
	check('the POST carries the nonce from data-nonce', body.get('nonce') === 'n-123');
}

{
	const el = memberPopup({ record: '' });
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el] });
	env.scroll();
	env.clock.advance(1400);
	check('no request is sent when data-record is empty (Customizer preview)', env.fetchCalls.length === 0);
	check('the member popup still opens when data-record is empty', el.open === true);
}

{
	const el = memberPopup();
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el] });
	env.scroll();
	env.clock.advance(1400);
	memberButtons(el)[0].fire('click');
	check('the close button hides the member popup', el.open === false && el.modals === 1);
}

{
	const el = memberPopup();
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el] });
	env.scroll();
	env.clock.advance(1400);
	memberButtons(el)[1].fire('click');
	check('Not now hides the member popup', el.open === false && el.modals === 1);
}

{
	const el = memberPopup();
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el] });
	env.scroll();
	env.clock.advance(1400);
	check('the focus goes to the popup itself after it opens', el.focused === 1);
	el.fire('mousedown', { target: {} });
	el.fire('click', { target: {} });
	check('a click inside the card leaves the member popup open', el.open === true);
	el.fire('mousedown', { target: {} });
	el.fire('click', { target: el });
	check('a text selection that ends outside the card leaves the member popup open', el.open === true);
	el.fire('mousedown', { target: el });
	el.fire('click', { target: el });
	check('a click on the dimmed page closes the member popup', el.open === false);
}

['INPUT', 'TEXTAREA', 'SELECT', 'IFRAME'].forEach((tag) => {
	const el = memberPopup();
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el], active: { tagName: tag } });
	env.scroll();
	env.clock.advance(1400);
	check('the member popup does not open while the focus is in ' + tag, el.open === false);
	check('nothing is recorded while the focus is in ' + tag, env.fetchCalls.length === 0 && !env.store.has(KEY));
});

{
	const el = memberPopup();
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el], active: { tagName: 'DIV', isContentEditable: true } });
	env.scroll();
	env.clock.advance(1400);
	check('the member popup does not open while the member types in an editable block', el.open === false);
}

{
	const el = memberPopup();
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el], active: { tagName: 'A' } });
	env.scroll();
	env.clock.advance(1400);
	check('the member popup opens when the focus is on a link (control)', el.open === true);
}

{
	const el = memberPopup({ welcome: true });
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el], stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	env.scroll();
	env.clock.advance(1400);
	check('the welcome popup ignores the rest time', el.open === true);
}

{
	const el = memberPopup({ welcome: false });
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el], stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	env.scroll();
	env.clock.advance(1400);
	check('a member popup that is not the welcome waits inside the rest time (control)', el.open === false);
}

{
	const el = memberPopup();
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el], stored: JSON.stringify({ id: 'member', who: 'm-a', at: NOW - HOUR }) });
	env.scroll();
	env.clock.advance(1400);
	check('the member popup is not shown twice in 24 hours in one browser', el.open === false);
}

{
	const el = memberPopup();
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el], stored: JSON.stringify({ id: 'member', who: 'm-a', at: NOW - 25 * HOUR }) });
	env.scroll();
	env.clock.advance(1400);
	check('the member popup shows again after 24 hours in one browser', el.open === true);
}

{
	const el = memberPopup();
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el] });
	const visitor = spy({ id: 'askai', priority: 20 });
	env.arm(visitor.spec);
	env.scroll();
	env.clock.advance(1400);
	check('the member popup (priority 10) opens before a visitor popup (priority 20)', el.open === true && visitor.shows === 0);
}

{
	const el = memberPopup({ oldBrowser: true });
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el] });
	env.scroll();
	env.clock.advance(1400);
	check('a browser with no showModal() gets no popup and no record', el.open === false && env.fetchCalls.length === 0 && !env.store.has(KEY));
}

{
	const css = fs.readFileSync(path.join(THEME, 'assets', 'css', 'vance-popups.css'), 'utf8');
	check('a closed popup is hidden by the stylesheet too, for a browser with no dialog', css.includes('.vance-mpop:not([open]) { display: none; }'));
}

/* ---- 7b. two members on one browser; a popup that registers late ----------- */

{
	const el = memberPopup({ member: 'm-b' });
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [el], stored: JSON.stringify({ id: 'member', who: 'm-a', at: NOW - HOUR }) });
	env.scroll();
	env.clock.advance(1400);
	check('a second member on the same browser still sees the popup', el.open === true);
	check('the record now names the second member', JSON.parse(env.store.get(KEY)).who === 'm-b');
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'askai', priority: 20 });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('a popup with no member stores an empty member', JSON.parse(env.store.get(KEY)).who === '');
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const early = spy({ id: 'askai', priority: 20, allowed: false });
	const late = spy({ id: 'guide', priority: 30 });
	env.arm(early.spec);
	env.scroll();
	env.clock.advance(5000);
	env.arm(late.spec);
	env.clock.advance(5000);
	check('a late popup waits for the next scroll', late.shows === 0);
	env.scroll();
	env.clock.advance(1400);
	check('a popup that registers after the first scroll opens on the next one', late.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 0 } });
	const first = spy({ id: 'askai', priority: 20 });
	const late = spy({ id: 'guide', priority: 10 });
	env.arm(first.spec);
	env.scroll();
	env.clock.advance(1400);
	env.arm(late.spec);
	env.scroll();
	env.clock.advance(5000);
	check('a late popup does not open when one already opened in this page view', first.shows === 1 && late.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 0 } });
	const first = spy({ id: 'askai', priority: 20 });
	const late = spy({ id: 'guide', priority: 10 });
	env.arm(first.spec);
	env.scroll();
	env.clock.advance(700);
	env.arm(late.spec);
	env.scroll();
	env.clock.advance(5000);
	check('a popup that registers during the delay still gives one popup in total', first.shows + late.shows === 1);
}

/* ---- 8. the real initArticleIntro() in vance-askai.js ---------------------- */

// Lift the one function out of the real file, from its tab-indented opening
// line to its closing brace, and run it. The rest of the file needs a full DOM.
const LIFT = ASKAI_SRC.match(/\tfunction initArticleIntro\(\) \{[\s\S]*?\r?\n\t\}/);
if (!LIFT) {
	console.log('FAILED: could not find initArticleIntro() in vance-askai.js');
	process.exit(1);
}

function runIntro(o) {
	const calls = [];
	const ctx = {
		CFG: { postId: o.postId, introEnabled: o.introEnabled },
		introFrequencyAllows: function introFrequencyAllows() { return true; },
		showIntro: function showIntro() {},
		document: { getElementById: (id) => (o.inline && id === 'vance-askai-inline' ? {} : null) },
		window: o.popups ? { VancePopups: { arm: (spec) => { calls.push(spec); } } } : {}
	};
	vm.createContext(ctx);
	vm.runInContext(LIFT[0] + '\ninitArticleIntro();', ctx, { filename: 'vance-askai.js (initArticleIntro)' });
	return { calls: calls, ctx: ctx };
}

{
	const r = runIntro({ postId: 42, introEnabled: true, popups: true });
	check('the intro arms the popup rule for a visitor reading an article', r.calls.length === 1);
	check('the intro is armed with the id askai', r.calls[0] && r.calls[0].id === 'askai');
	check('the intro is armed at priority 20 (after the member popup)', r.calls[0] && r.calls[0].priority === 20);
	check('the intro asks its own frequency rule (allowed is introFrequencyAllows)', r.calls[0] && r.calls[0].allowed === r.ctx.introFrequencyAllows);
	check('the intro opens with showIntro', r.calls[0] && r.calls[0].show === r.ctx.showIntro);
}

{
	const r = runIntro({ postId: 0, introEnabled: true, popups: true });
	check('the intro is not armed on a page with no post (postId 0)', r.calls.length === 0);
}

{
	const r = runIntro({ postId: 42, introEnabled: false, popups: true });
	check('the intro is not armed when introEnabled is false (a signed-in member)', r.calls.length === 0);
}

{
	const r = runIntro({ postId: 42, introEnabled: true, popups: false });
	check('the intro is not armed when the popup rule is not loaded', r.calls.length === 0);
}

{
	const r = runIntro({ postId: 42, introEnabled: true, popups: true, inline: true });
	check('the intro is not armed when the inline VANCE-Ai block is on the page', r.calls.length === 0);
}

/* ---- 9. the depth rule: half of an element on screen ----------------------- */

/** An element that is read. Its top moves with the scroll, as on screen. */
function articleAt(top, height) {
	return { height: height === undefined ? 1000 : height, top: top, getBoundingClientRect() { return { top: this.top, height: this.height }; } };
}

{
	const article = articleAt(301);
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'guide', priority: 30, when: 'depth', depthOf: article });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(5000);
	check('depth: does not open while 499 of the 1000 px element is on screen', p.shows === 0);
}

{
	const article = articleAt(300);
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'guide', priority: 30, when: 'depth', depthOf: article });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1399);
	check('depth: a popup reached at half does not open 1399 ms after the scroll', p.shows === 0);
	env.clock.advance(1);
	check('depth: opens 1400 ms after the scroll that reaches exactly half of the element', p.shows === 1);
}

{
	const article = articleAt(900);
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'guide', priority: 30, when: 'depth', depthOf: article });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('depth before ready: a scroll that has not reached half opens nothing, and the page is now ready', p.shows === 0);
	article.top = 300;
	env.scroll();
	check('depth: once the page is ready, a scroll that reaches half opens the popup at once', p.shows === 1);
}

{
	const article = articleAt(300);
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'guide', priority: 30, when: 'depth', depthOf: article });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	env.scroll();
	env.clock.advance(60000);
	check('depth: the popup opens once, however far the reader scrolls on', p.shows === 1);
}

{
	const article = articleAt(300, 0);
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'guide', priority: 30, when: 'depth', depthOf: article });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(5000);
	check('depth: an element with no height never counts as read', p.shows === 0);
}

{
	const article = articleAt(300);
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [element('vance-quiz-modal', { classes: ['is-open'] })] });
	const p = spy({ id: 'guide', priority: 30, when: 'depth', depthOf: article });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('depth: does not open over an open quiz modal', p.shows === 0);
	check('depth: a popup blocked by a modal is not recorded, so it can show on a later page view', !env.store.has(KEY));
}

{
	const article = articleAt(300);
	const env = makeEnv({ cfg: { restHours: 24 } });
	const first = spy({ id: 'askai', priority: 10 });
	const p = spy({ id: 'guide', priority: 30, when: 'depth', depthOf: article });
	env.arm(first.spec);
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('depth: a popup that reaches half after another has opened in this view waits (one per view)', first.shows === 1 && p.shows === 0);
}

{
	const article = articleAt(300);
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'guide', priority: 30, when: 'depth', depthOf: article, allowed: false });
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('depth: a popup that may not show now is asked, and does not open', p.asked === 1 && p.shows === 0);
	check('depth: nothing is recorded for a popup that did not open', !env.store.has(KEY));
}

/* ---- 10. the exit rule: the mouse leaves through the top of the window ------ */

/** The mouse leaves the page. The defaults are a top exit onto nothing. */
function leave(env, o) {
	env.document.fire('mouseout', Object.assign({ relatedTarget: null, clientY: 0 }, o || {}));
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'save', priority: 40, when: 'exit' });
	env.arm(p.spec);
	env.clock.advance(5000);
	leave(env);
	check('exit: opens when the mouse leaves through the top five seconds after the page loaded', p.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'save', priority: 40, when: 'exit' });
	env.arm(p.spec);
	env.clock.advance(4999);
	leave(env);
	check('exit: a mouse that leaves before five seconds is not a reader leaving (4999 ms)', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'save', priority: 40, when: 'exit' });
	env.arm(p.spec);
	env.clock.advance(5000);
	leave(env, { relatedTarget: {} });
	check('exit: a mouse that moves onto another element is not a reader leaving', p.shows === 0);
	leave(env, { clientY: 1 });
	check('exit: a mouse that leaves below the top edge (clientY 1) is not a reader leaving', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'save', priority: 40, when: 'exit' });
	env.arm(p.spec);
	env.clock.advance(5000);
	leave(env, { clientY: -20 });
	check('exit: a mouse that leaves above the top edge (clientY below zero) counts as leaving', p.shows === 1);
}

{
	const modal = element('vance-quiz-modal', { classes: ['is-open'] });
	const env = makeEnv({ cfg: { restHours: 24 }, elements: [modal] });
	const p = spy({ id: 'save', priority: 40, when: 'exit' });
	env.arm(p.spec);
	env.clock.advance(5000);
	leave(env);
	check('exit: does not open over an open quiz modal', p.shows === 0);
	check('exit: the modal blocked it, so nothing is recorded', !env.store.has(KEY));
	modal.classList.remove('is-open');
	env.scroll();
	env.clock.advance(60000);
	check('exit: a blocked exit does not open later on a scroll', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, banner: true });
	const p = spy({ id: 'save', priority: 40, when: 'exit' });
	env.arm(p.spec);
	env.clock.advance(5000);
	leave(env);
	check('exit: does not open while the cookie banner is showing', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const first = spy({ id: 'askai', priority: 10 });
	const p = spy({ id: 'save', priority: 40, when: 'exit' });
	env.arm(first.spec);
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	env.clock.advance(4000);
	leave(env);
	check('exit: a scroll popup that opened first in this view means the exit does not open', first.shows === 1 && p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'save', priority: 40, when: 'exit', allowed: false });
	env.arm(p.spec);
	env.clock.advance(5000);
	leave(env);
	check('exit: a popup that may not show now is asked, and does not open', p.asked === 1 && p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const p = spy({ id: 'save', priority: 40, when: 'exit' });
	env.arm(p.spec);
	env.clock.advance(5000);
	leave(env);
	check('exit: waits inside the rest time after another popup', p.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 0 }, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const p = spy({ id: 'save', priority: 40, when: 'exit' });
	env.arm(p.spec);
	env.clock.advance(5000);
	leave(env);
	check('exit: with no rest time it opens inside another popup\'s showing (control)', p.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'save', priority: 40, when: 'exit' });
	env.arm(p.spec);
	env.clock.advance(5000);
	leave(env);
	leave(env);
	env.clock.advance(60000);
	check('exit: opens once in a page view, even if the mouse leaves again', p.shows === 1);
	check('exit: records its own id when it opens', JSON.parse(env.store.get(KEY)).id === 'save');
}

/* ---- 11. the turn rule: the popup that showed last gives way ---------------- */

{
	const env = makeEnv({ cfg: { restHours: 0 }, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const a = spy({ id: 'askai', priority: 10 });
	const b = spy({ id: 'member', priority: 20 });
	env.arm(a.spec);
	env.arm(b.spec);
	env.scroll();
	env.clock.advance(1400);
	check('turn: the popup that showed last gives way when another may open (the other one opens)', b.shows === 1 && a.shows === 0);
	check('turn: the record names the popup that took the turn', JSON.parse(env.store.get(KEY)).id === 'member');
}

{
	const env = makeEnv({ cfg: { restHours: 0 }, stored: JSON.stringify({ id: 'member', at: NOW - HOUR }) });
	const a = spy({ id: 'askai', priority: 10 });
	const b = spy({ id: 'guide', priority: 20 });
	env.arm(a.spec);
	env.arm(b.spec);
	env.scroll();
	env.clock.advance(1400);
	check('turn: a popup that did not show last is not asked to give way', a.shows === 1 && b.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const a = spy({ id: 'askai', priority: 10 });
	const b = spy({ id: 'member', priority: 20 });
	env.arm(a.spec);
	env.arm(b.spec);
	env.scroll();
	env.clock.advance(1400);
	check('turn: no turn when the other popup is resting (rest 24 h, shown an hour ago): the last popup opens', a.shows === 1 && b.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 0 }, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const a = spy({ id: 'askai', priority: 10 });
	const b = spy({ id: 'member', priority: 20, allowed: false });
	env.arm(a.spec);
	env.arm(b.spec);
	env.scroll();
	env.clock.advance(1400);
	check('turn: no turn when the other popup is not allowed (its own frequency): the last popup opens', a.shows === 1 && b.shows === 0);
	check('turn: the other popup was asked and did not open', b.asked === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 0 }, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const a = spy({ id: 'askai', priority: 10, ignoreRest: true });
	const b = spy({ id: 'member', priority: 20 });
	env.arm(a.spec);
	env.arm(b.spec);
	env.scroll();
	env.clock.advance(1400);
	check('turn: a popup that ignores the rest time never gives way (it opens, the other does not)', a.shows === 1 && b.shows === 0);
}

{
	const first = makeEnv({ cfg: { restHours: 0 } });
	const a1 = spy({ id: 'askai', priority: 10 });
	const b1 = spy({ id: 'member', priority: 20 });
	first.arm(a1.spec);
	first.arm(b1.spec);
	first.scroll();
	first.clock.advance(1400);
	const second = makeEnv({ cfg: { restHours: 0 }, stored: first.store.get(KEY) });
	const a2 = spy({ id: 'askai', priority: 10 });
	const b2 = spy({ id: 'member', priority: 20 });
	second.arm(a2.spec);
	second.arm(b2.spec);
	second.scroll();
	second.clock.advance(1400);
	const third = makeEnv({ cfg: { restHours: 0 }, stored: second.store.get(KEY) });
	const a3 = spy({ id: 'askai', priority: 10 });
	const b3 = spy({ id: 'member', priority: 20 });
	third.arm(a3.spec);
	third.arm(b3.spec);
	third.scroll();
	third.clock.advance(1400);
	check('turn: over three page views the two popups take turns (first, second, third)', a1.shows === 1 && b2.shows === 1 && a3.shows === 1 && b1.shows === 0 && a2.shows === 0 && b3.shows === 0);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const a = spy({ id: 'askai', priority: 10 });
	env.arm(a.spec);
	env.scroll();
	env.clock.advance(1400);
	check('one popup: the popup that showed last still opens when it is the only one (nothing changed)', a.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 0 }, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const a = spy({ id: 'askai', priority: 10 });
	env.arm(a.spec);
	env.scroll();
	env.clock.advance(1400);
	check('one popup: with no rest time it still opens after its own last showing (nothing changed)', a.shows === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 24 }, stored: JSON.stringify({ id: 'askai', at: NOW - HOUR }) });
	const a = spy({ id: 'askai', priority: 10, allowed: false });
	env.arm(a.spec);
	env.scroll();
	env.clock.advance(1400);
	check('one popup: when its own frequency says no, it does not open and is asked once (nothing changed)', a.shows === 0 && a.asked === 1);
}

/** The last popup against a rival that waits for the reader, shown this long ago. */
function turnAgainstWaiting(ago, rival) {
	const env = makeEnv({ cfg: { restHours: 0 }, stored: JSON.stringify({ id: 'askai', at: NOW - ago }) });
	const a = spy({ id: 'askai', priority: 10 });
	const b = spy(rival);
	env.arm(a.spec);
	env.arm(b.spec);
	env.scroll();
	env.clock.advance(1400);
	return { a: a.shows, b: b.shows };
}

{
	// On purpose: the rival gets the page view even when it still waits for the
	// reader. The limit of one week stops this from going on for ever.
	const WEEK = 7 * 24 * HOUR;
	const exit = { id: 'save', priority: 20, when: 'exit' };
	const depth = { id: 'guide', priority: 20, when: 'depth', depthOf: articleAt(900) };
	check('turn: the last popup gives way to an exit popup that still waits', turnAgainstWaiting(HOUR, exit).a === 0);
	check('turn: the last popup gives way to a depth popup that still waits', turnAgainstWaiting(HOUR, depth).a === 0);
	check('turn: it still gives way just before a week (the delay of 1400 ms counts)', turnAgainstWaiting(WEEK - 1401, exit).a === 0);
	check('turn: after a week it gives way no longer, so it cannot stay away for ever', turnAgainstWaiting(WEEK - 1400, exit).a === 1);
}

{
	const env = makeEnv({ cfg: { restHours: 24 } });
	const p = spy({ id: 'guide', priority: 10 });
	p.spec.preview = true;
	env.arm(p.spec);
	env.scroll();
	env.clock.advance(1400);
	check('preview: it opens and stores no showing', p.shows === 1 && !env.store.has(KEY));
}

{
	const env = makeEnv({});
	const a = spy({ id: 'askai', priority: 10 });
	const b = spy({ id: 'save', priority: 20, when: 'exit', allowed: false });
	env.arm(a.spec);
	env.arm(b.spec);
	env.clock.advance(5000);
	leave(env);
	check('exit: before the first scroll it never opens a popup that waits for a scroll', a.shows === 0);
	env.scroll();
	env.clock.advance(1400);
	check('exit: that popup still opens after the scroll', a.shows === 1);
}

/* ---- result ----------------------------------------------------------------- */

if (fail.length) {
	console.log(fail.length + ' FAILED of ' + (pass + fail.length) + ':');
	fail.forEach((f) => console.log('  x  ' + f));
	process.exit(1);
}
console.log('OK — ' + pass + ' checks passed.');
