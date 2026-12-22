// Tests for src/state/logic.js: UTC day, streak, challenge links, share text, date themes.
// Run: npm test (node --test). No browser APIs are needed; logic.js is pure.

import { test, describe } from 'node:test';
import assert from 'node:assert/strict';
import {
  utcDay,
  previousDay,
  nextStreak,
  liveStreak,
  readParams,
  cleanSource,
  themeFor,
  progressGrid,
  challengeUrl,
  shareText,
  SHARE_URL,
} from '../src/state/logic.js';

describe('utcDay', () => {
  test('returns the UTC calendar day of a date', () => {
    const d = new Date('2026-12-22T10:00:00Z');
    assert.equal(utcDay(d), '2026-12-22');
  });

  test('the last second of a year is still that year in UTC', () => {
    assert.equal(utcDay(new Date('2026-12-31T23:59:59Z')), '2026-12-31');
  });

  test('the first millisecond of the next UTC day gives the next day', () => {
    assert.equal(utcDay(new Date('2027-01-01T00:00:00.000Z')), '2027-01-01');
  });
});

describe('previousDay', () => {
  test('steps back one day inside a month', () => {
    assert.equal(previousDay('2026-03-10'), '2026-03-09');
  });

  test('crosses a month boundary', () => {
    assert.equal(previousDay('2026-03-01'), '2026-02-28');
  });

  test('a leap year gives 29 February before 1 March', () => {
    assert.equal(previousDay('2028-03-01'), '2028-02-29');
  });

  test('crosses a year boundary', () => {
    assert.equal(previousDay('2027-01-01'), '2026-12-31');
  });
});

describe('nextStreak', () => {
  test('the first ever run gives a streak of 1', () => {
    assert.equal(nextStreak(0, '', '2026-12-22'), 1);
  });

  test('a run on the day after the last one adds 1', () => {
    assert.equal(nextStreak(4, '2026-12-21', '2026-12-22'), 5);
  });

  test('a second run on the same day keeps the streak', () => {
    assert.equal(nextStreak(4, '2026-12-22', '2026-12-22'), 4);
  });

  test('a missed day resets the streak to 1', () => {
    assert.equal(nextStreak(9, '2026-12-20', '2026-12-22'), 1);
  });

  test('a streak that is undefined counts as 0 on the next day', () => {
    assert.equal(nextStreak(undefined, '2026-12-21', '2026-12-22'), 1);
  });

  test('a streak continues across a year boundary', () => {
    assert.equal(nextStreak(2, '2026-12-31', '2027-01-01'), 3);
  });
});

describe('liveStreak', () => {
  test('shows the stored streak when the last run was today', () => {
    assert.equal(liveStreak(6, '2026-12-22', '2026-12-22'), 6);
  });

  test('shows the stored streak when the last run was yesterday', () => {
    assert.equal(liveStreak(6, '2026-12-21', '2026-12-22'), 6);
  });

  test('shows 0 when the last run was two days ago', () => {
    assert.equal(liveStreak(6, '2026-12-20', '2026-12-22'), 0);
  });

  test('shows 0 when the player has never run', () => {
    assert.equal(liveStreak(0, '', '2026-12-22'), 0);
  });

  test('shows 0 when the stored streak is undefined', () => {
    assert.equal(liveStreak(undefined, '2026-12-22', '2026-12-22'), 0);
  });
});

