// Tests for src/game/engine.js: player and ghost movement, driven headlessly with no canvas drawing.
// Every rule is checked at several frame lengths, from 144 Hz (6.94 ms) to the 48 ms cap in _loop.
// Run: npm test (node --test).

import { test, describe } from 'node:test';
import assert from 'node:assert/strict';
import { MazeEngine } from '../src/game/engine.js';
import { generateDailyMaze, TILE } from '../src/game/maze.js';

const FRAMES = [6.94, 8.33, 16.67, 33.34, 48];
const DAYS = 20;
const T = 26;

let clock = 0;
performance.now = () => clock;
globalThis.window = { devicePixelRatio: 1, addEventListener() {}, removeEventListener() {} };
const canvas = { style: {}, getContext: () => ({ setTransform() {} }) };

// Scared ghosts pick random targets, so the random numbers are fixed.
let seed = 1;
Math.random = () => (seed = (seed * 16807) % 2147483647) / 2147483647;

const centre = (n) => n * T + T / 2;
const tileOf = (e) => [Math.floor(e.px / T), Math.floor(e.py / T)];

function dayMaze(i) {
  const d = new Date('2026-01-01T00:00:00Z');
  d.setUTCDate(d.getUTCDate() + i * 19);
  return generateDailyMaze('daily-calm-' + d.toISOString().slice(0, 10));
}

function engineFor(maze) {
  clock = 0;
  const e = new MazeEngine(canvas, maze);
  e.startedAt = 0;
  e._playerHit = () => {};
  return e;
}

