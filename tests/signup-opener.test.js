/**
 * Runs the shared click handler from inc/register-modal.php against a fake DOM,
 * with a fake VanceRegisterModal. The join buttons in the two templates carry
 * data-vance-signup; the one delegated handler finds them with closest().
 *
 * The handler is extracted from the file rather than retyped, so the test cannot
 * pass against a version of the code that is not shipped. The button ids are
 * analytics hooks; the templates must keep them.
 *
 * Characterization: it records what the handler does today when the modal is
 * missing. The browser then follows the button's href (no preventDefault).
 *
 * WHAT IS COVERED
 *   1  each button, modal present: open({}) once, preventDefault once, one document listener;
 *      a click on a child element inside the button does the same
 *   2  modal undefined: no throw, no open, no preventDefault, the href is followed
 *   3  modal present but open is not a function: same as undefined
 *   4  one button missing from the page: no throw, the other button still works
 *   5  no buttons on the page at all: no throw, nothing opens, a plain link is followed
 *   6  a click on an element WITHOUT data-vance-signup does nothing (modal present)
 *
 * Run: node tests/signup-opener.test.js (from the repo root). Exit 1 on failure.
 */
const fs = require('fs');
const path = require('path');

const THEME = path.join(__dirname, '..', 'wp-content', 'themes', 'vance-health-hub');

const PAGES = [
  { file: 'page-turn-evidence-into-action.php',
    ids: ['evd-hero-join-btn', 'evd-cta-join-btn'] },
  { file: 'page-user-guide.php',
    ids: ['vug-onboarding-join-btn', 'vug-cta-join-btn'] },
];

/** Pull the shared click handler (the script that names data-vance-signup) out of register-modal.php. */
function extractHandler() {
  const src = fs.readFileSync(path.join(THEME, 'inc', 'register-modal.php'), 'utf8');
  const blocks = [...src.matchAll(/<script>([\s\S]*?)<\/script>/g)].map(m => m[1]);
  const js = blocks.find(b => b.includes('[data-vance-signup]'));
  if (!js) throw new Error('no data-vance-signup handler found in register-modal.php');
  if (js.includes('<?php')) throw new Error('unresolved PHP left in extracted handler');
  return js;
}

/* ---- the smallest DOM the handler touches ----------------------------- */

/** An element with a parent link, attributes and click listeners. */
function makeEl(attrs, parent) {
  const el = {
    attrs,
    parent,
    listeners: [],
    addEventListener(type, fn) { el.listeners.push({ type, fn }); },
    /** Only the selector the handler uses is supported; anything else fails loudly. */
    closest(sel) {
      if (sel !== '[data-vance-signup]') throw new Error('fake closest() only knows [data-vance-signup], got ' + sel);
      for (let n = el; n; n = n.parent) {
        if (n.attrs && Object.prototype.hasOwnProperty.call(n.attrs, 'data-vance-signup')) return n;
      }
      return null;
    },
  };
  return el;
}

/**
 * A page: a document that records click listeners, the given join buttons (each
 * with a child <span>), and a plain link that carries no attribute. Only the
 * buttons listed in `present` are added to the page.
 */
function makePage(ids, present) {
  const doc = {
    listeners: [],
    addEventListener(type, fn) { doc.listeners.push({ type, fn }); },
  };
  const els = {};
  ids.forEach(id => {
    if (!present.includes(id)) return;
    const btn = makeEl({ id, href: '/login/?tab=signup', 'data-vance-signup': '' }, doc);
    btn.child = makeEl({}, btn);
    els[id] = btn;
  });
  doc.plain = makeEl({ id: 'plain-link', href: '/somewhere-else/' }, doc);
  return { doc, els };
}

/**
 * Dispatch a click the way a browser does: it bubbles from the target up through
 * its ancestors to the document. A click that nothing prevented follows the href.
 */
function click(doc, target) {
  const ev = {
    target,
    prevents: 0,
    defaultPrevented: false,
    preventDefault() { ev.prevents++; ev.defaultPrevented = true; },
  };
  for (let n = target; n; n = n.parent) {
    n.listeners.filter(l => l.type === 'click').forEach(l => l.fn(ev));
  }
  return { prevents: ev.prevents, followsHref: !ev.defaultPrevented };
}

/** A fake VanceRegisterModal that records each open() argument. */
function fakeModal() {
  const calls = [];
  return { calls, open(arg) { calls.push(arg); } };
}

/** Run the handler against a page. Returns the page and any thrown error. */
function runPage(js, { modal, ids, present }) {
  const page = makePage(ids, present);
  const win = { VanceRegisterModal: modal };
  let threw = null;
  try {
    new Function('window', 'document', js)(win, page.doc);
  } catch (e) {
    threw = e;
  }
  return { ...page, threw };
}

