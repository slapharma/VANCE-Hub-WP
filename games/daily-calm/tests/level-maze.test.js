// Tests for the level mazes: every level 1 to 30 on 40 consecutive days, built the way App.jsx builds them.
// The reachability check is a flood fill in this file, separate from the generator's own sweep.
// Walls and the ghost gate block; the tunnel row wraps from the left edge to the right edge.
// Run: npm test (node --test).

import { test, describe } from 'node:test';
import assert from 'node:assert/strict';
import { generateDailyMaze, TILE } from '../src/game/maze.js';
import { levelConfig, mazeSeed } from '../src/state/logic.js';

const DAYS = 40;
const LEVELS = Array.from({ length: 30 }, (_, i) => i + 1);

function dayAfter(start, n) {
  const d = new Date(start + 'T00:00:00Z');
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
}

// Starts before the new year, so the set covers a year end.
const DAY_LIST = Array.from({ length: DAYS }, (_, i) => dayAfter('2026-12-15', i));

// Every (day, level) pair, built as App.jsx builds it.
const CASES = DAY_LIST.flatMap((day) => LEVELS.map((level) => {
  const rules = levelConfig(level);
  return { day, level, rules, maze: generateDailyMaze(mazeSeed(day, rules.level), rules) };
}));

function reachableTiles(maze) {
  const { grid, width: W, height: H, playerStart, tunnelY } = maze;
  const seen = Array.from({ length: H }, () => Array(W).fill(false));
  const stack = [[playerStart.x, playerStart.y]];
  seen[playerStart.y][playerStart.x] = true;
  while (stack.length > 0) {
    const [x, y] = stack.pop();
    const next = [[x, y - 1], [x, y + 1], [x - 1, y], [x + 1, y]];
    if (y === tunnelY && x === 0) next.push([W - 1, y]);
    if (y === tunnelY && x === W - 1) next.push([0, y]);
    for (const [nx, ny] of next) {
      if (nx < 0 || nx >= W || ny < 0 || ny >= H) continue;
      if (seen[ny][nx]) continue;
      const tile = grid[ny][nx];
      if (tile === TILE.WALL || tile === TILE.GATE) continue;
      seen[ny][nx] = true;
      stack.push([nx, ny]);
    }
  }
  return seen;
}

function unreachablePellets(maze) {
  const seen = reachableTiles(maze);
  const lost = [];
  for (let y = 0; y < maze.height; y++) {
    for (let x = 0; x < maze.width; x++) {
      const tile = maze.grid[y][x];
      if ((tile === TILE.DOT || tile === TILE.POWER) && !seen[y][x]) lost.push(`${x},${y}`);
    }
  }
  return lost;
}

function countTiles(maze, wanted) {
  let n = 0;
  for (const row of maze.grid) {
    for (const tile of row) {
      if (wanted.includes(tile)) n++;
    }
  }
  return n;
}

describe('level mazes: 30 levels on 40 days', () => {
  test('every dot and capsule is reachable from the player start', () => {
    const failures = CASES
      .map((c) => ({ day: c.day, level: c.level, lost: unreachablePellets(c.maze) }))
      .filter((row) => row.lost.length > 0);
    assert.deepEqual(failures, []);
  });

  test('every level has exactly four power capsules', () => {
    const failures = CASES
      .map((c) => ({ day: c.day, level: c.level, power: countTiles(c.maze, [TILE.POWER]) }))
      .filter((row) => row.power !== 4);
    assert.deepEqual(failures, []);
  });

  test('every level has exactly one ghost gate above the pen', () => {
    const failures = CASES
      .map((c) => ({ day: c.day, level: c.level, gates: countTiles(c.maze, [TILE.GATE]) }))
      .filter((row) => row.gates !== 1);
    assert.deepEqual(failures, []);
  });

  test('every maze is the board size its level asks for', () => {
    const failures = CASES
      .filter((c) => c.maze.width !== c.rules.width || c.maze.height !== c.rules.height
        || c.maze.grid.length !== c.rules.height || c.maze.grid[0].length !== c.rules.width)
      .map((c) => ({ day: c.day, level: c.level }));
    assert.deepEqual(failures, []);
  });

  test('the pellet count in the result matches the grid on every level', () => {
    const failures = CASES
      .map((c) => ({ day: c.day, level: c.level, field: c.maze.pelletCount, grid: countTiles(c.maze, [TILE.DOT, TILE.POWER]) }))
      .filter((row) => row.field !== row.grid);
    assert.deepEqual(failures, []);
  });

  test('the player starts on an open tile, not in a wall or on the gate', () => {
    const failures = CASES
      .map((c) => ({ day: c.day, level: c.level, tile: c.maze.grid[c.maze.playerStart.y][c.maze.playerStart.x] }))
      .filter((row) => row.tile === TILE.WALL || row.tile === TILE.GATE);
    assert.deepEqual(failures, []);
  });

  test('the same day and level always give the same maze', () => {
    const first = generateDailyMaze(mazeSeed('2026-12-22', 17), levelConfig(17));
    const again = generateDailyMaze(mazeSeed('2026-12-22', 17), levelConfig(17));
    assert.deepEqual(again.grid, first.grid);
  });
});
