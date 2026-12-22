import { useState, useEffect, useRef, useCallback, useMemo } from 'react';
import { HUD } from './components/HUD.jsx';
import { ProgressStrip } from './components/ProgressStrip.jsx';
import { PowerBar } from './components/PowerBar.jsx';
import { MuteToggle } from './components/MuteToggle.jsx';
import { DPad } from './components/DPad.jsx';
import { Toasts } from './components/Toasts.jsx';
import { StatsCard } from './components/side/StatsCard.jsx';
import { HowToModal } from './modals/HowToModal.jsx';
import { EndModal } from './modals/EndModal.jsx';
import { RecipesModal } from './modals/RecipesModal.jsx';
import { WaitlistModal } from './modals/WaitlistModal.jsx';
import { MazeEngine } from './game/engine.js';
import { generateDailyMaze } from './game/maze.js';
import { usePersistence } from './hooks/usePersistence.js';
import { useEngineSnap } from './hooks/useEngineSnap.js';
import { burstConfetti } from './brand/confetti.js';
import { playPellet, playSoftGel, playAbsorb, playHit, playWin } from './brand/audio.js';
import { readParams, themeFor, utcDay, nextStreak, liveStreak, levelConfig, levelFor, mazeSeed, dailyBonus } from './state/logic.js';
import { track, getConfig, savePlayer } from './state/api.js';

