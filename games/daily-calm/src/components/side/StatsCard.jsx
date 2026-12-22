import { UNLOCK_POINTS, LAST_LEVEL, tierFor } from '../../state/logic.js';

const n = (v) => v.toLocaleString('en-GB');

export function StatsCard({ totalPoints, best, streak, level, waitlist, player, onUnlock, onJoin }) {
  const unlocked = totalPoints >= UNLOCK_POINTS;
  const tier = tierFor(totalPoints);
  let sub = unlocked ? 'Recipe reward unlocked' : `${n(UNLOCK_POINTS - totalPoints)} to unlock recipes by email`;
  let fill = totalPoints / UNLOCK_POINTS;
  if (waitlist) {
    sub = tier.next ? `${n(tier.toGo)} to ${tier.next}` : 'Gold tier reached';
    if (tier.name && tier.next) sub = `${tier.name} tier · ${sub}`;
    fill = tier.next ? totalPoints / (totalPoints + tier.toGo) : 1;
  }
  return (
    <div className="card">
      <div className="points-hero">
        <div className="label">Level {level} of {LAST_LEVEL}</div>
        <div className="big">{n(totalPoints)}</div>
        <div className="sub">{sub}</div>
        <div className="meter"><div style={{ width: `${Math.min(100, fill * 100)}%` }} /></div>
        <div className="stats-row">
          <span>Day streak <b>{streak}</b></span>
          <span>Best run <b>{n(best)}</b></span>
          {player && <span>Friends <b>{player.friends}</b></span>}
        </div>
      </div>
      {waitlist && !player && onJoin && (
        <div className="card-body">
          <button className="btn btn-primary btn-block" onClick={onJoin}>Join the B-Vance waitlist</button>
        </div>
      )}
      {!waitlist && unlocked && onUnlock && (
        <div className="card-body">
          <button className="btn btn-primary btn-block" onClick={onUnlock}>Get recipes by email</button>
        </div>
      )}
    </div>
  );
}