describe('readParams', () => {
  const TODAY = '2026-12-22';

  test('with no query, the day is today and beat, source are empty', () => {
    assert.deepEqual(readParams('', TODAY), { day: TODAY, level: 0, friend: '', beat: 0, source: '' });
  });

  test('a past seed is used as the day', () => {
    assert.equal(readParams('?seed=2026-12-01', TODAY).day, '2026-12-01');
  });

  test('a seed equal to today is accepted', () => {
    assert.equal(readParams('?seed=2026-12-22', TODAY).day, '2026-12-22');
  });

  test('a seed one day in the future is refused and today is used', () => {
    assert.equal(readParams('?seed=2026-12-23', TODAY).day, TODAY);
  });

  test('a seed with an impossible date (30 February) is refused', () => {
    assert.equal(readParams('?seed=2026-02-30', TODAY).day, TODAY);
  });

  test('a seed with a month of 13 is refused', () => {
    assert.equal(readParams('?seed=2026-13-01', TODAY).day, TODAY);
  });

  test('a seed in the wrong shape (no zero padding) is refused', () => {
    assert.equal(readParams('?seed=2026-1-5', TODAY).day, TODAY);
  });

  test('a seed with a path traversal string is refused', () => {
    assert.equal(readParams('?seed=..%2F..%2Fetc', TODAY).day, TODAY);
  });

  test('a seed with trailing text after a valid date is refused', () => {
    assert.equal(readParams('?seed=2026-12-01%3Cscript%3E', TODAY).day, TODAY);
  });

  test('a leap day in a leap year is accepted', () => {
    assert.equal(readParams('?seed=2028-02-29', '2028-03-01').day, '2028-02-29');
  });

  test('a beat of 42 is kept', () => {
    assert.equal(readParams('?beat=42', TODAY).beat, 42);
  });

  test('a beat of 0 gives 0', () => {
    assert.equal(readParams('?beat=0', TODAY).beat, 0);
  });

  test('a negative beat gives 0', () => {
    assert.equal(readParams('?beat=-3', TODAY).beat, 0);
  });

  test('a beat of 99999 is the largest kept value', () => {
    assert.equal(readParams('?beat=99999', TODAY).beat, 99999);
  });

  test('a beat of 100000 is refused and gives 0', () => {
    assert.equal(readParams('?beat=100000', TODAY).beat, 0);
  });

  test('a fractional beat gives 0', () => {
    assert.equal(readParams('?beat=1.5', TODAY).beat, 0);
  });

  test('a beat that is not a number gives 0', () => {
    assert.equal(readParams('?beat=abc', TODAY).beat, 0);
  });

  test('utm_source is used as the source', () => {
    assert.equal(readParams('?utm_source=tiktok', TODAY).source, 'tiktok');
  });

  test('partner is used when utm_source is missing', () => {
    assert.equal(readParams('?partner=clinic-north', TODAY).source, 'clinic-north');
  });

  test('utm_source wins over partner when both are given', () => {
    assert.equal(readParams('?utm_source=tiktok&partner=clinic', TODAY).source, 'tiktok');
  });

  test('a hostile source with markup keeps only the safe letters', () => {
    assert.equal(readParams('?utm_source=%3Cscript%3Ealert(1)%3C%2Fscript%3E', TODAY).source, 'scriptalert1script');
  });
});

describe('cleanSource', () => {
  test('lower-cases the label', () => {
    assert.equal(cleanSource('TikTok'), 'tiktok');
  });

  test('removes spaces and symbols but keeps letters, digits, underscore, dot, dash', () => {
    assert.equal(cleanSource('a b/c_d.e-f!'), 'abc_d.e-f');
  });

  test('removes emoji and accented letters', () => {
    assert.equal(cleanSource('🙂tiktokÜ'), 'tiktok');
  });

  test('removes a null byte', () => {
    assert.equal(cleanSource('ab\u0000cd'), 'abcd');
  });

  test('a percent sign left in the label is removed, not decoded', () => {
    assert.equal(cleanSource('ab%00cd'), 'ab00cd');
  });

  test('cuts a long label to 40 characters', () => {
    assert.equal(cleanSource('a'.repeat(60)), 'a'.repeat(40));
  });

  test('an empty label gives an empty string', () => {
    assert.equal(cleanSource(''), '');
  });
});

describe('themeFor', () => {
  test('the default theme is used on an ordinary day', () => {
    assert.equal(themeFor('2026-06-15').id, 'default');
  });

  test('the default theme has no label', () => {
    assert.equal(themeFor('2026-06-15').label, '');
  });

  test('winter theme starts on 18 December', () => {
    assert.equal(themeFor('2026-12-18').id, 'winter');
  });

  test('winter theme ends on 26 December', () => {
    assert.equal(themeFor('2026-12-26').id, 'winter');
  });

  test('the day before the winter theme is the default theme', () => {
    assert.equal(themeFor('2026-12-17').id, 'default');
  });

  test('New Year theme starts on 27 December', () => {
    assert.equal(themeFor('2026-12-27').id, 'newyear');
  });

  test('New Year theme includes 31 December', () => {
    assert.equal(themeFor('2026-12-31').id, 'newyear');
  });

  test('New Year theme ends on 7 January', () => {
    assert.equal(themeFor('2027-01-07').id, 'newyear');
  });

  test('8 January is the default theme', () => {
    assert.equal(themeFor('2027-01-08').id, 'default');
  });

  test('World IBD Day (19 May) has its own theme', () => {
    assert.equal(themeFor('2026-05-19').id, 'ibdday');
  });

  test('18 May and 20 May are not the IBD theme', () => {
    assert.equal(themeFor('2026-05-18').id, 'default');
    assert.equal(themeFor('2026-05-20').id, 'default');
  });

  test('IBS Awareness Month covers the whole of April', () => {
    assert.equal(themeFor('2026-04-01').id, 'ibsmonth');
    assert.equal(themeFor('2026-04-30').id, 'ibsmonth');
  });

  test('1 May is the default theme', () => {
    assert.equal(themeFor('2026-05-01').id, 'default');
  });
});

