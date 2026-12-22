import { TILE } from './maze.js';
import { sweepRatio } from '../brand/healSweep.js';

// Canvas renderer + input + ghost AI. Stateful class, tied to a <canvas>.
export class MazeEngine {
  constructor(canvas, maze, opts = {}) {
    this.canvas = canvas;
    this.ctx = canvas.getContext('2d');
    this.maze = maze;
    this.onEvent = opts.onEvent || (() => {});
    this.theme = opts.theme || { wall: [0, 102, 102], pale: [174, 219, 219] };
    this.tile = 26;           // logical px per tile
    this.dpr = Math.min(window.devicePixelRatio || 1, 2);
    // Small boards are drawn larger. The rules stay in the same logical pixels.
    this.zoom = opts.zoom || 1;
    const ghostCount = opts.ghosts || 3;
    this.ghostSpeed = opts.ghostSpeed || 1;
    this.player = {
      x: maze.playerStart.x, y: maze.playerStart.y,
      px: maze.playerStart.x * this.tile + this.tile / 2,
      py: maze.playerStart.y * this.tile + this.tile / 2,
      dir: { x: 0, y: 0 }, nextDir: { x: 0, y: 0 },
      speed: 0.095,
      mouthPhase: 0,
    };
    // One to four chasers, set by the level
    const pen = maze.penCenter;
    const ghostColors = ['#b4443a', '#c08a2e', '#8b5a6d', '#3f6f9f'];
    const ghostNames = ['Dash', 'Scout', 'Drift', 'Loop'];
    this.ghosts = Array.from({ length: ghostCount }, (_, i) => i).map((i) => ({
      x: pen.x + ((i % 3) - 1), y: pen.y,
      px: (pen.x + ((i % 3) - 1)) * this.tile + this.tile / 2,
      py: pen.y * this.tile + this.tile / 2,
      dir: { x: 0, y: -1 },
      color: ghostColors[i],
      name: ghostNames[i],
      state: 'penned',
      stateUntil: 800 + i * 350,
      speed: 0.072,
      scaredColor: 'var(--teal-500)',
      wiggle: Math.random() * Math.PI * 2,
    }));
    this.score = 0;
    this.lives = 3;
    this.progress = 0;
    this.pelletsEaten = 0;
    this.powersEaten = 0;
    this.flaresAbsorbed = 0;
    this.scareUntil = 0;
    this.running = false;
    this.startedAt = 0;
    this.lastT = 0;
    this.paused = false;
    this.gameOver = false;
    this.win = false;
    this.elapsed = 0;
    this.celebrating = false;
    this.celebrationStart = 0;
    this.baseHealRatio = 0;
    this.celebrateT = 0;
    // Transient healing bursts — emitted when a soft-gel is eaten.
    // Each entry: { x, y, start } (x/y in canvas pixels, start in ms).
    this.healingBursts = [];
    this._raf = 0;
    this._keyHandler = null;
    this._resizeObserver = null;
    this._resize();
    this._bindKeys();
  }

  _resize() {
    const pxW = this.maze.width * this.tile;
    const pxH = this.maze.height * this.tile;
    this.canvas.style.width = pxW * this.zoom + 'px';
    this.canvas.style.height = 'auto';
    this.canvas.style.maxWidth = '100%';
    this.canvas.style.aspectRatio = `${pxW} / ${pxH}`;
    const scale = this.dpr * this.zoom;
    this.canvas.width = pxW * scale;
    this.canvas.height = pxH * scale;
    this.ctx.setTransform(scale, 0, 0, scale, 0, 0);
  }

