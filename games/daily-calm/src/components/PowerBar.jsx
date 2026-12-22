/**
 * Soft-gel power-window indicator.
 *
 * Renders a thin teal progress strip between the canvas and the health
 * strip whenever `fraction > 0`. Collapses to zero height when the
 * scare window isn't active, so layout doesn't jump when it appears.
 *
 * Fraction is on [0, 1] — 1 = just eaten the soft-gel, 0 = window ended.
 * The fill bar drains left-to-right as the window counts down.
 */
export function PowerBar({ fraction, remainingMs }) {
  const active = fraction > 0;
  const secondsLeft = Math.ceil(remainingMs / 1000);
  return (
    <div className={`power-bar${active ? ' active' : ''}`} aria-hidden={!active}>
      <span className="power-bar-label">Capsule time</span>
      <div className="power-bar-track">
        <div
          className="power-bar-fill"
          style={{ width: `${Math.max(0, Math.min(100, fraction * 100))}%` }}
        />
      </div>
      <span className="power-bar-val">{active ? `${secondsLeft}s` : '—'}</span>
    </div>
  );
}
