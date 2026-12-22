import { useEffect, useRef } from 'react';
import { startHowToLoop } from '../brand/howToAnimator.js';

export function HowToModal({ onStart, beat, themeLabel }) {
  const canvasRef = useRef(null);
  useEffect(() => {
    if (!canvasRef.current) return undefined;
    return startHowToLoop(canvasRef.current);
  }, []);
  return (
    <div className="overlay">
      <div className="modal" role="dialog" aria-label="How to play">
        <div className="modal-head">
          <span className="eyebrow">{themeLabel || 'Daily Calm'}</span>
          <h2>{beat > 0 ? `Beat ${beat.toLocaleString('en-GB')} points` : "Clear today's maze"}</h2>
          <p>Everyone gets the same maze each day. It changes at midnight UTC.</p>
        </div>
        <div className="modal-body">
          <button className="btn btn-primary btn-block" onClick={onStart}>Start run</button>
          <div className="howto-preview"><canvas ref={canvasRef} /></div>
          <div className="legend">
            <div className="legend-item"><span className="sw villi" /><span className="txt"><b>Villi (you)</b>Three lives.</span></div>
            <div className="legend-item"><span className="sw"><span className="dot-s" /></span><span className="txt"><b>Dot</b>+10 points</span></div>
            <div className="legend-item"><span className="sw gold" /><span className="txt"><b>Gold capsule</b>+50, then catch the chasers for 20 seconds</span></div>
            <div className="legend-item"><span className="sw flare" /><span className="txt"><b>Chasers</b>Avoid them. +200 when caught.</span></div>
          </div>
          <p className="small">Swipe or use the arrow pad on a phone. Use arrow keys or WASD on a computer.</p>
        </div>
      </div>
    </div>
  );
}