  _bindKeys() {
    this._keyHandler = (e) => {
      if (e.ctrlKey || e.metaKey || e.altKey) return;
      if (e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) return;
      if (this.gameOver) return;
      const d = {
        ArrowUp: [0, -1], ArrowDown: [0, 1], ArrowLeft: [-1, 0], ArrowRight: [1, 0],
        w: [0, -1], s: [0, 1], a: [-1, 0], d: [1, 0],
        W: [0, -1], S: [0, 1], A: [-1, 0], D: [1, 0],
      }[e.key];
      if (d) {
        this.player.nextDir = { x: d[0], y: d[1] };
        e.preventDefault();
      }
    };
    window.addEventListener('keydown', this._keyHandler);
  }

  setDir(dx, dy) {
    this.player.nextDir = { x: dx, y: dy };
  }

  start() {
    this.running = true;
    this.startedAt = performance.now();
    this.lastT = this.startedAt;
    this._loop();
  }

  stop() {
    this.running = false;
    cancelAnimationFrame(this._raf);
    if (this._keyHandler) window.removeEventListener('keydown', this._keyHandler);
  }

  pause(p) { this.paused = p; if (!p) this.lastT = performance.now(); }

  _isWall(x, y) {
    if (y < 0 || y >= this.maze.height) return true;
    if (x < 0 || x >= this.maze.width) return y !== this.maze.tunnelY;
    const t = this.maze.grid[y][x];
    return t === TILE.WALL;
  }
  _isGate(x, y) {
    if (y < 0 || y >= this.maze.height || x < 0 || x >= this.maze.width) return false;
    return this.maze.grid[y][x] === TILE.GATE;
  }

  // The pen interior and the gate above it.
  _inHouse(x, y) {
    const pen = this.maze.penCenter;
    return (y === pen.y && Math.abs(x - pen.x) <= 1) || (y === pen.y - 1 && x === pen.x);
  }

  // Steps from each tile to the pen centre, for eaten ghosts. Walls never
  // change during a game, so the field is built once.
  _stepsHome() {
    if (this._homeSteps) return this._homeSteps;
    const { grid, width: W, height: H, penCenter, tunnelY } = this.maze;
    const steps = Array.from({ length: H }, () => Array(W).fill(Infinity));
    steps[penCenter.y][penCenter.x] = 0;
    const queue = [[penCenter.x, penCenter.y]];
    for (let i = 0; i < queue.length; i++) {
      const [x, y] = queue[i];
      for (let [nx, ny] of [[x, y - 1], [x, y + 1], [x - 1, y], [x + 1, y]]) {
        if (y === tunnelY) nx = (nx + W) % W;
        if (nx < 0 || nx >= W || ny < 0 || ny >= H) continue;
        if (grid[ny][nx] === TILE.WALL || steps[ny][nx] !== Infinity) continue;
        steps[ny][nx] = steps[y][x] + 1;
        queue.push([nx, ny]);
      }
    }
    this._homeSteps = steps;
    return steps;
  }

  // Steps home from a tile, including the off-screen tunnel column (-1 and
  // width are the same place; see the wrap in _ghostStep).
  _homeDistance(x, y) {
    const W = this.maze.width;
    const row = this._stepsHome()[y];
    const col = (x + 1 + (W + 1)) % (W + 1) - 1;
    return col < 0 ? Math.min(row[0], row[W - 1]) + 1 : row[col];
  }

  // Moves an actor `distance` px, one tile centre at a time, so that no centre is
  // skipped or handled twice whatever the frame length. atCentre(tileX, tileY)
  // may change entity.dir, and returns false to stop the actor there.
  _travel(entity, distance, atCentre) {
    const t = this.tile;
    const W = this.maze.width * t;
    let remaining = distance;
    while (remaining > 1e-6) {
      const tileX = Math.floor(entity.px / t), tileY = Math.floor(entity.py / t);
      const centerX = tileX * t + t / 2;
      const centerY = tileY * t + t / 2;

      if (Math.abs(entity.px - centerX) < 1e-6 && Math.abs(entity.py - centerY) < 1e-6) {
        if (atCentre(tileX, tileY) === false) return;
      }
      const { dir } = entity;
      if (!dir.x && !dir.y) return;

      // Distance to the next centre in the direction of travel.
      let gap = (centerX - entity.px) * dir.x + (centerY - entity.py) * dir.y;
      if (gap < 1e-6) gap += t;
      const step = Math.min(remaining, gap);
      remaining -= step;
      entity.px += dir.x * step;
      entity.py += dir.y * step;
      if (step === gap) {
        // Land exactly on the centre, free of rounding drift.
        entity.px = Math.round((entity.px - t / 2) / t) * t + t / 2;
        entity.py = Math.round((entity.py - t / 2) / t) * t + t / 2;
      }

      if (entity.px < -t / 2) entity.px += W + t;
      else if (entity.px > W + t / 2) entity.px -= W + t;
    }
  }

