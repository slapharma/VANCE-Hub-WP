// Tests for the 30 day levels, the score tiers and the level and friend link fields in src/state/logic.js.
// Pure functions, no browser APIs. Run: npm test (node --test).

import { test, describe } from 'node:test';
import assert from 'node:assert/strict';
import {
  cleanLevel,
  levelConfig,
  levelFor,
  mazeSeed,
  dailyBonus,
  tierFor,
  readParams,
  challengeUrl,
  shareText,
  LAST_LEVEL,
} from '../src/state/logic.js';

describe('cleanLevel', () => {
  test('keeps a whole number from 1 to 30', () => {
    assert.equal(cleanLevel(7), 7);
  });

  test('keeps 1 and 30, the two ends of the range', () => {
    assert.deepEqual([cleanLevel(1), cleanLevel(30)], [1, 30]);
  });

  test('gives 0 for 0 and for 31, one past each end', () => {
    assert.deepEqual([cleanLevel(0), cleanLevel(31)], [0, 0]);
  });

  test('gives 0 for a negative level', () => {
    assert.equal(cleanLevel(-1), 0);
  });

  test('gives 0 for a fraction, because a level is a whole number', () => {
    assert.equal(cleanLevel(2.5), 0);
  });

  test('reads a numeric string, as a link gives it', () => {
    assert.equal(cleanLevel('12'), 12);
  });

  test('gives 0 for text that is not a number', () => {
    assert.equal(cleanLevel('seven'), 0);
  });

  test('gives 0 for an empty string', () => {
    assert.equal(cleanLevel(''), 0);
  });

  test('gives 0 for null and undefined', () => {
    assert.deepEqual([cleanLevel(null), cleanLevel(undefined)], [0, 0]);
  });

  test('gives 0 for NaN', () => {
    assert.equal(cleanLevel(NaN), 0);
  });
});

describe('levelConfig', () => {
  test('level 1 is the smallest board: 9 by 11 with one chaser', () => {
    const c = levelConfig(1);
    assert.deepEqual([c.level, c.width, c.height, c.ghosts], [1, 9, 11, 1]);
  });

  test('level 1 has the slowest chaser and six side paths', () => {
    const c = levelConfig(1);
    assert.deepEqual([c.ghostSpeed, c.loops], [0.7, 6]);
  });

  test('level 3 is still the first board, and level 4 is the first board change', () => {
    assert.deepEqual([levelConfig(3).width, levelConfig(4).width], [9, 11]);
  });

  test('level 4 board is 11 by 13 with one chaser', () => {
    const c = levelConfig(4);
    assert.deepEqual([c.width, c.height, c.ghosts], [11, 13, 1]);
  });

  test('level 8 adds a second chaser on the 11 by 13 board', () => {
    const c = levelConfig(8);
    assert.deepEqual([c.width, c.height, c.ghosts], [11, 13, 2]);
  });

  test('level 13 is the 13 by 15 board', () => {
    const c = levelConfig(13);
    assert.deepEqual([c.width, c.height, c.ghosts], [13, 15, 2]);
  });

  test('level 18 is the 15 by 17 board with three chasers', () => {
    const c = levelConfig(18);
    assert.deepEqual([c.width, c.height, c.ghosts], [15, 17, 3]);
  });

  test('level 23 keeps the 15 by 17 board but speeds the chasers up and has five side paths', () => {
    const c = levelConfig(23);
    assert.deepEqual([c.width, c.ghostSpeed, c.loops], [15, 1.05, 5]);
  });

  test('level 28 is the largest board, 17 by 19, with four chasers and two side paths', () => {
    const c = levelConfig(28);
    assert.deepEqual([c.width, c.height, c.ghosts, c.loops], [17, 19, 4, 2]);
  });

  test('level 30 is the last level and keeps the largest board', () => {
    const c = levelConfig(30);
    assert.deepEqual([c.level, c.width, c.height, c.ghosts], [30, 17, 19, 4]);
  });

  test('the chaser count goes up at each step and never falls across the 30 levels', () => {
    const ghosts = Array.from({ length: 30 }, (_, i) => levelConfig(i + 1).ghosts);
    assert.deepEqual(ghosts, [
      1, 1, 1, 1, 1, 1, 1,
      2, 2, 2, 2, 2, 2, 2, 2, 2, 2,
      3, 3, 3, 3, 3, 3, 3, 3, 3, 3,
      4, 4, 4,
    ]);
  });

  test('the zoom is capped at 1.45 on the smallest board', () => {
    assert.equal(levelConfig(1).zoom, 1.45);
  });

  test('the zoom is 1 on the 15 wide board', () => {
    assert.equal(levelConfig(18).zoom, 1);
  });

  test('the zoom on the 17 wide board is 15 divided by 17', () => {
    assert.equal(levelConfig(30).zoom, 15 / 17);
  });

  test('level 0 is read as level 1', () => {
    assert.equal(levelConfig(0).level, 1);
  });

  test('level 31 is read as level 1, not as the last level', () => {
    assert.equal(levelConfig(31).level, 1);
  });

  test('an undefined level is read as level 1', () => {
    assert.equal(levelConfig(undefined).level, 1);
  });
});

