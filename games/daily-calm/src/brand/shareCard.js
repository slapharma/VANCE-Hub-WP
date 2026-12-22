// A 1080x1080 score card, drawn on a canvas. No image files, so it cannot 404.
import { progressGrid } from '../state/logic.js';

export async function makeScoreCard({ day, score, streak, percent }) {
  const size = 1080;
  const canvas = document.createElement('canvas');
  canvas.width = size;
  canvas.height = size;
  const ctx = canvas.getContext('2d');

  const bg = ctx.createLinearGradient(0, 0, size, size);
  bg.addColorStop(0, '#006666');
  bg.addColorStop(1, '#003d3d');
  ctx.fillStyle = bg;
  ctx.fillRect(0, 0, size, size);

  ctx.textAlign = 'center';
  ctx.fillStyle = '#aedbdb';
  ctx.font = '600 44px Outfit, sans-serif';
  ctx.fillText('VANCE HEALTHHUB', size / 2, 130);
  ctx.fillStyle = '#ffffff';
  ctx.font = '800 96px Outfit, sans-serif';
  ctx.fillText('Daily Calm', size / 2, 240);
  ctx.fillStyle = '#d9a84a';
  ctx.font = '800 240px Outfit, sans-serif';
  ctx.fillText(score.toLocaleString('en-GB'), size / 2, 560);
  ctx.fillStyle = '#ffffff';
  ctx.font = '500 48px Outfit, sans-serif';
  ctx.fillText(streak > 1 ? `${streak} day streak · ${day}` : day, size / 2, 660);
  ctx.font = '48px sans-serif';
  ctx.fillText(progressGrid(percent), size / 2, 770);
  ctx.font = '700 56px Outfit, sans-serif';
  ctx.fillText('Can you beat it?', size / 2, 900);
  ctx.fillStyle = '#aedbdb';
  ctx.font = '500 40px Outfit, sans-serif';
  ctx.fillText('vancehealthhub.co.uk/play', size / 2, 980);

  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('no image'))), 'image/png');
  });
}

export function downloadBlob(blob, filename) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
