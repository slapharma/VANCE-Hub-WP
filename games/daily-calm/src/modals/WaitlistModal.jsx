import { useState } from 'react';
import { joinWaitlist, newKey, hubLink } from '../state/api.js';

// The wording comes from the server (inc/daily-calm.php), so the player agrees
// to exactly what is stored.
export function WaitlistModal({ consentText, source, friend, points, level, playerKey, onKey, onClose, onSent }) {
  const [email, setEmail] = useState('');
  const [consent, setConsent] = useState(false);
  const [website, setWebsite] = useState('');
  const [error, setError] = useState('');
  const [done, setDone] = useState('');
  const [busy, setBusy] = useState(false);

  const submit = async (e) => {
    e.preventDefault();
    if (!/^\S+@\S+\.\S+$/.test(email)) return setError('Please enter a valid email address.');
    if (!consent) return setError('Please tick the box. We cannot add you without it.');
    setBusy(true);
    setError('');
    try {
      const key = playerKey || newKey();
      const message = await joinWaitlist({ email, consent, website, source, friend, points, level, key });
      onKey(key);
      setDone(message);
      onSent();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="overlay">
      <div className="modal" role="dialog" aria-label="Join the B-Vance waitlist">
        <div className="modal-head">
          <span className="eyebrow">B-Vance is not available yet</span>
          <h2>Join the waitlist</h2>
          <p>Keep your points, climb from Bronze to Gold and hear about the launch first. Joining is not an order.</p>
        </div>
        {done ? (
          <>
            <div className="modal-body"><p className="ok">{done}</p></div>
            <div className="modal-foot"><button className="btn btn-primary btn-block" onClick={onClose}>Back to the game</button></div>
          </>
        ) : (
          <form onSubmit={submit} noValidate>
            <div className="modal-body">
              <div className="form-row">
                <input type="email" aria-label="Email address" autoComplete="email" placeholder="you@example.com" value={email} onChange={(e) => { setEmail(e.target.value); setError(''); }} />
              </div>
              {/* Honeypot. People do not see this field. */}
              <input className="hp" tabIndex={-1} autoComplete="off" aria-hidden="true" name="website" value={website} onChange={(e) => setWebsite(e.target.value)} />
              <label className="consent">
                <input type="checkbox" checked={consent} onChange={(e) => { setConsent(e.target.checked); setError(''); }} />
                <span>{consentText}</span>
              </label>
              <p className="small">
                <a href={hubLink('/privacy-policy/', 'privacy')} target="_blank" rel="noopener">Privacy policy</a>
              </p>
              {error && <p className="err" role="alert">{error}</p>}
            </div>
            <div className="modal-foot">
              <button type="button" className="btn btn-ghost" onClick={onClose}>Not now</button>
              <button type="submit" className="btn btn-primary" disabled={busy}>{busy ? 'Sending…' : 'Join the waitlist'}</button>
            </div>
          </form>
        )}
      </div>
    </div>
  );
}
