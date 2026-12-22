import { useState } from 'react';
import { subscribe, hubLink } from '../state/api.js';

// The wording below is shown to the player. The server stores its own copy with
// the time (inc/daily-calm.php). Change both together.
export const CONSENT_TEXT = 'I agree that Vance Medical Ltd may email me gut-friendly recipes and Daily Calm news. I can unsubscribe at any time.';

export function RecipesModal({ source, onClose, onSent }) {
  const [email, setEmail] = useState('');
  const [consent, setConsent] = useState(false);
  const [website, setWebsite] = useState('');
  const [error, setError] = useState('');
  const [done, setDone] = useState('');
  const [busy, setBusy] = useState(false);

  const submit = async (e) => {
    e.preventDefault();
    if (!/^\S+@\S+\.\S+$/.test(email)) return setError('Please enter a valid email address.');
    if (!consent) return setError('Please tick the box. We cannot email you without it.');
    setBusy(true);
    setError('');
    try {
      setDone(await subscribe({ email, consent, source, website }));
      onSent();
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="overlay">
      <div className="modal" role="dialog" aria-label="Recipes by email">
        <div className="modal-head">
          <span className="eyebrow">Your reward</span>
          <h2>Recipes by email</h2>
          <p>We will send one email to confirm your address. When you confirm, the recipes arrive.</p>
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
                <span>{CONSENT_TEXT}</span>
              </label>
              <p className="small">
                <a href={hubLink('/privacy-policy/', 'privacy')} target="_blank" rel="noopener">Privacy policy</a>
              </p>
              {error && <p className="err" role="alert">{error}</p>}
            </div>
            <div className="modal-foot">
              <button type="button" className="btn btn-ghost" onClick={onClose}>Not now</button>
              <button type="submit" className="btn btn-primary" disabled={busy}>{busy ? 'Sending…' : 'Send my recipes'}</button>
            </div>
          </form>
        )}
      </div>
    </div>
  );
}