describe('levelFor', () => {
  const TODAY = '2026-12-22';
  const YESTERDAY = '2026-12-21';

  test('a player who has never run gets level 1', () => {
    assert.equal(levelFor(0, '', TODAY), 1);
  });

  test('a second run on the same day plays the same level again', () => {
    assert.equal(levelFor(3, TODAY, TODAY), 3);
  });

  test('the day after a run opens the next level', () => {
    assert.equal(levelFor(3, YESTERDAY, TODAY), 4);
  });

  test('a missed day does not set the player back, and gives one new level', () => {
    assert.equal(levelFor(3, '2026-12-10', TODAY), 4);
  });

  test('a missed day after level 30 stays at 30', () => {
    assert.equal(levelFor(30, '2026-12-10', TODAY), 30);
  });

  test('a run on the last level, on the same day, stays at 30', () => {
    assert.equal(levelFor(30, TODAY, TODAY), 30);
  });

  test('a stored level above 30 is capped at 30 on the same day', () => {
    assert.equal(levelFor(99, TODAY, TODAY), 30);
  });

  test('a stored level of 0 on the same day gives level 1', () => {
    assert.equal(levelFor(0, TODAY, TODAY), 1);
  });

  test('an undefined stored level gives level 1', () => {
    assert.equal(levelFor(undefined, '', TODAY), 1);
  });

  test('a fractional stored level is rounded down before use', () => {
    assert.equal(levelFor(2.9, TODAY, TODAY), 2);
  });

  test('LAST_LEVEL is 30', () => {
    assert.equal(LAST_LEVEL, 30);
  });
});

describe('mazeSeed', () => {
  test('joins the day and the level in the agreed format', () => {
    assert.equal(mazeSeed('2026-12-22', 5), 'daily-calm-2026-12-22-L5');
  });

  test('the same day and level always give the same seed', () => {
    assert.equal(mazeSeed('2026-12-22', 5), mazeSeed('2026-12-22', 5));
  });

  test('two levels on the same day give two seeds', () => {
    assert.notEqual(mazeSeed('2026-12-22', 5), mazeSeed('2026-12-22', 6));
  });

  test('the same level on two days gives two seeds', () => {
    assert.notEqual(mazeSeed('2026-12-22', 5), mazeSeed('2026-12-23', 5));
  });
});

describe('dailyBonus', () => {
  const TODAY = '2026-12-22';
  const YESTERDAY = '2026-12-21';

  test('the first run of a day with a streak of 1 gives 600', () => {
    assert.equal(dailyBonus(1, YESTERDAY, TODAY), 600);
  });

  test('a streak of 0 still gives the base 500', () => {
    assert.equal(dailyBonus(0, '', TODAY), 500);
  });

  test('a streak of 10 gives 1500', () => {
    assert.equal(dailyBonus(10, YESTERDAY, TODAY), 1500);
  });

  test('a streak of 11 is capped, so it also gives 1500', () => {
    assert.equal(dailyBonus(11, YESTERDAY, TODAY), 1500);
  });

  test('a long streak of 400 days stays at the 1500 cap', () => {
    assert.equal(dailyBonus(400, YESTERDAY, TODAY), 1500);
  });

  test('a second run on the same day gives no bonus', () => {
    assert.equal(dailyBonus(5, TODAY, TODAY), 0);
  });
});

