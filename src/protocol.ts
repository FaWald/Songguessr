export type Category = 'title' | 'artist' | 'year';
export type RuleMode = 'off' | 'choice' | 'text';
export type Rules = Record<Category, RuleMode>;
export type Answers = Partial<Record<Category, string>>;
export type Phase = 'lobby' | 'preload' | 'countdown' | 'playing' | 'reveal' | 'finale';

export interface Player {
  id: string;
  nickname: string;
  ready: boolean;
  online: boolean;
  onlineWindows: number;
  score: number;
  clipStatus: 'waiting' | 'ready' | 'error';
}

export interface AnswerOption {
  id: string;
  label: string;
}

export interface Reveal {
  winnerId: string;
  winnerNickname: string;
  points: number;
  title: string;
  artist: string;
  releaseYear: number;
  youtubeUrl?: string;
}

export interface Round {
  id: string;
  number: number;
  startAt: number | null;
  options: Partial<Record<Category, AnswerOption[]>>;
  reveal: Reveal | null;
}

export interface RoomState {
  code: string;
  phase: Phase;
  revision: number;
  serverTime: number;
  me: string;
  hostId: string;
  rules: Rules;
  players: Player[];
  round: Round | null;
  totalRounds: number;
  notice: string | null;
}

export interface RoomResponse {
  state: RoomState;
  guess?: 'wrong' | 'won' | 'closed';
}

export interface SessionResponse {
  csrf: string;
  demo: boolean;
}
