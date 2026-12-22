import { useState, useEffect } from 'react';
import { STORAGE_KEY } from '../state/logic.js';

// Scores and streak stay in this browser. No name and no email is stored here.
const DEFAULT = { totalPoints: 0, best: 0, lastPlayed: null, streak: 0, level: 0, key: '' };

export function usePersistence() {
  const [state, setState] = useState(load);
  useEffect(() => {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
      // The old demo stored a name and an email in the browser. Remove it.
      localStorage.removeItem('epavance_game_v1');
    } catch {
      // Private mode: the game still works, the streak is not kept.
    }
  }, [state]);
  return [state, setState];
}

function load() {
  try {
    return { ...DEFAULT, ...JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}') };
  } catch {
    return { ...DEFAULT };
  }
}