describe('tierFor', () => {
  test('0 points is below Bronze, and Bronze is the next tier', () => {
    assert.deepEqual(tierFor(0), { name: '', next: 'Bronze', toGo: 2000 });
  });

  test('1999 points is one short of Bronze', () => {
    assert.deepEqual(tierFor(1999), { name: '', next: 'Bronze', toGo: 1 });
  });

  test('2000 points is Bronze, the first tier, exactly', () => {
    assert.deepEqual(tierFor(2000), { name: 'Bronze', next: 'Silver', toGo: 8000 });
  });

  test('9999 points is still Bronze', () => {
    assert.deepEqual(tierFor(9999), { name: 'Bronze', next: 'Silver', toGo: 1 });
  });

  test('10000 points is Silver', () => {
    assert.deepEqual(tierFor(10000), { name: 'Silver', next: 'Gold', toGo: 15000 });
  });

  test('25000 points is Gold, the top tier, with nothing to go', () => {
    assert.deepEqual(tierFor(25000), { name: 'Gold', next: '', toGo: 0 });
  });

  test('a very large total stays at Gold', () => {
    assert.deepEqual(tierFor(1000000), { name: 'Gold', next: '', toGo: 0 });
  });
});

describe('readParams: level and friend fields', () => {
  const TODAY = '2026-12-22';

  test('lvl=5 is read as level 5', () => {
    assert.equal(readParams('?lvl=5', TODAY).level, 5);
  });

  test('a missing lvl gives level 0, which means the player own level', () => {
    assert.equal(readParams('', TODAY).level, 0);
  });

  test('lvl=0 gives level 0', () => {
    assert.equal(readParams('?lvl=0', TODAY).level, 0);
  });

  test('lvl=31 is refused and gives level 0', () => {
    assert.equal(readParams('?lvl=31', TODAY).level, 0);
  });

  test('lvl with text is refused and gives level 0', () => {
    assert.equal(readParams('?lvl=abc', TODAY).level, 0);
  });

  test('friend code is read as given when it is upper case letters and digits', () => {
    assert.equal(readParams('?friend=AB12CD', TODAY).friend, 'AB12CD');
  });

  test('a friend code longer than 8 characters is cut to 8', () => {
    assert.equal(readParams('?friend=ABCDEFGHIJKL', TODAY).friend, 'ABCDEFGH');
  });

  test('a friend code with markup keeps only the letters and digits', () => {
    assert.equal(readParams('?friend=%3CA%3EB', TODAY).friend, 'AB');
  });

  test('a missing friend code gives an empty string', () => {
    assert.equal(readParams('?lvl=2', TODAY).friend, '');
  });

  test('lvl and friend together are both read', () => {
    const p = readParams('?lvl=9&friend=XYZ9', TODAY);
    assert.deepEqual([p.level, p.friend], [9, 'XYZ9']);
  });
});

describe('challengeUrl: level and friend fields', () => {
  const base = { day: '2026-12-22', score: 0 };

  test('a level of 0 adds no lvl field', () => {
    assert.equal(new URL(challengeUrl({ ...base, level: 0 })).searchParams.has('lvl'), false);
  });

  test('a level of 4 adds lvl=4', () => {
    assert.equal(new URL(challengeUrl({ ...base, level: 4 })).searchParams.get('lvl'), '4');
  });

  test('an empty friend code adds no friend field', () => {
    assert.equal(new URL(challengeUrl({ ...base, friend: '' })).searchParams.has('friend'), false);
  });

  test('a friend code is added as friend', () => {
    assert.equal(new URL(challengeUrl({ ...base, friend: 'XYZ9' })).searchParams.get('friend'), 'XYZ9');
  });

  test('a link made with a level and a friend is read back with the same level and friend', () => {
    const query = new URL(challengeUrl({ ...base, score: 300, level: 7, friend: 'ABC123' })).search;
    const p = readParams(query, '2026-12-22');
    assert.deepEqual([p.level, p.friend, p.beat], [7, 'ABC123', 300]);
  });
});

describe('shareText: level line', () => {
  const base = { day: '2026-12-22', score: 1234, streak: 1, percent: 70 };

  test('with a level, the first line names the level out of 30 and the date', () => {
    assert.equal(shareText({ ...base, level: 3 }).split('\n')[0], 'Daily Calm, level 3 of 30, 22 Dec');
  });

  test('without a level, the first line is the short form with the date only', () => {
    assert.equal(shareText(base).split('\n')[0], 'Daily Calm, 22 Dec');
  });

  test('the share link carries the level and the friend code', () => {
    const last = shareText({ ...base, level: 3, friend: 'FRIEND1' }).split('\n')[4];
    const p = new URL(last).searchParams;
    assert.deepEqual([p.get('lvl'), p.get('friend')], ['3', 'FRIEND1']);
  });
});
