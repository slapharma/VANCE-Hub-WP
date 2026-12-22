/**
 * assets/js/daily-calm-popup.js: the Daily Calm card. vance-popups.js decides
 * when it opens, so this runs the script against a fake scheduler and checks
 * what it registers and what its show() and allowed() do.
 *
 * Run: cd tests && node daily-calm-popup.test.js
 */
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const SRC = fs.readFileSync(path.join(__dirname, '..', 'wp-content', 'themes', 'vance-health-hub', 'assets', 'js', 'daily-calm-popup.js'), 'utf8');
const NOW = 1800000000000;
const DAY = 864e5;
const KEY = 'vance_dc_pop';

let pass = 0;
const fail = [];
function check(label, cond) { if (cond) { pass++; } else { fail.push(label); } }

function run(o = {}) {
	const armed = [];
	const keys = [];
	const ready = [];
	const data = Object.assign({}, o.stored || {});
	let onClose = null;
	const box = { hidden: true, querySelector: () => ({ addEventListener: (t, fn) => { onClose = fn; } }) };
	const window = o.noScheduler ? {} : { VancePopups: { arm: (p) => armed.push(p), isTyping: () => !!o.typing } };
	const document = {
		readyState: o.loading ? 'loading' : 'complete',
		documentElement: {},
		getElementById: (id) => (id === 'vdc-pop' && !o.noBox ? box : null),
		addEventListener: (t, fn) => { if (t === 'keydown') { keys.push(fn); } else { ready.push(fn); } },
	};
	const localStorage = {
		getItem: (k) => { if (o.throwRead) { throw new Error('blocked'); } return k in data ? data[k] : null; },
		setItem: (k, v) => { if (o.throwWrite) { throw new Error('full'); } data[k] = String(v); },
	};
	vm.runInContext(SRC, vm.createContext({ window, document, localStorage, Date: { now: () => NOW } }));
	return { box, armed, data, ready, document, close: () => onClose(), key: (k) => keys.forEach((fn) => fn({ key: k })) };
}

let e = run();
check('registers one popup', e.armed.length === 1);
const p = e.armed[0];
check('waits for half the page', p.when === 'depth' && p.depthOf === e.document.documentElement);
check('opens after the other site popups', p.priority === 50);
check('hidden until the scheduler shows it', e.box.hidden === true && !(KEY in e.data));
check('allowed when due', p.allowed() === true);
p.show();
check('show() reveals the card', e.box.hidden === false);
check('show() stores the time', e.data[KEY] === String(NOW));
check('not allowed again after the show', p.allowed() === false);
e.close();
check('close button hides it', e.box.hidden === true);

for (const k of ['Escape', 'Esc']) {
	e = run(); e.armed[0].show(); e.key('Enter');
	check(k + ': another key leaves it open', e.box.hidden === false);
	e.key(k);
	check(k + ' hides it', e.box.hidden === true);
}

check('inside 7 days: not registered', run({ stored: { [KEY]: String(NOW - (7 * DAY - 1)) } }).armed.length === 0);
check('at 7 days: registered', run({ stored: { [KEY]: String(NOW - 7 * DAY) } }).armed.length === 1);
check('bad stored value: registered', run({ stored: { [KEY]: 'x' } }).armed.length === 1);
check('no card in the page: nothing', run({ noBox: true }).armed.length === 0);
check('storage cannot be read: nothing', run({ throwRead: true }).armed.length === 0);
check('no scheduler: no error, card stays hidden', run({ noScheduler: true }).box.hidden === true);
e = run({ throwWrite: true }); e.armed[0].show();
check('storage cannot be written: card stays hidden', e.box.hidden === true);
check('not allowed while the reader types', run({ typing: true }).armed[0].allowed() === false);
e = run({ loading: true });
check('loading page: waits', e.armed.length === 0 && e.ready.length === 1);
e.ready[0]();
check('loading page: registers when ready', e.armed.length === 1);

if (fail.length) {
	fail.forEach((f) => console.log('not ok - ' + f));
	console.log('FAIL - ' + fail.length + ' of ' + (pass + fail.length));
	process.exitCode = 1;
} else {
	console.log('OK - ' + pass + ' checks passed.');
}
