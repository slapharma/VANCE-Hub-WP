/**
 * Tests for assets/js/daily-calm-popup.js: the "play Daily Calm" card that
 * shows to a visitor after 30 seconds or after half the page is scrolled.
 *
 * The real script runs in a Node vm context. The window, document, storage and
 * clock are small hand-written fakes. Nothing inside the script is mocked.
 *
 * The clock is fake: a timer fires only when a test advances time. There are no
 * sleeps.
 *
 * WHAT IS COVERED
 *   1  no card in the markup: no storage read, no timer, no listener
 *   2  shows after 30 seconds, not a moment earlier, and stores the time shown
 *   3  shows at half the page scrolled (the boundary is exact), never at the top
 *   4  shows once only: the timer is cleared by an early show, the scroll
 *      listener is removed, and a later close does not bring it back
 *   5  the 7-day rule: a stored time inside 7 days blocks the card, the exact
 *      7-day boundary shows it, and a stored value that is not a number does not block it
 *   6  storage that throws on read: never shows, and adds no listener
 *   7  storage that throws on write: never shows
 *   8  the close button hides the card, and so does Escape; another key does not
 *
 * Run: cd tests && node daily-calm-popup.test.js   (exits 1 when a check fails)
 */
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const SRC = fs.readFileSync(
	path.join(__dirname, '..', 'wp-content', 'themes', 'vance-health-hub', 'assets', 'js', 'daily-calm-popup.js'),
	'utf8'
);

const NOW = 1800000000000;
const DAY = 864e5;
const KEY = 'vance_dc_pop';

let pass = 0;
const fail = [];
function check(label, cond) {
	if (cond) {
		pass++;
	} else {
		fail.push(label);
	}
}

/**
 * Build the fake page and run the script in it.
 *
 * opts.noBox      no #vdc-pop element on the page
 * opts.stored     localStorage contents, key => string
 * opts.throwRead  localStorage.getItem throws
 * opts.throwWrite localStorage.setItem throws
 * opts.pageHeight document height in px (default 2000)
 * opts.innerHeight viewport height in px (default 800)
 */
function makeEnv(opts) {
	const o = opts || {};
	let now = NOW;
	let seq = 0;
	const timers = [];
	const scrollHandlers = [];
	const keyHandlers = [];
	const storage = { data: Object.assign({}, o.stored || {}), reads: 0, writes: 0 };

	function closeButton() {
		const handlers = [];
		return {
			handlers,
			addEventListener(type, fn) {
				if (type === 'click') {
					handlers.push(fn);
				}
			},
			click() {
				handlers.forEach((fn) => fn({}));
			},
		};
	}
	const close = o.noBox ? null : closeButton();
	const box = o.noBox
		? null
		: {
				hidden: true,
				querySelector(sel) {
					return sel === '[data-vdc-close]' ? close : null;
				},
		  };

	const localStorage = {
		getItem(k) {
			storage.reads++;
			if (o.throwRead) {
				throw new Error('storage blocked');
			}
			return Object.prototype.hasOwnProperty.call(storage.data, k) ? storage.data[k] : null;
		},
		setItem(k, v) {
			storage.writes++;
			if (o.throwWrite) {
				throw new Error('quota exceeded');
			}
			storage.data[k] = String(v);
		},
	};

	const win = {
		scrollY: 0,
		innerHeight: o.innerHeight || 800,
		addEventListener(type, fn) {
			if (type === 'scroll') {
				scrollHandlers.push(fn);
			}
		},
		removeEventListener(type, fn) {
			if (type === 'scroll') {
				const i = scrollHandlers.indexOf(fn);
				if (i >= 0) {
					scrollHandlers.splice(i, 1);
				}
			}
		},
	};

	const doc = {
		documentElement: { scrollHeight: o.pageHeight || 2000 },
		getElementById(id) {
			return id === 'vdc-pop' && box ? box : null;
		},
		addEventListener(type, fn) {
			if (type === 'keydown') {
				keyHandlers.push(fn);
			}
		},
	};

	function setTimeoutFake(fn, ms) {
		const t = { id: ++seq, due: now + (ms || 0), fn, live: true };
		timers.push(t);
		return t.id;
	}
	function clearTimeoutFake(id) {
		timers.forEach((t) => {
			if (t.id === id) {
				t.live = false;
			}
		});
	}
	// Run every live timer that is due by the new time, in order of due time.
	function advance(ms) {
		const end = now + ms;
		for (;;) {
			const due = timers.filter((t) => t.live && t.due <= end).sort((a, b) => a.due - b.due || a.id - b.id);
			if (due.length === 0) {
				break;
			}
			now = due[0].due;
			due[0].live = false;
			due[0].fn();
		}
		now = end;
	}

	const ctx = vm.createContext({
		window: win,
		document: doc,
		localStorage,
		Date: { now: () => now },
		setTimeout: setTimeoutFake,
		clearTimeout: clearTimeoutFake,
	});
	vm.runInContext(SRC, ctx);

	return {
		box,
		storage,
		timers,
		scrollHandlers,
		keyHandlers,
		win,
		advance,
		scroll(y) {
			win.scrollY = y;
			scrollHandlers.slice().forEach((fn) => fn({}));
		},
		key(k) {
			keyHandlers.slice().forEach((fn) => fn({ key: k }));
		},
		clickClose() {
			close.click();
		},
		liveTimers() {
			return timers.filter((t) => t.live).length;
		},
		getNow() {
			return now;
		},
	};
}