  _tryMove(player, dt) {
    this._travel(player, player.speed * dt, (tileX, tileY) => {
      const open = (d) => !this._isWall(tileX + d.x, tileY + d.y) && !this._isGate(tileX + d.x, tileY + d.y);
      // A turn pressed early stays in nextDir until a junction allows it.
      const next = player.nextDir;
      if ((next.x || next.y) && open(next)) player.dir = next;
      return open(player.dir);
    });
    player.x = Math.floor(player.px / this.tile);
    player.y = Math.floor(player.py / this.tile);
  }

  _eatPellets() {
    const p = this.player;
    const t = this.tile;
    const tx = Math.floor(p.px / t), ty = Math.floor(p.py / t);
    if (ty < 0 || ty >= this.maze.height || tx < 0 || tx >= this.maze.width) return;
    const cell = this.maze.grid[ty][tx];
    const cx = tx * t + t / 2, cy = ty * t + t / 2;
    const dist = Math.hypot(p.px - cx, p.py - cy);
    if (dist > 6) return;
    if (cell === TILE.DOT) {
      this.maze.grid[ty][tx] = TILE.EMPTY;
      this.score += 10;
      this.pelletsEaten++;
            this.onEvent({ type: 'dot', score: 10 });
    } else if (cell === TILE.POWER) {
      this.maze.grid[ty][tx] = TILE.EMPTY;
      this.score += 50;
      this.powersEaten++;
            // Soft-gel scare window: 20 seconds of ghost vulnerability.
      this.scareUntil = performance.now() + 20000;
      for (const g of this.ghosts) {
        if (g.state !== 'eaten') g.state = 'scared';
      }
      // Emit a healing-light burst from the player's position. The
      // burst is rendered on the game canvas so it scales with DPR and
      // respects the maze coordinate system.
      this.healingBursts.push({
        x: this.player.px,
        y: this.player.py,
        start: performance.now(),
      });
      this.onEvent({ type: 'power', score: 50 });
    }
    if (this._remainingPellets() === 0 && !this.win) {
      this.win = true;
      this.score += 500;
      this.baseHealRatio = 1;
      this.celebrating = true;
      this.celebrationStart = performance.now();
      this.onEvent({ type: 'win', score: 500 });
    }
  }

  _remainingPellets() {
    let c = 0;
    for (let y = 0; y < this.maze.height; y++) {
      for (let x = 0; x < this.maze.width; x++) {
        const t = this.maze.grid[y][x];
        if (t === TILE.DOT || t === TILE.POWER) c++;
      }
    }
    return c;
  }

