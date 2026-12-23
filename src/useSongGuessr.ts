import { useEffect, useMemo, useRef, useState } from 'react';
import type { Answers, AnswerSeconds, Category, LobbyStartTimer, Rules, SongSelection } from './protocol';
import { initialSongGuessrView, inviteFromSearch, SongGuessrClient } from './songGuessrClient';
import type { SongGuessrView } from './songGuessrClient';

export interface SongGuessr extends SongGuessrView {
  setVolume(v: number): void;
  enableAudio(): Promise<boolean>;
  toggleReady(): Promise<void>;
  create(nickname: string): Promise<void>;
  join(nickname: string, code: string): Promise<void>;
  updateRules(rules: Rules, answerSeconds?: AnswerSeconds): Promise<void>;
  updateSongSelection(songSelection: SongSelection): Promise<void>;
  retryCatalog(): Promise<void>;
  startGame(timer: LobbyStartTimer): Promise<void>;
  removePlayer(playerId: string, confirmedOfflineAt: number): Promise<void>;
  retryClip(): Promise<void>;
  startCountdown(): Promise<void>;
  replaceClip(): Promise<void>;
  changeAnswer(roundId: string, category: Category, value: string): Promise<void>;
  entryEdited(): void;
  guess(answers: Answers): Promise<void>;
  advance(): Promise<void>;
  finishEarly(): Promise<void>;
  rematch(): Promise<void>;
}

const inviteCode = () => typeof window === 'undefined' ? '' : inviteFromSearch(window.location.search);

function storeInvite(code: string): void {
  const url = new URL(window.location.href);
  if (url.searchParams.get('raum') === code) return;
  url.searchParams.set('raum', code);
  try { window.history.replaceState(window.history.state, '', url); } catch { /* The room can still be played. */ }
}

/** Only canGuess, not the polled room phase, marks the beginning of local playback. */
export function useSongGuessr(): SongGuessr {
  const [view, setView] = useState(() => initialSongGuessrView(inviteCode()));
  const client = useRef<SongGuessrClient | null>(null);

  useEffect(() => {
    const code = inviteCode();
    setView(initialSongGuessrView(code));
    const run = new SongGuessrClient(code, setView, storeInvite);
    client.current = run;
    run.followInvite(code);

    const followLink = () => run.followInvite(inviteCode());
    const wake = () => run.wake();
    const onVisibility = () => { if (!document.hidden) wake(); };
    window.addEventListener('popstate', followLink);
    window.addEventListener('online', wake);
    document.addEventListener('visibilitychange', onVisibility);
    return () => {
      client.current = null;
      run.dispose();
      window.removeEventListener('popstate', followLink);
      window.removeEventListener('online', wake);
      document.removeEventListener('visibilitychange', onVisibility);
    };
  }, []);

  const actions = useMemo((): Omit<SongGuessr, keyof SongGuessrView> => ({
    setVolume: v => client.current?.setVolume(v),
    enableAudio: async () => await client.current?.enableAudio() ?? false,
    toggleReady: async () => { await client.current?.toggleReady(); },
    create: async nickname => { await client.current?.create(nickname); },
    join: async (nickname, code) => { await client.current?.join(nickname, code); },
    updateRules: async (rules, answerSeconds) => { await client.current?.updateRules(rules, answerSeconds); },
    updateSongSelection: async selection => { await client.current?.updateSongSelection(selection); },
    retryCatalog: async () => { await client.current?.retryCatalog(); },
    startGame: async timer => { await client.current?.startGame(timer); },
    removePlayer: async (playerId, confirmedOfflineAt) => { await client.current?.removePlayer(playerId, confirmedOfflineAt); },
    retryClip: async () => { await client.current?.retryClip(); },
    startCountdown: async () => { await client.current?.startCountdown(); },
    replaceClip: async () => { await client.current?.replaceClip(); },
    changeAnswer: async (roundId, category, value) => { await client.current?.changeAnswer(roundId, category, value); },
    entryEdited: () => client.current?.entryEdited(),
    guess: async answers => { await client.current?.guess(answers); },
    advance: async () => { await client.current?.advance(); },
    finishEarly: async () => { await client.current?.finishEarly(); },
    rematch: async () => { await client.current?.rematch(); },
  }), []);

  return { ...view, ...actions };
}
