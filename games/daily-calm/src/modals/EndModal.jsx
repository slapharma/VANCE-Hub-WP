import { useState } from 'react';
import { shareText, UNLOCK_POINTS } from '../state/logic.js';
import { hubLink } from '../state/api.js';
import { makeScoreCard, downloadBlob } from '../brand/shareCard.js';

const NEXT = [
  { path: '/gastro-health-survey/', key: 'survey', title: '2-minute Self-Assessment', text: 'Get guides and recipes picked for you.' },
  { path: '/gastro-meal-planner/', key: 'recipes', title: 'Recipe planner', text: 'Choose recipes and plan your week.' },
  { path: '/gastro-health-explained/', key: 'explained', title: 'Gastro health explained', text: 'Plain guides to common gut conditions.' },
];

export function EndModal({ result, beat, onPlayAgain, onUnlock, onEvent, onToast }) {
  const [copied, setCopied] = useState(false);
  const { win, score, percent, day, streak, totalPoints } = result;
  const text = shareText({ day, score, streak, percent });
  const canShare = typeof navigator !== 'undefined' && !!navigator.share;

  const share = async () => {
    onEvent('share_click');
    try {
      if (canShare) {
        await navigator.share({ text });
        return;
      }
      await navigator.clipboard.writeText(text);
      setCopied(true);
      setTimeout(() => setCopied(false), 2500);
    } catch (e) {
      if (e && e.name === 'AbortError') return;
      onToast('Copy failed. Select the text below by hand.');
    }
  };

  const download = async () => {
    onEvent('share_click');
    try {
      downloadBlob(await makeScoreCard({ day, score, streak, percent }), `daily-calm-${day}.png`);
    } catch {
      onToast('The card could not be made. Use Share instead.');
    }
  };

  let challenge = '';
  if (beat > 0) challenge = score > beat ? ` You beat ${beat.toLocaleString('en-GB')}.` : ` ${(beat - score + 1).toLocaleString('en-GB')} more points beats the challenge.`;

  return (
    <div className="overlay">
      <div className="modal" role="dialog" aria-label="Run result">
        <div className="modal-head">
          <span className="eyebrow">{win ? 'Maze cleared' : 'Run over'}</span>
          <h2>{score.toLocaleString('en-GB')} points</h2>
          <p>
            You collected {percent}% of the maze. {streak > 1 ? `${streak} day streak.` : 'Come back tomorrow for a new maze.'}
            {challenge}
          </p>
        </div>
        <div className="modal-body">
          <button className="btn btn-primary btn-block" onClick={onPlayAgain}>Play again</button>
          <div className="share-row">
            <button className="btn btn-primary btn-sm" onClick={share}>{canShare ? 'Share' : copied ? 'Copied ✓' : 'Copy share text'}</button>
            <button className="btn btn-secondary btn-sm" onClick={download}>Download card</button>
          </div>
          <pre className="share-text">{text}</pre>
          {totalPoints >= UNLOCK_POINTS && (
            <button className="btn btn-primary btn-block" onClick={onUnlock}>Get recipes by email</button>
          )}
          <div className="next">
            {NEXT.map((n) => (
              <a key={n.key} className="next-card" href={hubLink(n.path, n.key)} target="_top" onClick={() => onEvent('hub_click')}>
                <b>{n.title}</b>
                <span>{n.text}</span>
              </a>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