/* ===================================================================== */
/* 1. No card in the markup                                               */
/* ===================================================================== */

{
	const env = makeEnv({ noBox: true });
	env.advance(60000);
	env.scroll(1500);
	check('no box: the script reads no storage', env.storage.reads === 0);
	check('no box: no timer is set', env.liveTimers() === 0);
	check('no box: no scroll listener is added', env.scrollHandlers.length === 0);
	check('no box: no key listener is added', env.keyHandlers.length === 0);
}

/* ===================================================================== */
/* 2. Shows after 30 seconds                                              */
/* ===================================================================== */

{
	const env = makeEnv({});
	check('30 s: the card starts hidden', env.box.hidden === true);
	env.advance(29999);
	check('30 s: still hidden at 29.999 s', env.box.hidden === true);
	env.advance(1);
	check('30 s: shown at exactly 30 s', env.box.hidden === false);
	check('30 s: the time shown is stored under the script key', env.storage.data[KEY] === String(NOW + 30000));
	check('30 s: one write to storage', env.storage.writes === 1);
}

// The stored time is the time of showing, not the time the script loaded.
{
	const env = makeEnv({});
	env.advance(5000);
	env.scroll(200);
	check('stored time: a scroll show at 5 s stores 5 s, not 0 s', env.storage.data[KEY] === String(NOW + 5000));
}

/* ===================================================================== */
/* 3. Shows at half the page                                              */
/* ===================================================================== */

// Page 2000 px, viewport 800 px. (scrollY + 800) / 2000 must reach 0.5, so scrollY 200 is the first.
{
	const env = makeEnv({ pageHeight: 2000, innerHeight: 800 });
	env.scroll(199);
	check('half page: scrolled to 199 px (just under half) does not show', env.box.hidden === true);
	env.scroll(200);
	check('half page: scrolled to exactly half shows the card', env.box.hidden === false);
	check('half page: the show at 0 s stores the load time', env.storage.data[KEY] === String(NOW));
}

// At the top of a page that fits the screen the ratio is 1, but scrollY 0 must not show it.
{
	const env = makeEnv({ pageHeight: 800, innerHeight: 800 });
	env.scroll(0);
	check('half page: at the top of the page the card does not show, even when the ratio is 1', env.box.hidden === true);
	check('half page: at the top, nothing is stored', env.storage.writes === 0);
}

/* ===================================================================== */
/* 4. Once only                                                           */
/* ===================================================================== */

