import { UNLOCK_POINTS } from '../../state/logic.js';

const n = (v) => v.toLocaleString('en-GB');

export function StatsCard({ totalPoints, best, streak, onUnlock }) {
  const unlocked = totalPoints >= UNLOCK_POINTS;
  return (
    <div className="card">
      <div className="points-hero">
        <div className="label">Your points</div>
        <div className="big">{n(totalPoints)}</div>
        <div className="sub">{unlocked ? 'Recipe reward unlocked' : `${n(UNLOCK_POINTS - totalPoints)} to unlock recipes by email`}</div>
        <div className="meter"><div style={{ width: `${Math.min(100, (totalPoints / UNLOCK_POINTS) * 100)}%` }} /></div>
        <div className="stats-row">
          <span>Day streak <b>{streak}</b></span>
          <span>Best run <b>{n(best)}</b></span>
        </div>
      </div>
      {unlocked && onUnlock && (
        <div className="card-body">
          <button className="btn btn-primary btn-block" onClick={onUnlock}>Get recipes by email</button>
        </div>
      )}
    </div>
  );
}
