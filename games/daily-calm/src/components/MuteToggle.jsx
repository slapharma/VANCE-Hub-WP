import { useState } from 'react';
import { isMuted as readMuted, toggleMuted } from '../brand/audio.js';

/**
 * Small speaker-icon toggle in the top-right of the canvas holder.
 * Clicking flips the shared muted state in brand/audio.js and persists
 * it to localStorage.
 */
export function MuteToggle() {
  const [muted, setMuted] = useState(() => readMuted());
  const onClick = () => setMuted(toggleMuted());
  return (
    <button
      type="button"
      className="mute-toggle"
      onClick={onClick}
      aria-label={muted ? 'Unmute sound' : 'Mute sound'}
      title={muted ? 'Unmute sound' : 'Mute sound'}
    >
      <SpeakerIcon muted={muted} />
    </button>
  );
}

function SpeakerIcon({ muted }) {
  // Inline SVG so the icon inherits currentColor and there's no asset
  // load. 18×18 at center of the 32×32 button.
  return (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M11 5 L6 9 H3 V15 H6 L11 19 Z" />
      {muted ? (
        <>
          <line x1="16" y1="9" x2="22" y2="15" />
          <line x1="22" y1="9" x2="16" y2="15" />
        </>
      ) : (
        <>
          <path d="M15.5 8.5 A5 5 0 0 1 15.5 15.5" />
          <path d="M18.5 6 A9 9 0 0 1 18.5 18" />
        </>
      )}
    </svg>
  );
}
