// The only two network calls in the game. Both go to the same site.
// Events carry a name and a source label. They never carry a score or a person.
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

export async function subscribe({ email, consent, source, website }) {
  const res = await fetch(API + 'subscribe', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email, consent, source, website }),
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(data.message || 'That did not work. Please try again.');
  return data.message;
}

// A link to a page on the Hub, tagged so the Hub can see it came from the game.
export function hubLink(path, content) {
  const origin = new URL(SHARE_URL).origin;
  const base = window.location.hostname === 'localhost' ? origin : window.location.origin;
  return `${base}${path}?utm_source=daily-calm&utm_medium=game&utm_content=${content}`;
}