export function App() {
  const canvasRef = useRef(null);
  const engineRef = useRef(null);
  const holderRef = useRef(null);
  const timerRef = useRef(0);
  const params = useMemo(() => readParams(window.location.search, utcDay()), []);
  // A challenge link fixes the maze. Without one, a tab left open overnight
  // still gets the new maze at the next run.
  const challenge = useMemo(() => (params.level || params.day !== utcDay() ? { day: params.day, level: params.level } : null), [params]);
  const dayRef = useRef(params.day);
  const runRef = useRef({ level: 1, ownLevel: 1 });
  const [modal, setModal] = useState('howto'); // howto | end | recipes | waitlist | null
  const [toasts, setToasts] = useState([]);
  const [saved, setSaved] = usePersistence();
  const [result, setResult] = useState(null);
  const [running, setRunning] = useState(false);
  const [config, setConfig] = useState({ waitlist: false, consent: '' });
  const [player, setPlayer] = useState(null); // the server's record, once confirmed

  const ownLevel = levelFor(saved.level, saved.lastPlayed, utcDay());
  const nextLevel = challenge?.level || ownLevel;

  useEffect(() => { getConfig().then(setConfig); }, []);
  useEffect(() => {
    if (!config.waitlist || !saved.key) return;
    savePlayer({ key: saved.key }).then((p) => { if (p?.confirmed) setPlayer(p); });
  }, [config.waitlist, saved.key]);

  const send = useCallback((name) => track(name, params.source), [params.source]);

  useEffect(() => { send('load'); }, [send]);

  const pushToast = useCallback((text, amt) => {
    const id = Math.random().toString(36).slice(2);
    setToasts((ts) => [...ts, { id, text, amt }]);
    setTimeout(() => setToasts((ts) => ts.filter((t) => t.id !== id)), 2200);
  }, []);

  const handleGameOver = useCallback((final) => {
    setRunning(false);
    const today = utcDay();
    const streak = nextStreak(saved.streak, saved.lastPlayed, today);
    const bonus = dailyBonus(streak, saved.lastPlayed, today);
    const totalPoints = saved.totalPoints + final.score + bonus;
    const { level, ownLevel: reached } = runRef.current;
    setSaved({ ...saved, streak, totalPoints, lastPlayed: today, best: Math.max(saved.best, final.score), level: reached });
    setResult({ win: final.win, score: final.score, percent: final.percent, day: dayRef.current, streak, totalPoints, level, bonus });
    if (config.waitlist && saved.key) {
      savePlayer({ key: saved.key, score: final.score, level: reached }).then((p) => { if (p?.confirmed) setPlayer(p); });
    }
    send('game_over');
    if (final.win && holderRef.current) burstConfetti(holderRef.current, { bursts: 3 });
    // The win has already waited for the maze sweep. A loss gets a short pause.
    timerRef.current = setTimeout(() => setModal('end'), final.win ? 250 : 600);
  }, [saved, setSaved, send, config.waitlist]);

  const snap = useEngineSnap(engineRef, running, handleGameOver);

  const start = useCallback(() => {
    clearTimeout(timerRef.current);
    if (engineRef.current) engineRef.current.stop();
    dayRef.current = challenge?.day || utcDay();
    const own = levelFor(saved.level, saved.lastPlayed, utcDay());
    const rules = levelConfig(challenge?.level || own);
    runRef.current = { level: rules.level, ownLevel: own };
    const engine = new MazeEngine(canvasRef.current, generateDailyMaze(mazeSeed(dayRef.current, rules.level), rules), {
      theme: themeFor(dayRef.current),
      ghosts: rules.ghosts,
      ghostSpeed: rules.ghostSpeed,
      zoom: rules.zoom,
      onEvent: (e) => {
        if (e.type === 'dot') playPellet();
        else if (e.type === 'power') { pushToast('Gold capsule', e.score); playSoftGel(); }
        else if (e.type === 'caught') { pushToast('Chaser caught', e.score); playAbsorb(); }
        else if (e.type === 'hit') { pushToast('Life lost'); playHit(); }
        else if (e.type === 'win') { pushToast('Maze cleared', 500); playWin(); }
      },
    });
    engineRef.current = engine;
    engine.start();
    setRunning(true);
    setModal(null);
    send('game_start');
  }, [challenge, saved.level, saved.lastPlayed, pushToast, send]);

  useEffect(() => () => {
    clearTimeout(timerRef.current);
    if (engineRef.current) engineRef.current.stop();
  }, []);

  const setDir = useCallback((dx, dy) => engineRef.current?.setDir(dx, dy), []);

  // Swipe on the maze. A short tap is not a swipe.
  const touch = useRef(null);
  const onTouchStart = (e) => { touch.current = [e.touches[0].clientX, e.touches[0].clientY]; };
  const onTouchMove = (e) => {
    if (!touch.current) return;
    const x = e.touches[0].clientX;
    const y = e.touches[0].clientY;
    const dx = x - touch.current[0];
    const dy = y - touch.current[1];
    if (Math.max(Math.abs(dx), Math.abs(dy)) < 18) return;
    if (Math.abs(dx) > Math.abs(dy)) setDir(Math.sign(dx), 0);
    else setDir(0, Math.sign(dy));
    touch.current = [x, y];
  };

  const openRecipes = () => { send('reward_view'); setModal('recipes'); };
  const openWaitlist = () => { send('reward_view'); setModal('waitlist'); };
  const closeForm = () => setModal(result ? 'end' : 'howto');
  const localPoints = saved.totalPoints + (running ? snap.score : 0);
  const points = player ? player.points + (running ? snap.score : 0) : localPoints;
  const shownLevel = running ? runRef.current.level : nextLevel;

  return (
    <div className="app">
      <div className="game-wrap">
        <section className="stage">
          <HUD snap={snap} onStart={start} canStart={!running && !modal} />
          <div
            className={['canvas-holder', snap.scareFraction > 0 ? 'power-active' : '', modal ? 'has-modal' : ''].filter(Boolean).join(' ')}
            ref={holderRef}
          >
            <Toasts items={toasts} />
            <canvas ref={canvasRef} onTouchStart={onTouchStart} onTouchMove={onTouchMove} aria-label="Maze" />
            <MuteToggle />
            <DPad onDir={setDir} />
            {modal === 'howto' && <HowToModal onStart={start} beat={params.beat} themeLabel={themeFor(dayRef.current).label} level={nextLevel} chasers={levelConfig(nextLevel).ghosts} />}
            {modal === 'end' && result && (
              <EndModal result={result} beat={params.beat} waitlist={config.waitlist} player={player} onPlayAgain={start} onUnlock={openRecipes} onJoin={openWaitlist} onEvent={send} onToast={pushToast} />
            )}
            {modal === 'recipes' && (
              <RecipesModal source={params.source} onClose={closeForm} onSent={() => send('email_submit')} />
            )}
            {modal === 'waitlist' && (
              <WaitlistModal
                consentText={config.consent}
                source={params.source}
                friend={params.friend}
                points={saved.totalPoints}
                level={saved.level}
                playerKey={saved.key}
                onKey={(key) => setSaved((s) => ({ ...s, key }))}
                onClose={closeForm}
                onSent={() => send('email_submit')}
              />
            )}
          </div>
          <PowerBar fraction={snap.scareFraction} remainingMs={snap.scareRemainingMs} />
          <ProgressStrip percent={snap.percent} />
        </section>
        <aside className="side">
          <StatsCard
            totalPoints={points}
            level={shownLevel}
            waitlist={config.waitlist}
            player={player}
            onJoin={running ? undefined : openWaitlist}
            best={saved.best}
            streak={liveStreak(saved.streak, saved.lastPlayed, utcDay())}
            onUnlock={running ? undefined : openRecipes}
          />
          <p className="small note">Daily Calm is a game from VANCE HealthHub. It is not medical advice.</p>
        </aside>
      </div>
    </div>
  );
}
