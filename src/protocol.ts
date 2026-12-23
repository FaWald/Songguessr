export type Category = 'title' | 'artist' | 'year';
export type RuleMode = 'off' | 'choice' | 'text';
export type Rules = Record<Category, RuleMode>;
export type SongSelection =
  | { mode: 'all' }
  | { mode: 'genre' | 'playlist'; label: string }
  | { mode: 'playlistMix'; playlists: string[] };

export interface SongSelectionOptions {
  genres: string[];
  playlists: string[];
}

export const ANSWER_SECONDS = [10, 15, 20, 30, 45, 60] as const;
export type AnswerSeconds = typeof ANSWER_SECONDS[number];
export type Answers = Partial<Record<Category, string>>;
export type ClipStatus = 'waiting' | 'ready' | 'error';
export type Phase = 'lobby' | 'preload' | 'countdown' | 'playing' | 'reveal' | 'finale';
export type EarlyFinishTarget = 'lobby' | 'finale';

export interface Standing {
  id: string;
  nickname: string;
  score: number;
}

export interface Player extends Standing {
  consented: boolean;
  audioEnabled: boolean; // All connected windows of this seat.
  ready: boolean;
  online: boolean;
  onlineWindows: number;
  clipStatus: ClipStatus; // Current clip across all connected windows, independent of audio.
}

export interface AnswerOption {
  id: string;
  label: string;
}

export interface Reveal {
  winnerId: string | null;
  winnerNickname: string | null;
  points: number; // The round winner's award, also recorded in older reveals.
  awards?: Array<{ id: string; nickname: string; points: number }>;
  title: string;
  artist: string;
  releaseYear: number;
  youtubeUrl?: string;
}

export interface PreviousReveal extends Reveal {
  roundId: string;
  roundNumber: number;
}

export interface Round {
  id: string;
  number: number;
  preloadDecisionAt?: number;
  isReplacement?: boolean;
  startAt: number | null;
  canReplaceClip?: boolean;
  answerEndsAt: number | null;
  advanceAt: number | null;
  earlyFinishAt: number | null; // Earliest voluntary finish for this seat in the current round.
  earlyFinishTarget: EarlyFinishTarget | null;
  earlyFinishAsHost: boolean; // True when acting for a room with no playable seats.
  myAnswers: Answers | null;
  myAnswerRevision?: number; // Revision of the last full draft; confirming a choice alone leaves it unchanged.
  savedInAnotherWindow?: boolean;
  myFeedback?: 'correct' | 'late' | 'wrong' | 'incomplete';
  myCorrectCategories?: Category[];
  options: Partial<Record<Category, AnswerOption[]>>;
  reveal: Reveal | null;
}

export interface RoomState {
  code: string;
  phase: Phase;
  revision: number;
  serverTime: number;
  me: string;
  founderId: string;
  hostId: string;
  rules: Rules;
  songSelection: SongSelection;
  songSelectionOptions?: SongSelectionOptions; // Catalog labels are available to the host in the lobby.
  answerSeconds: AnswerSeconds | null; // Text-only rounds have no time limit.
  lobbyEndsAt: number | null; // Server time for the first preload, separate from the round countdown.
  lobbyTimerRevision?: number | null; // The revision that started this timer stays fixed until it is replaced.
  rematchAt: number | null; // Earliest server time for the host to leave the finale.
  catalogBlocked: boolean;
  players: Player[];
  round: Round | null;
  previousReveal: PreviousReveal | null;
  previousStandings: Standing[] | null;
  totalRounds: number;
  notice: string | null;
}

export function earlyFinishDecision(room: RoomState) {
  const round = room.round;
  if (round?.earlyFinishAt == null || round.earlyFinishTarget == null || room.serverTime < round.earlyFinishAt) return null;
  return { roundId: round.id, earlyFinishAt: round.earlyFinishAt, earlyFinishTarget: round.earlyFinishTarget };
}

export interface RoomResponse {
  state: RoomState;
  pendingChangeAccepted?: boolean; // Only on a status check for a particular edit in this window and round.
  guess?: 'saved' | 'wrong' | 'won' | 'closed' | 'superseded';
}

export type LobbyStartTimer = Pick<RoomState, 'code' | 'lobbyEndsAt' | 'lobbyTimerRevision' | 'revision'>;

export interface SessionResponse {
  csrf: string;
  demo: boolean;
}
