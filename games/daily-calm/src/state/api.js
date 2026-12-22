// Every network call in the game. All go to the same site.
// Events carry a name and a source label. They never carry a score or a person.
// Scores are sent only for a player who has joined the waitlist (their key).
import { SHARE_URL } from './logic.js';

const API = '/wp-json/vance-health/v1/game/';

// The Vite dev server has no WordPress behind it. Calls fail quietly there.
export function track(event, source) {
  try {
    if (window.parent && window.parent !== window) {
      window.parent.postMessage({ type: 'VANCE_GAME_EVENT', event }, window.location.origin);
    }
    fetch(API + 'event', {
      method: 'POST',
      keepalive: true,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ event, source }),
    }).catch(() => {});
  } catch {
    // Tracking must never stop the game.
  }
}

async function post(route, body) {
  const res = await fetch(API + route, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(data.message || 'That did not work. Please try again.');
  return data;
}

export async function subscribe({ email, consent, source, website }) {
  return (await post('subscribe', { email, consent, source, website })).message;
}

// { waitlist: true, consent: '...' } when the waitlist is switched on in WordPress.
export async function getConfig() {
  try {
    const res = await fetch(API + 'config');
    const data = res.ok ? await res.json() : {};
    return { waitlist: data.waitlist === true, consent: String(data.consent || '') };
  } catch {
    return { waitlist: false, consent: '' };
  }
}

export async function joinWaitlist(body) {
  return (await post('join', body)).message;
}

// Saves a run (or only reads, with no score) for a joined player.
export async function savePlayer(body) {
  try {
    return await post('save', body);
  } catch {
    return null;
  }
}

// The secret that links this browser to its waitlist entry. It is not the email.
export function newKey() {
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
}

// A link to a page on the Hub, tagged so the Hub can see it came from the game.
export function hubLink(path, content) {
  const origin = new URL(SHARE_URL).origin;
  const base = window.location.hostname === 'localhost' ? origin : window.location.origin;
  return `${base}${path}?utm_source=daily-calm&utm_medium=game&utm_content=${content}`;
}
