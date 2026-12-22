// Tests for src/game/maze.js: the daily maze rules, checked over 400 consecutive days.
// The reachability check is an independent flood fill in this file, so the generator's own
// sweep cannot mark its own output as correct. Walls and the ghost gate block; the tunnel row
// wraps from the left edge to the right edge.
// Run: npm test (node --test).

import { test, describe } from 'node:test';
import assert from 'node:assert/strict';
import { generateDailyMaze, TILE } from '../src/game/maze.js';

const DAYS = 400;
const FIRST_DAY = '2026-01-01';

// The seed format the app uses: App.jsx calls generateDailyMaze('daily-calm-' + day).
function seedFor(day) {
  return 'daily-calm-' + day;
}

function dayAfter(start, n) {
  const d = new Date(start + 'T00:00:00Z');
  d.setUTCDate(d.getUTCDate() + n);
  return d.toISOString().slice(0, 10);
}

const DAY_LIST = Array.from({ length: DAYS }, (_, i) => dayAfter(FIRST_DAY, i));

// Independent oracle: which tiles a player can reach from playerStart.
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

// Pellets (dots and power capsules) that the player cannot reach, as "x,y" labels.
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

describe('daily maze: every day, 400 consecutive days', () => {
  test('every dot and power pellet is reachable from playerStart', () => {
    const failures = DAY_LIST
      .map((day) => ({ day, lost: unreachablePellets(generateDailyMaze(seedFor(day))) }))
      .filter((row) => row.lost.length > 0);
    assert.deepEqual(failures, []);
  });

  test('no day has fewer than 90 pellets', () => {
    const failures = DAY_LIST
      .map((day) => ({ day, pellets: countTiles(generateDailyMaze(seedFor(day)), [TILE.DOT, TILE.POWER]) }))
      .filter((row) => row.pellets < 90);
    assert.deepEqual(failures, []);
  });

  test('the pellet count in the result matches the grid on every day', () => {
    const failures = DAY_LIST
      .map((day) => {
        const maze = generateDailyMaze(seedFor(day));
        return { day, field: maze.pelletCount, grid: countTiles(maze, [TILE.DOT, TILE.POWER]) };
      })
      .filter((row) => row.field !== row.grid);
    assert.deepEqual(failures, []);
  });

  test('every day has exactly four power pellets', () => {
    const failures = DAY_LIST
      .map((day) => ({ day, power: countTiles(generateDailyMaze(seedFor(day)), [TILE.POWER]) }))
      .filter((row) => row.power !== 4);
    assert.deepEqual(failures, []);
  });

  test('every day is a 15 by 17 maze', () => {
    const failures = DAY_LIST
      .map((day) => ({ day, maze: generateDailyMaze(seedFor(day)) }))
      .filter((row) => row.maze.width !== 15 || row.maze.height !== 17 || row.maze.grid.length !== 17 || row.maze.grid[0].length !== 15)
      .map((row) => row.day);
    assert.deepEqual(failures, []);
  });

  test('the player start is an open tile on every day', () => {
    const failures = DAY_LIST
      .map((day) => {
        const maze = generateDailyMaze(seedFor(day));
        return { day, tile: maze.grid[maze.playerStart.y][maze.playerStart.x] };
      })
      .filter((row) => row.tile !== TILE.DOT && row.tile !== TILE.EMPTY);
    assert.deepEqual(failures, []);
  });

  test('the wall layout is mirror-symmetric on every day', () => {
    const failures = DAY_LIST
      .map((day) => {
        const maze = generateDailyMaze(seedFor(day));
        const mismatched = [];
        for (let y = 0; y < maze.height; y++) {
          for (let x = 0; x < maze.width; x++) {
            if (maze.grid[y][x] !== maze.grid[y][maze.width - 1 - x]) mismatched.push(`${x},${y}`);
          }
        }
        return { day, mismatched };
      })
      .filter((row) => row.mismatched.length > 0);
    assert.deepEqual(failures, []);
  });

  test('the tunnel row has open tiles at both edges on every day', () => {
    const failures = DAY_LIST
      .map((day) => ({ day, maze: generateDailyMaze(seedFor(day)) }))
      .filter((row) => {
        const edges = row.maze.grid[row.maze.tunnelY];
        return edges[0] === TILE.WALL || edges[row.maze.width - 1] === TILE.WALL;
      })
      .map((row) => row.day);
    assert.deepEqual(failures, []);
  });

  test('the ghost gate sits directly above the pen centre on every day', () => {
    const failures = DAY_LIST
      .map((day) => ({ day, maze: generateDailyMaze(seedFor(day)) }))
      .filter((row) => row.maze.grid[row.maze.penCenter.y - 1][row.maze.penCenter.x] !== TILE.GATE)
      .map((row) => row.day);
    assert.deepEqual(failures, []);
  });
});

describe('daily maze: determinism', () => {
  test('the same seed gives the same maze', () => {
    const a = generateDailyMaze(seedFor('2026-12-22'));
    const b = generateDailyMaze(seedFor('2026-12-22'));
    assert.deepEqual(a.grid, b.grid);
  });

  test('neighbouring days give different mazes', () => {
    const a = generateDailyMaze(seedFor('2026-12-22'));
    const b = generateDailyMaze(seedFor('2026-12-23'));
    assert.notDeepEqual(a.grid, b.grid);
  });
});

describe('reachability oracle, on hand-made grids', () => {
  // A 5 by 3 grid. Row 1 is the tunnel row when tunnelY is 1. The player starts at (1,1).
  // A wall at x=2 splits the row, so the dot at (4,1) can be reached only through the wrap.
  test('the tunnel row wraps: a dot behind the wall is reached from the other edge', () => {
    const maze = {
      width: 5, height: 3, tunnelY: 1, playerStart: { x: 1, y: 1 },
      grid: [
        [1, 1, 1, 1, 1],
        [0, 0, 1, 0, 2],
        [1, 1, 1, 1, 1],
      ],
    };
    assert.deepEqual(unreachablePellets(maze), []);
  });

  test('the wrap is only on the tunnel row: the same grid with tunnelY 2 leaves the dot unreachable', () => {
    const maze = {
      width: 5, height: 3, tunnelY: 2, playerStart: { x: 1, y: 1 },
      grid: [
        [1, 1, 1, 1, 1],
        [0, 0, 1, 0, 2],
        [1, 1, 1, 1, 1],
      ],
    };
    assert.deepEqual(unreachablePellets(maze), ['4,1']);
  });

  test('the ghost gate blocks the player: a dot behind a gate is unreachable', () => {
    const maze = {
      width: 5, height: 3, tunnelY: 2, playerStart: { x: 1, y: 1 },
      grid: [
        [1, 1, 1, 1, 1],
        [0, 0, 4, 0, 2],
        [1, 1, 1, 1, 1],
      ],
    };
    assert.deepEqual(unreachablePellets(maze), ['4,1']);
  });

  test('control: the same grid with an open tile instead of the gate reaches the dot', () => {
    const maze = {
      width: 5, height: 3, tunnelY: 2, playerStart: { x: 1, y: 1 },
      grid: [
        [1, 1, 1, 1, 1],
        [0, 0, 0, 0, 2],
        [1, 1, 1, 1, 1],
      ],
    };
    assert.deepEqual(unreachablePellets(maze), []);
  });
});
