/**
 * Ambient healing tones — Web Audio synth only, zero asset files.
 *
 * Palette is deliberately calm/clinical, not arcade: sine and triangle
 * waves, soft attacks, longer decays, low-mid frequencies. The goal is
 * that a player who mutes still doesn't feel they lost much; unmuted,
 * the game feels brand-consistent with EPAVANCE's medical register.
 *
 * All state lives in module scope — one shared AudioContext per page.
 * Lazy init on first play so we don't break autoplay policies (a call
 * from inside a click handler such as Start Run is the trigger).
 */

const MUTE_KEY = 'epavance_audio_muted';

let ctx = null;
let masterGain = null;
let muted = loadMuted();
let lastPelletAt = 0;

function loadMuted() {
  try {
    return localStorage.getItem(MUTE_KEY) === '1';
  } catch {
    return false;
  }
}

function saveMuted(val) {
  try {
    localStorage.setItem(MUTE_KEY, val ? '1' : '0');
  } catch {
    /* ignore private-mode write failures */
  }
}

function ensureCtx() {
  if (muted) return null;
  if (!ctx) {
    const AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return null;
    ctx = new AC();
    masterGain = ctx.createGain();
    masterGain.gain.value = 0.35;
    masterGain.connect(ctx.destination);
  }
  if (ctx.state === 'suspended') {
    ctx.resume().catch(() => { /* ignore resume rejection */ });
  }
  return ctx;
}

/**
 * Play a single oscillator note with an ADSR-lite envelope.
 * freq    - frequency in Hz
 * dur     - total duration in seconds
 * opts.gain    - peak gain (default 0.3)
 * opts.type    - oscillator type ('sine' | 'triangle' | 'square' | 'sawtooth')
 * opts.attack  - attack time in seconds (default 0.01)
 * opts.detune  - detune in cents
 */
function tone(freq, dur, opts = {}) {
  const c = ensureCtx();
  if (!c) return;
  const { gain = 0.3, type = 'sine', attack = 0.01, detune = 0 } = opts;
  const now = c.currentTime;
  const osc = c.createOscillator();
  const g = c.createGain();
  osc.type = type;
  osc.frequency.value = freq;
  osc.detune.value = detune;
  g.gain.setValueAtTime(0, now);
  g.gain.linearRampToValueAtTime(gain, now + attack);
  g.gain.exponentialRampToValueAtTime(0.0001, now + dur);
  osc.connect(g);
  g.connect(masterGain);
  osc.start(now);
  osc.stop(now + dur + 0.05);
}

// ---------- Public sound effects ----------

/**
 * Soft chime on EPA molecule pickup. Throttled to 60ms min spacing so
 * chaining pellets produces a gentle shimmer, not a honking mash.
 */
export function playPellet() {
  if (muted) return;
  const now = performance.now();
  if (now - lastPelletAt < 60) return;
  lastPelletAt = now;
  tone(1040, 0.18, { type: 'sine', gain: 0.12, attack: 0.005 });
}

/**
 * Warmer two-oscillator pad swell on soft-gel pickup. A major third
 * (C5 + E5) gives the power moment a positive, uplifted character.
 */
export function playSoftGel() {
  if (muted) return;
  tone(523.25, 1.2, { type: 'triangle', gain: 0.22, attack: 0.05 });
  tone(659.25, 1.2, { type: 'triangle', gain: 0.17, attack: 0.05, detune: -4 });
  // Subtle high shimmer
  tone(1318.5, 0.6, { type: 'sine', gain: 0.06, attack: 0.08 });
}

/**
 * Bright ascending chime on flare absorbed (ghost neutralised).
 */
export function playAbsorb() {
  if (muted) return;
  const c = ensureCtx();
  if (!c) return;
  // Three quick ascending notes
  tone(659.25, 0.18, { type: 'sine', gain: 0.18 });
  setTimeout(() => tone(783.99, 0.18, { type: 'sine', gain: 0.18 }), 60);
  setTimeout(() => tone(987.77, 0.3, { type: 'sine', gain: 0.22 }), 120);
}

/**
 * Low resonant thud on player hit. Not painful, not alarmist — a soft
 * low-register note that reads as setback without clinical-thriller
 * tension.
 */
export function playHit() {
  if (muted) return;
  tone(90, 0.35, { type: 'sine', gain: 0.32, attack: 0.002 });
  tone(135, 0.25, { type: 'triangle', gain: 0.18, attack: 0.01 });
}

/**
 * Major triad on win — the game's calm destination sound.
 */
export function playWin() {
  if (muted) return;
  tone(523.25, 1.6, { type: 'triangle', gain: 0.2, attack: 0.05 });
  setTimeout(() => tone(659.25, 1.5, { type: 'triangle', gain: 0.18, attack: 0.05 }), 120);
  setTimeout(() => tone(783.99, 1.4, { type: 'triangle', gain: 0.2, attack: 0.05 }), 240);
}

// ---------- Mute control ----------

export function isMuted() {
  return muted;
}

export function setMuted(val) {
  muted = !!val;
  saveMuted(muted);
  if (muted && ctx && masterGain) {
    // Cut any currently-ringing tones immediately.
    masterGain.gain.cancelScheduledValues(ctx.currentTime);
    masterGain.gain.setValueAtTime(0, ctx.currentTime);
  } else if (!muted && ctx && masterGain) {
    masterGain.gain.setValueAtTime(0.35, ctx.currentTime);
  }
}

export function toggleMuted() {
  setMuted(!muted);
  return muted;
}
