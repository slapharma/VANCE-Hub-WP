import { rngFromString } from './rng.js';

export const TILE = {
  WALL: 1,
  EMPTY: 0,
  DOT: 2,
  POWER: 3,
  GATE: 4,
};

// 15 cols x 17 rows — compact symmetric maze with a central ghost pen.
// Smaller and simpler than classic Pac-Man proportion so the canvas fits
// cleanly inside the stage on every viewport. Seeded so the same date
// produces the same maze for every player.
export function generateDailyMaze(seedStr) {
  const rand = rngFromString(seedStr);
  const W = 15, H = 17;

  // Start with all walls
  const m = Array.from({ length: H }, () => Array(W).fill(TILE.WALL));

  // Carve corridors on left half using randomized recursive backtracker,
  // then mirror to the right for symmetry.
  const HW = Math.ceil(W / 2); // 10 cols including center
  const half = Array.from({ length: H }, () => Array(HW).fill(1));

  // Cells are on odd coords. Carve between them.
  function carve(cx, cy) {
    half[cy][cx] = 0;
    const dirs = [[0, -2], [0, 2], [-2, 0], [2, 0]];
    for (let i = dirs.length - 1; i > 0; i--) {
      const j = Math.floor(rand() * (i + 1));
      [dirs[i], dirs[j]] = [dirs[j], dirs[i]];
    }
    for (const [dx, dy] of dirs) {
      const nx = cx + dx, ny = cy + dy;
      if (nx < 1 || nx >= HW || ny < 1 || ny >= H - 1) continue;
      if (half[ny][nx] === 1) {
        half[cy + dy / 2][cx + dx / 2] = 0;
        carve(nx, ny);
      }
    }
  }
  carve(1, 1);

  // Add a few extra connections to break out of pure-tree dead ends — but
  // keep the number low so the maze stays readable and open.
  const extraPasses = 6;
  for (let k = 0; k < extraPasses; k++) {
    const cx = 1 + 2 * Math.floor(rand() * ((HW - 1) / 2));
    const cy = 1 + 2 * Math.floor(rand() * ((H - 2) / 2));
    const dirs = [[0, -1], [0, 1], [-1, 0], [1, 0]];
    const [dx, dy] = dirs[Math.floor(rand() * 4)];
    const wx = cx + dx, wy = cy + dy;
    if (wx > 0 && wx < HW - 1 && wy > 0 && wy < H - 1) {
      half[wy][wx] = 0;
    }
  }

  // Mirror into full maze
  for (let y = 0; y < H; y++) {
    for (let x = 0; x < HW; x++) {
      m[y][x] = half[y][x] ? TILE.WALL : TILE.DOT;
    }
    for (let x = 0; x < W - HW; x++) {
      m[y][W - 1 - x] = m[y][x];
    }
  }

  // Outer border
  for (let x = 0; x < W; x++) { m[0][x] = TILE.WALL; m[H - 1][x] = TILE.WALL; }
  for (let y = 0; y < H; y++) { m[y][0] = TILE.WALL; m[y][W - 1] = TILE.WALL; }

  // Carve a ghost pen in the center (recomputed from the maze size so the
  // pen tracks the grid automatically if dimensions ever change again).
  const penCX = Math.floor(W / 2);
  const penCY = Math.floor(H / 2);
  for (let dy = -1; dy <= 1; dy++) {
    for (let dx = -2; dx <= 2; dx++) {
      m[penCY + dy][penCX + dx] = TILE.EMPTY;
    }
  }
  // Pen walls
  for (let dx = -2; dx <= 2; dx++) {
    m[penCY - 1][penCX + dx] = TILE.WALL;
    m[penCY + 1][penCX + dx] = TILE.WALL;
  }
  m[penCY][penCX - 2] = TILE.WALL;
  m[penCY][penCX + 2] = TILE.WALL;
  // Gate
  m[penCY - 1][penCX] = TILE.GATE;

  // Clear approach corridor above pen
  m[penCY - 2][penCX] = TILE.DOT;
  m[penCY - 3][penCX] = TILE.DOT;

  // Side tunnels (horizontal wraparound at middle row — same row as the pen)
  const tunnelY = penCY;
  m[tunnelY][0] = TILE.EMPTY;
  m[tunnelY][W - 1] = TILE.EMPTY;
  m[tunnelY][1] = TILE.EMPTY;
  m[tunnelY][W - 2] = TILE.EMPTY;

  // Starting area (below pen) cleared
  m[penCY + 3][penCX] = TILE.DOT;
  m[penCY + 4][penCX] = TILE.DOT;

  // Remove dots where cells are structurally empty (pen interior)
  for (let dy = -1; dy <= 1; dy++) {
    for (let dx = -1; dx <= 1; dx++) {
      m[penCY + dy][penCX + dx] = TILE.EMPTY;
    }
  }

  // ---------------------------------------------------------------
  // Maze integrity safety net — guarantee every surviving pellet is
  // actually reachable from the player's start tile. Post-carve edits
  // (pen walls, tunnels) can in principle strand a DOT behind walls.
  // A deterministic seeded generator ships the same bug to every
  // player on the same day, so we sweep any unreachable DOT to EMPTY
  // BEFORE placing power capsules. That way power placement can pick
  // from the reachable set only, and the final maze is provably
  // free of trapped pellets.
  // ---------------------------------------------------------------
  const playerStart = { x: penCX, y: penCY + 3 };
  const reachable = connectRegions(m, W, H, playerStart, tunnelY, penCX, penCY);
  for (let y = 0; y < H; y++) {
    for (let x = 0; x < W; x++) {
      if (!reachable[y][x] && m[y][x] === TILE.DOT) {
        m[y][x] = TILE.EMPTY;
      }
    }
  }

  // Place 4 power capsules — prefer the four corners, but only promote
  // cells that are DOT *and* reachable. Fall back to the nearest
  // reachable DOT within a 5-tile radius if the corner itself was
  // swept or walled off by the pen geometry.
  const powerSpots = [
    [1, 1], [1, W - 2], [H - 2, 1], [H - 2, W - 2],
  ];
  for (const [cornerY, cornerX] of powerSpots) {
    if (placePowerAt(m, reachable, cornerY, cornerX)) continue;
    // Local radius search
    let placed = false;
    for (let r = 1; r < 6 && !placed; r++) {
      for (let ddy = -r; ddy <= r && !placed; ddy++) {
        for (let ddx = -r; ddx <= r && !placed; ddx++) {
          const ny = cornerY + ddy, nx = cornerX + ddx;
          if (ny <= 0 || ny >= H - 1 || nx <= 0 || nx >= W - 1) continue;
          placed = placePowerAt(m, reachable, ny, nx);
        }
      }
    }
    if (placed) continue;
    // Global fallback: any reachable DOT anywhere in the maze. Guarantees
    // the promised 4 power capsules even on adversarial seeds where a
    // corner quadrant is deeply walled off.
    outer: for (let y = 1; y < H - 1; y++) {
      for (let x = 1; x < W - 1; x++) {
        if (placePowerAt(m, reachable, y, x)) break outer;
      }
    }
  }

  // Count pellets (after the reachability sweep)
  let pelletCount = 0;
  for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
    if (m[y][x] === TILE.DOT || m[y][x] === TILE.POWER) pelletCount++;
  }

  return {
    grid: m,
    width: W,
    height: H,
    playerStart,
    penCenter: { x: penCX, y: penCY },
    tunnelY,
    pelletCount,
    seed: seedStr,
  };
}

