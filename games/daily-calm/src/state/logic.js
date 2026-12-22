// Pure rules for Daily Calm. No browser APIs, so Node can test every function.

export const SHARE_URL = 'https://vancehealthhub.co.uk/play/';
export const STORAGE_KEY = 'vance_daily_calm_v2';
export const UNLOCK_POINTS = 500;

// Every player in the world gets the same maze: the day is the UTC day.
export function utcDay(date = new Date()) {
  return date.toISOString().slice(0, 10);
}

export function previousDay(day) {
  const d = new Date(day + 'T12:00:00Z');
  d.setUTCDate(d.getUTCDate() - 1);
  return utcDay(d);
}

export function nextStreak(streak, lastPlayed, today) {
  if (lastPlayed === today) return streak || 1;
  if (lastPlayed === previousDay(today)) return (streak || 0) + 1;
  return 1;
}

// The streak shown before the first run of the day. A missed day shows 0.
export function liveStreak(streak, lastPlayed, today) {
  return lastPlayed === today || lastPlayed === previousDay(today) ? streak || 0 : 0;
}

function isRealDay(value) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
  const d = new Date(value + 'T12:00:00Z');
  return !Number.isNaN(d.getTime()) && utcDay(d) === value;
}

export function cleanSource(value) {
  return String(value || '').toLowerCase().replace(/[^a-z0-9_.-]/g, '').slice(0, 40);
}

// Read a challenge link and the traffic source. Bad values are ignored.
export function readParams(search, today) {
  const q = new URLSearchParams(search);
  const seed = q.get('seed') || '';
  const beat = Number(q.get('beat'));
  // A challenge can use a past or present maze, never a future one.
  const day = isRealDay(seed) && seed <= today ? seed : today;
  return {
    day,
    beat: Number.isInteger(beat) && beat > 0 && beat < 100000 ? beat : 0,
    source: cleanSource(q.get('utm_source') || q.get('partner')),
  };
}

// Colour themes for dates. A theme changes the look and the label only.
export function themeFor(day) {
  const md = day.slice(5);
  const month = day.slice(5, 7);
  if (md >= '12-18' && md <= '12-26') return { id: 'winter', label: 'Winter holiday maze', wall: [150, 40, 52], pale: [240, 205, 205] };
  if (md >= '12-27' || md <= '01-07') return { id: 'newyear', label: 'New Year maze', wall: [88, 60, 140], pale: [220, 210, 240] };
  if (md === '05-19') return { id: 'ibdday', label: 'World IBD Day maze', wall: [107, 72, 158], pale: [222, 210, 242] };
  if (month === '04') return { id: 'ibsmonth', label: 'IBS Awareness Month maze', wall: [0, 110, 140], pale: [190, 225, 235] };
  return { id: 'default', label: '', wall: [0, 102, 102], pale: [174, 219, 219] };
}

export function progressGrid(percent) {
  const p = Math.max(0, Math.min(100, Math.round(percent)));
  const full = Math.floor(p / 10);
  return '🟩'.repeat(full) + '⬜'.repeat(10 - full);
}

export function challengeUrl({ day, score, source = 'share' }) {
  const q = new URLSearchParams({ utm_source: source, utm_medium: 'game', seed: day });
  if (score > 0) q.set('beat', String(score));
  return SHARE_URL + '?' + q.toString();
}

export function shareText({ day, score, streak, percent }) {
  const d = new Date(day + 'T12:00:00Z');
  const label = d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' });
  const streakPart = streak > 1 ? ` · ${streak} day streak` : '';
  return [
    `Daily Calm, ${label}`,
    `Score ${score.toLocaleString('en-GB')}${streakPart}`,
    progressGrid(percent),
    'Can you beat my score?',
    challengeUrl({ day, score }),
  ].join('\n');
}