  _ghostStep(g, dt, now) {
    const t = this.tile;
    // Absorbing: hold in place, wait for the cell-fade transition to
    // complete. Player is immune to collision during this window because
    // the normal collision check at the bottom of this method never runs.
    if (g.state === 'absorbing') {
      if (now - g.absorbStart > 400) {
        g.state = 'eaten';
      }
      return;
    }
    if (g.state === 'penned') {
      if (now - this.startedAt > g.stateUntil) {
        g.state = 'chase';
        g.dir = { x: 0, y: -1 };
      } else {
        g.wiggle += dt * 0.004;
        return;
      }
    }

    const scared = g.state === 'scared';
    const eaten = g.state === 'eaten';
    if (scared && now > this.scareUntil) g.state = 'chase';

    // Chase speed bumped +25% vs. prototype (0.07 → 0.0875; scale 0.00015 → 0.0001875).
    // Eaten & scared speeds kept — those encode specific gameplay feel.
    const speed = eaten
      ? 0.18
      : scared
        ? 0.045
        : 0.0875 + Math.min(0.03125, this.pelletsEaten * 0.0001875);
    g.speed = eaten ? speed : speed * this.ghostSpeed;

    this._travel(g, g.speed * dt, (tileX, tileY) => {
      const pen = this.maze.penCenter;
      if (g.state === 'eaten' && tileX === pen.x && tileY === pen.y) g.state = 'chase';
      this._chooseGhostDir(g, tileX, tileY);
    });

    g.wiggle += dt * 0.006;

    const p = this.player;
    if (Math.hypot(p.px - g.px, p.py - g.py) < t * 0.55 && g.state !== 'penned') {
      if (g.state === 'scared') {
        // Intermediate 'absorbing' state: the flare morphs into a pale
        // teal cell for ~400ms before the "eaten eyes return to pen"
        // animation starts. Reframes the most aggressive moment in the
        // game (ghost-eating) as the brand metaphor — neutralising
        // inflammation, not consuming it.
        g.state = 'absorbing';
        g.absorbStart = performance.now();
        this.score += 200;
        this.flaresAbsorbed++;
                this.onEvent({ type: 'caught', score: 200, name: g.name });
      } else if (g.state !== 'eaten' && g.state !== 'absorbing') {
        this._playerHit();
      }
    }
  }

  // Picks the direction a ghost takes from the centre of (tileX, tileY).
  _chooseGhostDir(g, tileX, tileY) {
    const t = this.tile;
    const scared = g.state === 'scared';
    const eaten = g.state === 'eaten';
    const dirs = [[0, -1], [0, 1], [-1, 0], [1, 0]];
    const inHouse = this._inHouse(tileX, tileY);
    const canMoveTo = (dx, dy) => {
      const nx = tileX + dx, ny = tileY + dy;
      if (this._isWall(nx, ny)) return false;
      // One-way gate: ghosts already inside may leave; only eaten ones come back.
      return eaten || inHouse || !this._isGate(nx, ny);
    };
    const isReverse = (dx, dy) => dx === -g.dir.x && dy === -g.dir.y;

    // Eaten ghosts may reverse, so that they can always take the shortest way home.
    const options = dirs.filter(([dx, dy]) => canMoveTo(dx, dy) && (eaten || !isReverse(dx, dy)));
    let choice;
    if (options.length === 0) {
      choice = [-g.dir.x, -g.dir.y];
    } else {
      let target;
      if (inHouse && !eaten) {
        // Head for the tile above the gate, whatever the player is doing.
        target = { x: this.maze.penCenter.x, y: this.maze.penCenter.y - 2 };
      } else if (scared) {
        target = { x: Math.random() * this.maze.width, y: Math.random() * this.maze.height };
      } else {
        const p = this.player;
        const ptx = Math.floor(p.px / t), pty = Math.floor(p.py / t);
        if (g.name === 'Dash') target = { x: ptx, y: pty };
        else if (g.name === 'Scout') target = { x: ptx + p.dir.x * 4, y: pty + p.dir.y * 4 };
        else target = { x: ptx - p.dir.x * 2, y: pty + p.dir.y * 2 };
      }
      options.sort((a, b) => {
        if (eaten) {
          return this._homeDistance(tileX + a[0], tileY + a[1]) - this._homeDistance(tileX + b[0], tileY + b[1]);
        }
        const da = Math.hypot((tileX + a[0]) - target.x, (tileY + a[1]) - target.y);
        const db = Math.hypot((tileX + b[0]) - target.x, (tileY + b[1]) - target.y);
        return da - db;
      });
      choice = options[0];
    }
    g.dir = { x: choice[0], y: choice[1] };
  }