/**
 * The pen is stamped over the carved corridors, so on some days it cut the
 * maze in two. Join every cut-off area to the player's area with the shortest
 * set of openings, mirrored to keep the maze symmetric.
 */
function connectRegions(grid, W, H, start, tunnelY, penCX, penCY) {
  const inPen = (x, y) => Math.abs(x - penCX) <= 2 && Math.abs(y - penCY) <= 1;
  for (;;) {
    const reachable = floodFillReachable(grid, W, H, start.x, start.y, tunnelY);
    const from = new Map();
    const queue = [];
    for (let y = 0; y < H; y++) for (let x = 0; x < W; x++) {
      if (reachable[y][x]) { queue.push([x, y]); from.set(y * W + x, null); }
    }
    let hit = null;
    for (let i = 0; i < queue.length && hit === null; i++) {
      const [x, y] = queue[i];
      for (const [nx, ny] of [[x, y - 1], [x, y + 1], [x - 1, y], [x + 1, y]]) {
        if (nx < 1 || nx >= W - 1 || ny < 1 || ny >= H - 1 || inPen(nx, ny)) continue;
        const key = ny * W + nx;
        if (from.has(key)) continue;
        from.set(key, y * W + x);
        if (grid[ny][nx] === TILE.DOT && !reachable[ny][nx]) { hit = key; break; }
        queue.push([nx, ny]);
      }
    }
    if (hit === null) return reachable;
    for (let key = hit; key !== null; key = from.get(key)) {
      const x = key % W, y = (key - x) / W;
      for (const cx of [x, W - 1 - x]) {
        if (grid[y][cx] === TILE.WALL && !inPen(cx, y)) grid[y][cx] = TILE.DOT;
      }
    }
  }
}

/**
 * Promote a reachable DOT at (y, x) to POWER. Returns true if promotion
 * happened. Refuses to promote if the cell is unreachable, already POWER,
 * empty, a wall, or the gate.
 */
function placePowerAt(grid, reachable, y, x) {
  if (!reachable[y][x]) return false;
  if (grid[y][x] !== TILE.DOT) return false;
  grid[y][x] = TILE.POWER;
  return true;
}

/**
 * Flood-fill from (startX, startY) honouring the same traversal rules as the
 * player: walls and the ghost gate are blockers, and the tunnel row wraps
 * horizontally. Returns a boolean grid[y][x] marking every reachable tile.
 */
function floodFillReachable(grid, W, H, startX, startY, tunnelY) {
  const seen = Array.from({ length: H }, () => Array(W).fill(false));
  const stack = [[startX, startY]];
  seen[startY][startX] = true;
  while (stack.length) {
    const [x, y] = stack.pop();
    const neighbors = [
      [x, y - 1],
      [x, y + 1],
      [x - 1, y],
      [x + 1, y],
    ];
    // Tunnel wraparound: the player can cross row `tunnelY` left↔right.
    if (y === tunnelY) {
      if (x === 0) neighbors.push([W - 1, y]);
      if (x === W - 1) neighbors.push([0, y]);
    }
    for (const [nx, ny] of neighbors) {
      if (nx < 0 || nx >= W || ny < 0 || ny >= H) continue;
      if (seen[ny][nx]) continue;
      const cell = grid[ny][nx];
      // Player cannot pass walls or the ghost gate.
      if (cell === TILE.WALL || cell === TILE.GATE) continue;
      seen[ny][nx] = true;
      stack.push([nx, ny]);
    }
  }
  return seen;
}
