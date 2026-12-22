// Pure rules for Daily Calm. No browser APIs, so Node can test every function.

export const SHARE_URL = 'https://vancehealthhub.co.uk/play/';
export const STORAGE_KEY = 'vance_daily_calm_v2';
export const UNLOCK_POINTS = 500;

export const LAST_LEVEL = 30;

// The 30 day run: the board grows and chasers are added. `loops` is the number of
// side paths, so fewer loops means more dead ends.
const LEVEL_STEPS = [
  { upTo: 3, width: 9, height: 11, ghosts: 1, ghostSpeed: 0.7, loops: 6 },
  { upTo: 7, width: 11, height: 13, ghosts: 1, ghostSpeed: 0.85, loops: 6 },
  { upTo: 12, width: 11, height: 13, ghosts: 2, ghostSpeed: 0.85, loops: 6 },
  { upTo: 17, width: 13, height: 15, ghosts: 2, ghostSpeed: 0.95, loops: 6 },
  { upTo: 22, width: 15, height: 17, ghosts: 3, ghostSpeed: 0.95, loops: 6 },
  { upTo: 27, width: 15, height: 17, ghosts: 3, ghostSpeed: 1.05, loops: 5 },
  { upTo: 30, width: 17, height: 19, ghosts: 4, ghostSpeed: 1.05, loops: 2 },
];

export function cleanLevel(value) {
  const n = Number(value);
  return Number.isInteger(n) && n >= 1 && n <= LAST_LEVEL ? n : 0;
}

export function levelConfig(level) {
  const n = cleanLevel(level) || 1;
  const step = LEVEL_STEPS.find((s) => n <= s.upTo);
  return {
    level: n,
    width: step.width,
    height: step.height,
    ghosts: step.ghosts,
    ghostSpeed: step.ghostSpeed,
    loops: step.loops,
    zoom: Math.min(1.45, 15 / step.width),
  };
}

// The level for a run today. A new level opens on each new day of play, and a
// missed day does not set the player back.
export function levelFor(level, lastPlayed, today) {
  const done = Math.max(0, Math.min(LAST_LEVEL, Math.floor(level) || 0));
  if (lastPlayed === today && done) return done;
  return Math.min(LAST_LEVEL, done + 1);
}

export function mazeSeed(day, level) {
  return `daily-calm-${day}-L${level}`;
}

// Extra points for the first run of the day.
export function dailyBonus(streak, lastPlayed, today) {
  if (lastPlayed === today) return 0;
  return 500 + 100 * Math.min(10, streak);
}

export const TIERS = [
  { name: 'Bronze', from: 2000 },
  { name: 'Silver', from: 10000 },
  { name: 'Gold', from: 25000 },
];

export function tierFor(points) {
  let current = null;
  for (const t of TIERS) if (points >= t.from) current = t;
  const next = TIERS.find((t) => points < t.from) || null;
  return { name: current ? current.name : '', next: next ? next.name : '', toGo: next ? next.from - points : 0 };
}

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
    level: cleanLevel(q.get('lvl')),
    friend: String(q.get('friend') || '').replace(/[^A-Z0-9]/g, '').slice(0, 8),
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

export function challengeUrl({ day, score, level = 0, friend = '', source = 'share' }) {
  const q = new URLSearchParams({ utm_source: source, utm_medium: 'game', seed: day });
  if (level > 0) q.set('lvl', String(level));
  if (friend) q.set('friend', friend);
  if (score > 0) q.set('beat', String(score));
  return SHARE_URL + '?' + q.toString();
}

export function shareText({ day, score, streak, percent, level = 0, friend = '' }) {
  const d = new Date(day + 'T12:00:00Z');
  const label = d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' });
  const streakPart = streak > 1 ? ` · ${streak} day streak` : '';
  return [
    level ? `Daily Calm, level ${level} of ${LAST_LEVEL}, ${label}` : `Daily Calm, ${label}`,
    `Score ${score.toLocaleString('en-GB')}${streakPart}`,
    progressGrid(percent),
    'Can you beat my score?',
    challengeUrl({ day, score, level, friend }),
  ].join('\n');
}