  _celebrateTick(now) {
    const elapsed = now - this.celebrationStart;
    const t = Math.min(1, elapsed / 1500);
    this.celebrateT = t;
    if (t >= 1 && !this.gameOver) {
      this.celebrating = false;
      this.gameOver = true;
      this.onEvent({ type: 'heal-complete' });
    }
  }

  _playerHit() {
    this.lives -= 1;
        this.onEvent({ type: 'hit' });
    if (this.lives <= 0) {
      this.gameOver = true;
      this.onEvent({ type: 'lose' });
    } else {
      const ps = this.maze.playerStart;
      const t = this.tile;
      this.player.px = ps.x * t + t / 2;
      this.player.py = ps.y * t + t / 2;
      this.player.dir = { x: 0, y: 0 };
      this.player.nextDir = { x: 0, y: 0 };
      this.ghosts.forEach((g, i) => {
        const pen = this.maze.penCenter;
        g.px = (pen.x + ((i % 3) - 1)) * t + t / 2;
        g.py = pen.y * t + t / 2;
        g.state = 'penned';
        g.stateUntil = 600 + i * 300;
        g.dir = { x: 0, y: -1 };
      });
      this.startedAt = performance.now() - 0;
    }
  }

  _loop = () => {
    if (!this.running) return;
    const now = performance.now();
    let dt = now - this.lastT;
    this.lastT = now;
    if (dt > 48) dt = 48;
    if (!this.paused && !this.gameOver) {
      if (this.celebrating) {
        this._celebrateTick(now);
      } else {
        this.elapsed += dt;
        this.player.mouthPhase += dt * 0.012;
        this._tryMove(this.player, dt);
        this._eatPellets();
        for (const g of this.ghosts) this._ghostStep(g, dt, now);
      }
    }
    this._draw();
    this._raf = requestAnimationFrame(this._loop);
  };

  _draw() {
    const ctx = this.ctx;
    const t = this.tile;
    const W = this.maze.width * t;
    const H = this.maze.height * t;
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, W, H);

    const liveHealRatio = this._percent() / 100;

    ctx.lineWidth = 2.5;
    ctx.lineCap = 'round';