// A hand-made maze. '#' is a wall, anything else is open. The player starts at (1,1).
function drawn(rows, tunnelY = -1) {
  const grid = rows.map((r) => [...r].map((c) => (c === '#' ? TILE.WALL : TILE.DOT)));
  return {
    grid, width: grid[0].length, height: grid.length, tunnelY,
    playerStart: { x: 1, y: 1 }, penCenter: { x: 1, y: 1 }, pelletCount: 999,
  };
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

const drivePlayer = (e, ms, dt) => run(ms, dt, (step) => { e._tryMove(e.player, step); });

describe('player movement at every frame length', () => {
  const corridor = () => drawn(['###############', '#             #', '###############']);

  for (const dt of FRAMES) {
    test(`${dt} ms: moves 95 px in one second`, () => {
      const e = engineFor(corridor());
      e.setDir(1, 0);
      drivePlayer(e, 1000, dt);
      assert.ok(Math.abs(e.player.px - centre(1) - 95) < 0.5, `moved ${e.player.px - centre(1)}`);
    });

    test(`${dt} ms: stops on the last open tile centre`, () => {
      const e = engineFor(corridor());
      e.setDir(1, 0);
      drivePlayer(e, 6000, dt);
      assert.equal(e.player.px, centre(13));
    });

    test(`${dt} ms: a turn pressed early is taken at the junction`, () => {
      const e = engineFor(drawn(['#########', '#       #', '#### ####', '#### ####', '#########']));
      e.setDir(1, 0);
      drivePlayer(e, 200, dt);
      e.setDir(0, 1);
      drivePlayer(e, 2000, dt);
      assert.deepEqual([e.player.px, e.player.py], [centre(4), centre(3)]);
    });

    test(`${dt} ms: reversing takes the player back`, () => {
      const e = engineFor(corridor());
      e.setDir(1, 0);
      drivePlayer(e, 1000, dt);
      e.setDir(-1, 0);
      drivePlayer(e, 2000, dt);
      assert.equal(e.player.px, centre(1));
    });

    test(`${dt} ms: a planned route through real mazes is followed to the end and eaten`, () => {
      const failures = [];
      for (let i = 0; i < DAYS; i++) {
        const maze = dayMaze(i);
        const route = longestRoute(maze);
        const e = engineFor(maze);
        const toward = (n) => e.setDir(route[n + 1][0] - route[n][0], route[n + 1][1] - route[n][1]);
        toward(0);
        let n = 0;
        const [endX, endY] = route[route.length - 1];
        // The time the route needs, plus half a second.
        const arrived = run((route.length - 1) * T / e.player.speed + 500, dt, (step) => {
          e._tryMove(e.player, step);
          e._eatPellets();
          const [x, y] = tileOf(e.player);
          // Entering the next tile: press the turn that tile needs, before its centre.
          if (n + 1 < route.length && x === route[n + 1][0] && y === route[n + 1][1]) {
            n++;
            if (n + 1 < route.length) toward(n);
          }
          return n === route.length - 1 && Math.hypot(e.player.px - centre(endX), e.player.py - centre(endY)) < 5;
        });
        const uneaten = route.filter(([x, y]) => maze.grid[y][x] === TILE.DOT || maze.grid[y][x] === TILE.POWER);
        if (!arrived || uneaten.length > 1) failures.push({ day: i, reached: n, of: route.length - 1, uneaten: uneaten.length });
      }
      assert.deepEqual(failures, []);
    });

    test(`${dt} ms: random input never takes the player into the pen or off the grid`, () => {
      const failures = [];
      for (let i = 0; i < DAYS; i++) {
        const maze = dayMaze(i);
        const e = engineFor(maze);
        e.player.px = centre(7);
        e.player.py = centre(6);
        e.setDir(0, 1); // straight at the gate
        let frame = 0;
        const bad = run(20000, dt, (step) => {
          if (++frame > 20 && frame % 11 === 0) {
            e.setDir(...[[1, 0], [-1, 0], [0, 1], [0, -1]][Math.floor(Math.random() * 4)]);
          }
          e._tryMove(e.player, step);
          return !legal(maze, e.player) || inHouse(e.player);
        });
        if (bad) failures.push({ day: i, at: tileOf(e.player) });
      }
      assert.deepEqual(failures, []);
    });

    test(`${dt} ms: holding up in the tunnel wrap stays on the tunnel row`, () => {
      const e = engineFor(drawn(['#####', '#   #', '     ', '#####'], 2));
      e.player.px = centre(1);
      e.player.py = centre(2);
      e.setDir(-1, 0);
      drivePlayer(e, 300, dt); // past the left edge
      e.setDir(0, -1);
      let left = false;
      run(3000, dt, (step) => {
        e._tryMove(e.player, step);
        const [x] = tileOf(e.player);
        if ((x < 0 || x >= 5) && Math.floor(e.player.py / T) !== 2) left = true;
      });
      assert.equal(left, false);
    });
  }
});

const inPen = (x, y) => y === 8 && x >= 6 && x <= 8;
const inHouse = (actor) => { const [x, y] = tileOf(actor); return inPen(x, y) || (x === 7 && y === 7); };

// Not inside a wall; the off-screen column is only for the tunnel row.
function legal(maze, actor) {
  const [x, y] = tileOf(actor);
  if (x < 0 || x >= maze.width) return y === maze.tunnelY;
  return maze.grid[y]?.[x] !== undefined && maze.grid[y][x] !== TILE.WALL;
}

// The longest of the shortest routes from the player start, without the tunnel wrap.
function longestRoute(maze) {
  const { grid, playerStart } = maze;
  const queue = [[playerStart.x, playerStart.y]];
  const from = new Map([[String(queue[0]), null]]);
  for (let i = 0; i < queue.length; i++) {
    const [x, y] = queue[i];
    for (const next of [[x, y - 1], [x, y + 1], [x - 1, y], [x + 1, y]]) {
      const cell = grid[next[1]]?.[next[0]];
      if (cell === undefined || cell === TILE.WALL || cell === TILE.GATE || from.has(String(next))) continue;
      from.set(String(next), queue[i]);
      queue.push(next);
    }
  }
  const route = [];
  for (let at = queue[queue.length - 1]; at; at = from.get(String(at))) route.unshift(at);
  return route;
}

function openTiles(maze) {
  const out = [];
  for (let y = 1; y < maze.height - 1; y++) {
    for (let x = 1; x < maze.width - 1; x++) {
      if (maze.grid[y][x] !== TILE.WALL && maze.grid[y][x] !== TILE.GATE && !inPen(x, y)) out.push([x, y]);
    }
  }
  return out;
}

// Steps every ghost for `ms`. Records walls and re-entry. Stops early when `done` returns true.
function driveGhosts(e, ms, dt, problems, done) {
  return run(ms, dt, (step) => {
    for (const g of e.ghosts) {
      const wasInside = inHouse(g);
      e._ghostStep(g, step, clock);
      if (!legal(e.maze, g)) problems.add('a ghost is in a wall or off the grid');
      if (g.state !== 'eaten' && !wasInside && inHouse(g)) problems.add('a ghost that was not eaten entered the pen');
    }
    return done?.();
  });
}

describe('ghost movement at every frame length', () => {
  for (const dt of FRAMES) {
    for (const scared of [false, true]) {
      test(`${dt} ms: all ghosts leave the pen${scared ? ' after a power pellet while penned' : ''}`, () => {
        const failures = [];
        for (let i = 0; i < DAYS; i++) {
          // Player below the pen, then in two far corners.
          for (const [px, py] of [[7, 11], [1, 15], [13, 1]]) {
            const e = engineFor(dayMaze(i));
            e.player.px = centre(px);
            e.player.py = centre(py);
            if (scared) {
              e.scareUntil = 20000;
              for (const g of e.ghosts) g.state = 'scared';
            }
            const problems = new Set();
            const out = new Set();
            driveGhosts(e, scared ? 32000 : 12000, dt, problems, () => {
              for (const g of e.ghosts) if (g.state !== 'penned' && !inHouse(g)) out.add(g.name);
              return out.size === 3;
            });
            if (out.size < 3) problems.add(`only ${out.size} left`);
            if (problems.size) failures.push({ day: i, player: [px, py], problems: [...problems] });
          }
        }
        assert.deepEqual(failures, []);
      });
    }

    test(`${dt} ms: an eaten ghost returns from any tile and leaves again`, () => {
      const failures = [];
      for (let i = 0; i < DAYS; i++) {
        const maze = dayMaze(i);
        const e = engineFor(maze);
        e.ghosts.length = 1;
        const g = e.ghosts[0];
        e.player.px = centre(7);
        e.player.py = centre(11);
        openTiles(maze).forEach(([x, y], n) => {
          const [dx, dy] = [[1, 0], [-1, 0], [0, 1], [0, -1]][n % 4];
          g.px = centre(x);
          g.py = centre(y);
          g.state = 'eaten';
          g.dir = { x: dx, y: dy };
          const problems = new Set();
          if (!driveGhosts(e, 20000, dt, problems, () => g.state !== 'eaten')) problems.add('did not get home');
          else if (!driveGhosts(e, 12000, dt, problems, () => !inHouse(g))) problems.add('did not leave again');
          if (problems.size) failures.push({ day: i, from: [x, y], problems: [...problems] });
        });
      }
      assert.equal(failures.length, 0, JSON.stringify(failures.slice(0, 5)));
    });

    test(`${dt} ms: a ghost in the tunnel wrap stays on the tunnel row`, () => {
      const e = engineFor(dayMaze(0));
      e.ghosts.length = 1;
      const g = e.ghosts[0];
      // Player at the top, so turning upwards looks attractive to the ghost.
      e.player.px = centre(1);
      e.player.py = centre(1);
      g.px = centre(0);
      g.py = centre(e.maze.tunnelY);
      g.state = 'chase';
      g.dir = { x: -1, y: 0 };
      const problems = new Set();
      driveGhosts(e, 3000, dt, problems);
      assert.deepEqual([...problems], []);
    });
  }
});