/* ---- runner ------------------------------------------------------------ */

let pass = 0, fail = 0;
function check(name, got, want = true) {
  const ok = got === want;
  if (ok) { pass++; console.log('  ok   ' + name); }
  else { fail++; console.log('  FAIL ' + name + '\n       expected: ' + JSON.stringify(want) + '\n       got     : ' + JSON.stringify(got)); }
}

const js = extractHandler();

for (const page of PAGES) {
  const template = fs.readFileSync(path.join(THEME, page.file), 'utf8');

  console.log('\n===== ' + page.file + ' =====');

  console.log('\n-- each join button carries data-vance-signup and keeps its id --');
  for (const id of page.ids) {
    const attrBeforeId = new RegExp('data-vance-signup[^>]*' + id).test(template);
    const idBeforeAttr = new RegExp(id + '"[^>]*data-vance-signup').test(template);
    check(id + ': the template gives this button data-vance-signup', attrBeforeId || idBeforeAttr);
  }

  console.log('\n-- VanceRegisterModal present: each button opens the modal --');
  for (const id of page.ids) {
    const modal = fakeModal();
    const { doc, els, threw } = runPage(js, { modal, ids: page.ids, present: page.ids });
    check(id + ': handler runs without throwing', threw, null);
    check(id + ': exactly one click listener registered on the document', doc.listeners.filter(l => l.type === 'click').length, 1);
    const r = click(doc, els[id]);
    check(id + ': click calls open() once', modal.calls.length, 1);
    check(id + ': open() is called with {}', JSON.stringify(modal.calls[0]), '{}');
    check(id + ': click calls preventDefault once', r.prevents, 1);
    check(id + ': the href is not followed', r.followsHref, false);

    const childModal = fakeModal();
    const child = runPage(js, { modal: childModal, ids: page.ids, present: page.ids });
    const rc = click(child.doc, child.els[id].child);
    check(id + ': a click on a child element inside the button opens the modal once', childModal.calls.length, 1);
    check(id + ': a click on a child element is prevented once and the href is not followed', rc.prevents === 1 && rc.followsHref === false, true);
  }

  console.log('\n-- VanceRegisterModal undefined: no throw, the href is followed --');
  for (const id of page.ids) {
    const { doc, els, threw } = runPage(js, { modal: undefined, ids: page.ids, present: page.ids });
    check(id + ': handler runs without throwing', threw, null);
    const r = click(doc, els[id]);
    check(id + ': click does not call preventDefault', r.prevents, 0);
    check(id + ': the href is followed (the fallback)', r.followsHref, true);
  }

  console.log('\n-- VanceRegisterModal present but open is not a function --');
  for (const id of page.ids) {
    const { doc, els, threw } = runPage(js, { modal: { open: 'not a function' }, ids: page.ids, present: page.ids });
    check(id + ': handler runs without throwing', threw, null);
    const r = click(doc, els[id]);
    check(id + ': click does not call preventDefault', r.prevents, 0);
    check(id + ': the href is followed (the fallback)', r.followsHref, true);
  }

  console.log('\n-- only one of the two buttons is on the page --');
  {
    const only = page.ids[0];
    const modal = fakeModal();
    const { doc, els, threw } = runPage(js, { modal, ids: page.ids, present: [only] });
    check('handler runs without throwing when ' + page.ids[1] + ' is missing', threw, null);
    const r = click(doc, els[only]);
    check(only + ': still opens the modal once', modal.calls.length, 1);
    check(only + ': still prevents the href', r.prevents, 1);
    check(page.ids[1] + ': is not on the page', els[page.ids[1]] === undefined, true);
  }

  console.log('\n-- no join buttons on the page (for example a logged-in user) --');
  {
    const modal = fakeModal();
    const { doc, threw } = runPage(js, { modal, ids: page.ids, present: [] });
    check('handler runs without throwing', threw, null);
    const r = click(doc, doc.plain);
    check('a click on the plain link does not open the modal', modal.calls.length, 0);
    check('a click on the plain link is followed', r.followsHref, true);
  }

  console.log('\n-- a click on an element WITHOUT data-vance-signup does nothing (modal present) --');
  {
    const modal = fakeModal();
    const { doc, threw } = runPage(js, { modal, ids: page.ids, present: page.ids });
    check('handler runs without throwing', threw, null);
    const r = click(doc, doc.plain);
    check('modal not opened', modal.calls.length, 0);
    check('preventDefault not called', r.prevents, 0);
    check('the href is followed', r.followsHref, true);
  }
}

console.log('\n' + '-'.repeat(58));
console.log('  PASSED ' + pass + '   FAILED ' + fail);
process.exit(fail ? 1 : 0);