    for (let y = 0; y < this.maze.height; y++) {
      for (let x = 0; x < this.maze.width; x++) {
        const cell = this.maze.grid[y][x];
        const cx = x * t + t / 2;
        const cy = y * t + t / 2;
        if (cell === TILE.WALL) {
          const healRatio = this.celebrating
            ? sweepRatio(x, this.maze.width, this.celebrateT, this.baseHealRatio)
            : liveHealRatio;
          // On-brand wall palette: lerp within the EPAVANCE teal family
          // from teal-200 (#aedbdb — pale, "inflamed/weak") to teal-700
          // (#006666 — saturated, "healed"). No rose tint — stays in brand.
          const { pale, wall } = this.theme;
          const r  = Math.round(lerp(pale[0], wall[0], healRatio));
          const gr = Math.round(lerp(pale[1], wall[1], healRatio));
          const b  = Math.round(lerp(pale[2], wall[2], healRatio));
          const wallColor = `rgb(${r},${gr},${b})`;
          const wallGlow  = `rgba(${r},${gr},${b},0.16)`;
          ctx.fillStyle = wallGlow;
          roundRect(ctx, x * t + 2, y * t + 2, t - 4, t - 4, 4);
          ctx.fill();
          ctx.strokeStyle = wallColor;
          ctx.lineWidth = 2;
          roundRect(ctx, x * t + 3, y * t + 3, t - 6, t - 6, 3);
          ctx.stroke();
        } else if (cell === TILE.GATE) {
          ctx.fillStyle = '#78bfbf';
          ctx.fillRect(x * t + 2, y * t + t/2 - 2, t - 4, 4);
        } else if (cell === TILE.DOT) {
          // EPA molecule: a small teal pellet with a faint brand halo so
          // it reads as a "molecule" rather than a grain of pepper.
          ctx.fillStyle = 'rgba(0,128,128,0.14)';
          ctx.beginPath();
          ctx.arc(cx, cy, 5, 0, Math.PI * 2);
          ctx.fill();
          ctx.fillStyle = '#008080';
          ctx.beginPath();
          ctx.arc(cx, cy, 2.8, 0, Math.PI * 2);
          ctx.fill();
        } else if (cell === TILE.POWER) {
          // EPA soft-gel: a horizontal amber oval — the actual product shape.
          // Elongated ~1.7:1 so it reads as a capsule, not a berry.
          const pulse = 1 + Math.sin(performance.now() * 0.006) * 0.12;
          // Pulsing outer halo
          ctx.fillStyle = 'rgba(217,168,74,0.22)';
          ctx.beginPath();
          ctx.ellipse(cx, cy, 11 * pulse, 6.5 * pulse, 0, 0, Math.PI * 2);
          ctx.fill();
          // Capsule body: amber radial gradient, highlight offset to upper-left
          const grd = ctx.createRadialGradient(cx - 2.5, cy - 1.8, 1, cx, cy, 8);
          grd.addColorStop(0, '#ffdc8c');
          grd.addColorStop(1, '#c69533');
          ctx.fillStyle = grd;
          ctx.beginPath();
          ctx.ellipse(cx, cy, 8, 4.7, 0, 0, Math.PI * 2);
          ctx.fill();
          // Specular shine on the upper-left — small elongated highlight
          ctx.fillStyle = 'rgba(255,255,255,0.75)';
          ctx.beginPath();
          ctx.ellipse(cx - 2.2, cy - 1.6, 2.0, 0.9, -0.35, 0, Math.PI * 2);
          ctx.fill();
        }
      }
    }

    // Healing bursts — teal radial flash expanding from each emitted
    // point. Drawn before ghosts so actors read on top of the wash.
    this._drawHealingBursts();

    const scaredNow = this.scareUntil > performance.now();
    for (const g of this.ghosts) this._drawGhost(g, scaredNow);

