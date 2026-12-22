// Tests for the chasers in src/game/engine.js on every level board size, with 1, 2 and 4 chasers.
// The pen position comes from each maze, so the checks hold on a 9 by 11 board and on a 17 by 19 board.
// Driven headlessly with no canvas drawing, at two frame lengths (60 Hz and the 48 ms cap in _loop).
// Run: npm test (node --test).

import { test, describe } from 'node:test';
import assert from 'node:assert/strict';
import { MazeEngine } from '../src/game/engine.js';
import { generateDailyMaze, TILE } from '../src/game/maze.js';

const FRAMES = [16.67, 48];
const T = 26;
const BOARDS = [[9, 11], [11, 13], [13, 15], [15, 17], [17, 19]];
const CHASERS = [1, 2, 4];
const DAYS = ['2026-12-22', '2026-12-23', '2027-01-01'];

let clock = 0;
performance.now = () => clock;
globalThis.window = { devicePixelRatio: 1, addEventListener() {}, removeEventListener() {} };
const canvas = { style: {}, getContext: () => ({ setTransform() {} }) };

// Scared ghosts pick random targets, so the random numbers are fixed.
let seed = 7;
Math.random = () => (seed = (seed * 16807) % 2147483647) / 2147483647;

const centre = (n) => n * T + T / 2;
const tileOf = (a) => [Math.floor(a.px / T), Math.floor(a.py / T)];

// The pen is the interior three tiles on the centre row, plus the gate above the centre tile.
function inPen(maze, x, y) {
  const pen = maze.penCenter;
  return (y === pen.y && Math.abs(x - pen.x) <= 1) || (y === pen.y - 1 && x === pen.x);
}
function inHouse(maze, actor) {
  const [x, y] = tileOf(actor);
  return inPen(maze, x, y);
}

// Not inside a wall; the off-screen column is only for the tunnel row.
function legal(maze, actor) {
  const [x, y] = tileOf(actor);
  if (x < 0 || x >= maze.width) return y === maze.tunnelY;
  return maze.grid[y]?.[x] !== undefined && maze.grid[y][x] !== TILE.WALL;
}

function openTiles(maze) {
  const out = [];
  for (let y = 1; y < maze.height - 1; y++) {
    for (let x = 1; x < maze.width - 1; x++) {
      if (maze.grid[y][x] !== TILE.WALL && maze.grid[y][x] !== TILE.GATE && !inPen(maze, x, y)) out.push([x, y]);
    }
  }
  return out;
}

function engineFor(maze, chasers) {
  clock = 0;
  const e = new MazeEngine(canvas, maze, { ghosts: chasers, ghostSpeed: 1 });
  e.startedAt = 0;
  e._playerHit = () => {};
  return e;
}

// Runs for exactly `ms` in frames of `dt`. Stops early when `each` returns true.
function run(ms, dt, each) {
  for (let left = ms; left > 1e-9; left -= dt) {
    const step = Math.min(dt, left);
    clock += step;
    if (each(step)) return true;
  }
  return false;
}

// Steps every ghost for `ms`. Records walls and re-entry. Stops early when `done` returns true.
function driveGhosts(e, ms, dt, problems, done) {
  return run(ms, dt, (step) => {
    for (const g of e.ghosts) {
      const wasInside = inHouse(e.maze, g);
      e._ghostStep(g, step, clock);
      if (!legal(e.maze, g)) problems.add('a ghost is in a wall or off the grid');
      if (g.state !== 'eaten' && !wasInside && inHouse(e.maze, g)) problems.add('a ghost that was not eaten entered the pen');
    }
    return done?.();
  });
}

// Two start tiles far apart: the first and the last open tile in reading order.
function playerSpots(maze) {
  const open = openTiles(maze);
  return [open[0], open[open.length - 1]];
}

describe('chasers on every level board, with 1, 2 and 4 chasers', () => {
  for (const [W, H] of BOARDS) {
    for (const n of CHASERS) {
      for (const dt of FRAMES) {
        test(`${W} by ${H} board, ${n} chaser(s), ${dt} ms: the engine makes ${n} chaser(s)`, () => {
          const maze = generateDailyMaze('daily-calm-2026-12-22-L1', { width: W, height: H, loops: 6 });
          assert.equal(engineFor(maze, n).ghosts.length, n);
        });

        test(`${W} by ${H} board, ${n} chaser(s), ${dt} ms: every chaser leaves the pen`, () => {
          const failures = [];
          for (const day of DAYS) {
            const maze = generateDailyMaze(`daily-calm-${day}-L${W}`, { width: W, height: H, loops: 6 });
            for (const [px, py] of playerSpots(maze)) {
              const e = engineFor(maze, n);
              e.player.px = centre(px);
              e.player.py = centre(py);
              const problems = new Set();
              const out = new Set();
              driveGhosts(e, 12000, dt, problems, () => {
                for (const g of e.ghosts) if (g.state !== 'penned' && !inHouse(maze, g)) out.add(g.name);
                return out.size === n;
              });
              if (out.size < n) problems.add(`only ${out.size} of ${n} left the pen`);
              if (problems.size) failures.push({ day, player: [px, py], problems: [...problems] });
            }
          }
          assert.deepEqual(failures, []);
        });

        test(`${W} by ${H} board, ${n} chaser(s), ${dt} ms: eaten chasers go home and leave again`, () => {
          const failures = [];
          for (const day of DAYS) {
            const maze = generateDailyMaze(`daily-calm-${day}-L${W}`, { width: W, height: H, loops: 6 });
            const open = openTiles(maze);
            const e = engineFor(maze, n);
            e.player.px = centre(open[0][0]);
            e.player.py = centre(open[0][1]);
            // Each chaser starts eaten on its own open tile, spread across the board.
            const starts = Array.from({ length: n }, (_, i) => open[Math.floor((i + 1) * open.length / (n + 1))]);
            e.ghosts.forEach((g, i) => {
              const [x, y] = starts[i];
              g.px = centre(x);
              g.py = centre(y);
              g.state = 'eaten';
              g.dir = [{ x: 1, y: 0 }, { x: -1, y: 0 }, { x: 0, y: 1 }, { x: 0, y: -1 }][i % 4];
            });
            const problems = new Set();
            if (!driveGhosts(e, 20000, dt, problems, () => e.ghosts.every((g) => g.state !== 'eaten'))) {
              problems.add('not every chaser got home');
            } else if (!driveGhosts(e, 12000, dt, problems, () => e.ghosts.every((g) => !inHouse(maze, g)))) {
              problems.add('not every chaser left the pen again');
            }
            if (problems.size) failures.push({ day, problems: [...problems] });
          }
          assert.deepEqual(failures, []);
        });
      }
    }
  }
});