{
	const env = makeEnv({});
	env.scroll(200);
	check('once: an early show happens', env.box.hidden === false);
	env.advance(30000);
	check('once: the 30 s timer is cleared, so the card is not stored twice', env.storage.writes === 1);
	check('once: the scroll listener is removed after the show', env.scrollHandlers.length === 0);
	env.clickClose();
	check('once: closing hides the card', env.box.hidden === true);
	env.scroll(1500);
	env.advance(60000);
	check('once: after a close, a later scroll or timer does not bring it back', env.box.hidden === true);
	check('once: still one write after the close', env.storage.writes === 1);
}

/* ===================================================================== */
/* 5. The 7-day rule                                                      */
/* ===================================================================== */

// Stored one day ago: inside the 7 days, so the card stays hidden even after 30 s.
{
	const env = makeEnv({ stored: { [KEY]: String(NOW - DAY) } });
	env.advance(60000);
	env.scroll(200);
	check('7 days: a card shown a day ago does not show again', env.box.hidden === true);
	check('7 days: nothing is written when the card is blocked', env.storage.writes === 0);
}

// Stored 7 days minus 1 ms ago: still inside the window.
{
	const env = makeEnv({ stored: { [KEY]: String(NOW - (7 * DAY - 1)) } });
	env.advance(60000);
	check('7 days: 1 ms short of 7 days still blocks the card', env.box.hidden === true);
}

// Stored exactly 7 days ago: the window has passed, so the card shows.
{
	const env = makeEnv({ stored: { [KEY]: String(NOW - 7 * DAY) } });
	env.advance(30000);
	check('7 days: exactly 7 days after the last show, the card shows again', env.box.hidden === false);
}

// A stored value that is not a number reads as 0, so the card is not blocked by bad data.
{
	const env = makeEnv({ stored: { [KEY]: 'not-a-time' } });
	env.advance(30000);
	check('7 days: a stored value that is not a number does not block the card', env.box.hidden === false);
}

/* ===================================================================== */
/* 6. Storage throws on read                                              */
/* ===================================================================== */

{
	const env = makeEnv({ throwRead: true });
	env.advance(60000);
	env.scroll(1500);
	check('read throws: the card never shows, even after 60 s and a full scroll', env.box.hidden === true);
	check('read throws: no timer is set', env.liveTimers() === 0);
	check('read throws: no scroll listener is added', env.scrollHandlers.length === 0);
	check('read throws: no key listener is added', env.keyHandlers.length === 0);
	check('read throws: nothing is written', env.storage.writes === 0);
}

/* ===================================================================== */
/* 7. Storage throws on write                                             */
/* ===================================================================== */

{
	const env = makeEnv({ throwWrite: true });
	env.advance(30000);
	check('write throws: the card does not show at 30 s', env.box.hidden === true);
	env.scroll(200);
	check('write throws: the card does not show on a half-page scroll either', env.box.hidden === true);
	check('write throws: the write was attempted, and it failed', env.storage.writes >= 1);
}

// Negative control for section 7: the same page with working storage does show.
{
	const env = makeEnv({});
	env.advance(30000);
	check('write works: the same page shows the card (negative control for the write-throws case)', env.box.hidden === false);
}

/* ===================================================================== */
/* 8. Close and Escape                                                    */
/* ===================================================================== */

{
	const env = makeEnv({});
	env.advance(30000);
	check('close: the card is shown before the close button is pressed', env.box.hidden === false);
	env.clickClose();
	check('close: the close button hides the card', env.box.hidden === true);
}

{
	const env = makeEnv({});
	env.advance(30000);
	env.key('Enter');
	check('escape: another key does not hide the card', env.box.hidden === false);
	env.key('Escape');
	check('escape: the Escape key hides the card', env.box.hidden === true);
}

{
	const env = makeEnv({});
	env.key('Escape');
	env.advance(30000);
	check('escape: a press before the card shows does not stop it showing later', env.box.hidden === false);
}

/* ---- report ----------------------------------------------------------------- */

if (fail.length) {
	fail.forEach((f) => console.log('not ok - ' + f));
	console.log('\nFAIL - ' + fail.length + ' of ' + (pass + fail.length) + ' checks failed.');
	process.exitCode = 1;
} else {
	console.log('OK - ' + pass + ' checks passed.');
}