    this._drawPlayer();
  }

  _drawHealingBursts() {
    const now = performance.now();
    const BURST_MS = 800;
    const MAX_R = 100;
    const ctx = this.ctx;
    // Iterate reverse so we can splice expired entries safely.
    for (let i = this.healingBursts.length - 1; i >= 0; i--) {
      const b = this.healingBursts[i];
      const t = (now - b.start) / BURST_MS;
      if (t >= 1) {
        this.healingBursts.splice(i, 1);
        continue;
      }
      // Ease-out cubic for radius growth; linear decay for alpha.
      const eased = 1 - Math.pow(1 - t, 3);
      const r = MAX_R * eased;
      const alpha = 0.55 * (1 - t);
      const grd = ctx.createRadialGradient(b.x, b.y, 0, b.x, b.y, r);
      grd.addColorStop(0, `rgba(174, 219, 219, ${alpha})`);    // teal-200 core
      grd.addColorStop(0.55, `rgba(0, 128, 128, ${alpha * 0.6})`); // teal-500 mid
      grd.addColorStop(1, 'rgba(0, 128, 128, 0)');
      ctx.fillStyle = grd;
      ctx.beginPath();
      ctx.arc(b.x, b.y, r, 0, Math.PI * 2);
      ctx.fill();
      // Thin expanding ring for extra snap
      ctx.strokeStyle = `rgba(0, 128, 128, ${alpha * 0.9})`;
      ctx.lineWidth = 2;
      ctx.beginPath();
      ctx.arc(b.x, b.y, r * 0.9, 0, Math.PI * 2);
      ctx.stroke();
    }
  }

  _drawPlayer() {
    const ctx = this.ctx;
    const p = this.player;
    const r = this.tile * 0.42;
    const mouth = (Math.sin(p.mouthPhase) * 0.5 + 0.5) * 0.6;
    let angle = 0;
    if (p.dir.x === 1) angle = 0;
    else if (p.dir.x === -1) angle = Math.PI;
    else if (p.dir.y === 1) angle = Math.PI / 2;
    else if (p.dir.y === -1) angle = -Math.PI / 2;

    ctx.save();
    ctx.translate(p.px, p.py);
    ctx.rotate(angle);
    ctx.fillStyle = 'rgba(0,128,128,0.15)';
    ctx.beginPath(); ctx.arc(0, 0, r + 3, 0, Math.PI * 2); ctx.fill();
    const grd = ctx.createRadialGradient(-r * 0.3, -r * 0.3, 1, 0, 0, r);
    grd.addColorStop(0, '#4ca6a6');
    grd.addColorStop(1, '#006666');
    ctx.fillStyle = grd;
    ctx.beginPath();
    if (p.dir.x || p.dir.y) {
      ctx.moveTo(0, 0);
      ctx.arc(0, 0, r, mouth, Math.PI * 2 - mouth);
      ctx.closePath();
    } else {
      ctx.arc(0, 0, r, 0, Math.PI * 2);
    }
    ctx.fill();
    ctx.strokeStyle = '#004d4d';
    ctx.lineWidth = 1.5;
    ctx.stroke();
    ctx.fillStyle = 'rgba(255,255,255,0.25)';
    ctx.beginPath(); ctx.ellipse(-r * 0.3, -r * 0.35, r * 0.25, r * 0.18, 0, 0, Math.PI * 2); ctx.fill();
    ctx.restore();
  }

  _drawGhost(g, scaredNow) {
    const ctx = this.ctx;
    const r = this.tile * 0.42;
    const eaten = g.state === 'eaten';
    const absorbing = g.state === 'absorbing';
    const scared = g.state === 'scared' && scaredNow;
    const flashing = scared && (this.scareUntil - performance.now() < 2000) && Math.floor(performance.now() / 200) % 2 === 0;

    // Absorbing state: render a pale teal cell that fades and shrinks
    // over the 400ms window, then the 'eaten' eyes take over. No ghost
    // body, no eyes — this is the neutralisation moment.
    if (absorbing) {
      const t = Math.min(1, (performance.now() - g.absorbStart) / 400);
      const fade = 1 - t;
      const scale = 1 - t * 0.4;
      ctx.save();
      ctx.translate(g.px, g.py);
      // Outer halo — soft teal glow
      ctx.fillStyle = `rgba(120, 191, 191, ${0.35 * fade})`;
      ctx.beginPath();
      ctx.arc(0, 0, r * 1.4 * scale, 0, Math.PI * 2);
      ctx.fill();
      // Cell body — teal radial gradient (mirrors Villi palette)
      const grd = ctx.createRadialGradient(-r * 0.3, -r * 0.3, 1, 0, 0, r * scale);
      grd.addColorStop(0, `rgba(174, 219, 219, ${fade})`);
      grd.addColorStop(1, `rgba(0, 128, 128, ${fade * 0.85})`);
      ctx.fillStyle = grd;
      ctx.beginPath();
      ctx.arc(0, 0, r * scale, 0, Math.PI * 2);
      ctx.fill();
      // Nucleus highlight
      ctx.fillStyle = `rgba(255, 255, 255, ${0.3 * fade})`;
      ctx.beginPath();
      ctx.ellipse(-r * 0.3 * scale, -r * 0.35 * scale, r * 0.25 * scale, r * 0.18 * scale, 0, 0, Math.PI * 2);
      ctx.fill();
      ctx.restore();
      return;
    }

    ctx.save();
    ctx.translate(g.px, g.py);

    if (!eaten) {
      const baseColor = flashing ? '#def4f4' : scared ? '#008080' : g.color;
      if (!scared) {
        ctx.fillStyle = 'rgba(180,68,58,0.08)';
        ctx.beginPath(); ctx.arc(0, -1, r + 4, 0, Math.PI * 2); ctx.fill();
      }
      ctx.fillStyle = baseColor;
      ctx.beginPath();
      ctx.moveTo(-r, 2);
      ctx.arc(0, 0, r, Math.PI, 0, false);
      ctx.lineTo(r, r * 0.8);
      const bumps = 4;
      const amp = r * 0.22;
      for (let i = 0; i < bumps; i++) {
        const x1 = r - ((i + 0.5) / bumps) * 2 * r;
        const x2 = r - ((i + 1) / bumps) * 2 * r;
        const y1 = r * 0.8 + Math.sin(g.wiggle + i) * amp * 0.3;
        const y2 = r * 0.85;
        ctx.quadraticCurveTo((x1 + x2) / 2, y1 - amp, x2, y2);
      }
      ctx.lineTo(-r, 2);
      ctx.closePath();
      ctx.fill();
      ctx.strokeStyle = 'rgba(0,0,0,0.12)';
      ctx.lineWidth = 1;
      ctx.stroke();
    }

    const eyeOffX = r * 0.28;
    const eyeY = -r * 0.15;
    const pupilOff = 1.5;
    const pd = g.dir;
    const pox = pd.x * pupilOff, poy = pd.y * pupilOff;
    ctx.fillStyle = '#fff';
    ctx.beginPath(); ctx.ellipse(-eyeOffX, eyeY, r * 0.18, r * 0.22, 0, 0, Math.PI * 2); ctx.fill();
    ctx.beginPath(); ctx.ellipse(eyeOffX, eyeY, r * 0.18, r * 0.22, 0, 0, Math.PI * 2); ctx.fill();
    ctx.fillStyle = scared || eaten ? '#008080' : '#0f1f24';
    ctx.beginPath(); ctx.arc(-eyeOffX + pox, eyeY + poy, r * 0.09, 0, Math.PI * 2); ctx.fill();
    ctx.beginPath(); ctx.arc(eyeOffX + pox, eyeY + poy, r * 0.09, 0, Math.PI * 2); ctx.fill();

    ctx.restore();
  }

  _percent() {
    const total = this.maze.pelletCount;
    return total ? Math.floor(((this.pelletsEaten + this.powersEaten) / total) * 100) : 0;
  }

  snapshot() {
    const scareMs = Math.max(0, this.scareUntil - performance.now());
    return {
      score: this.score,
      lives: this.lives,
      percent: this._percent(),
      pellets: this.pelletsEaten,
      powers: this.powersEaten,
      flares: this.flaresAbsorbed,
      remaining: this._remainingPellets(),
      elapsed: Math.round(this.elapsed / 1000),
      win: this.win,
      gameOver: this.gameOver,
      // Power-window telemetry for the HUD countdown + edge glow.
      // scareRemainingMs counts down from 20000 -> 0 while a soft-gel
      // effect is active; scareFraction is the same value normalised
      // to [0, 1] so UI code can render progress bars without knowing
      // the raw duration.
      scareRemainingMs: scareMs,
      scareFraction: scareMs / 20000,
    };
  }
}

// Utilities used only by the engine — keep local
function lerp(a, b, t) { return a + (b - a) * t; }
function roundRect(ctx, x, y, w, h, r) {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.arcTo(x + w, y, x + w, y + h, r);
  ctx.arcTo(x + w, y + h, x, y + h, r);
  ctx.arcTo(x, y + h, x, y, r);
  ctx.arcTo(x, y, x + w, y, r);
  ctx.closePath();
}