describe('progressGrid', () => {
  test('0 percent gives ten white squares', () => {
    assert.equal(progressGrid(0), '⬜'.repeat(10));
  });

  test('100 percent gives ten green squares', () => {
    assert.equal(progressGrid(100), '🟩'.repeat(10));
  });

  test('45 percent gives four green squares then six white', () => {
    assert.equal(progressGrid(45), '🟩'.repeat(4) + '⬜'.repeat(6));
  });

  test('49.6 percent rounds up to five green squares', () => {
    assert.equal(progressGrid(49.6), '🟩'.repeat(5) + '⬜'.repeat(5));
  });

  test('a value below 0 is clamped to ten white squares', () => {
    assert.equal(progressGrid(-20), '⬜'.repeat(10));
  });

  test('a value above 100 is clamped to ten green squares', () => {
    assert.equal(progressGrid(150), '🟩'.repeat(10));
  });
});

describe('challengeUrl', () => {
  test('builds a link to the play page with the seed day and game medium', () => {
    const url = new URL(challengeUrl({ day: '2026-12-22', score: 0 }));
    assert.equal(url.origin + url.pathname, SHARE_URL);
    assert.equal(url.searchParams.get('seed'), '2026-12-22');
    assert.equal(url.searchParams.get('utm_medium'), 'game');
  });

  test('the default source is "share"', () => {
    const url = new URL(challengeUrl({ day: '2026-12-22', score: 0 }));
    assert.equal(url.searchParams.get('utm_source'), 'share');
  });

  test('a given source is used', () => {
    const url = new URL(challengeUrl({ day: '2026-12-22', score: 0, source: 'tiktok' }));
    assert.equal(url.searchParams.get('utm_source'), 'tiktok');
  });

  test('a score above 0 is sent as beat', () => {
    const url = new URL(challengeUrl({ day: '2026-12-22', score: 1250 }));
    assert.equal(url.searchParams.get('beat'), '1250');
  });

  test('a score of 0 sends no beat', () => {
    const url = new URL(challengeUrl({ day: '2026-12-22', score: 0 }));
    assert.equal(url.searchParams.has('beat'), false);
  });

  test('a negative score sends no beat', () => {
    const url = new URL(challengeUrl({ day: '2026-12-22', score: -5 }));
    assert.equal(url.searchParams.has('beat'), false);
  });

  test('a link made here is read back by readParams with the same day and beat', () => {
    const link = challengeUrl({ day: '2026-12-20', score: 777, source: 'share' });
    const back = readParams(new URL(link).search, '2026-12-22');
    assert.deepEqual(back, { day: '2026-12-20', level: 0, friend: '', beat: 777, source: 'share' });
  });
});

describe('shareText', () => {
  const base = { day: '2026-12-22', score: 1234, streak: 5, percent: 70 };

  test('the share text has five lines in the agreed order', () => {
    const lines = shareText(base).split('\n');
    assert.equal(lines.length, 5);
    assert.equal(lines[0], 'Daily Calm, 22 Dec');
    assert.equal(lines[3], 'Can you beat my score?');
  });

  test('the score uses an en-GB thousands separator', () => {
    assert.equal(shareText(base).split('\n')[1], 'Score 1,234 · 5 day streak');
  });

  test('a streak of 1 is not shown', () => {
    assert.equal(shareText({ ...base, streak: 1 }).split('\n')[1], 'Score 1,234');
  });

  test('a streak of 2 is shown', () => {
    assert.equal(shareText({ ...base, streak: 2 }).split('\n')[1], 'Score 1,234 · 2 day streak');
  });

  test('the progress line is the progress grid for the percent', () => {
    assert.equal(shareText(base).split('\n')[2], progressGrid(70));
  });

  test('the last line is a challenge link that carries the score as beat', () => {
    const last = shareText(base).split('\n')[4];
    assert.equal(new URL(last).searchParams.get('beat'), '1234');
    assert.equal(new URL(last).searchParams.get('seed'), '2026-12-22');
  });

  test('a score of 0 gives a link with no beat', () => {
    const last = shareText({ ...base, score: 0 }).split('\n')[4];
    assert.equal(new URL(last).searchParams.has('beat'), false);
  });
});
