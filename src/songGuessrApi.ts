import type { Answers, AnswerSeconds, EarlyFinishTarget, RoomResponse, Rules, SessionResponse, SongSelection } from './protocol';

/**
 * Ordered within a windowVersion. clipLoaded.ok describes decoding independently of output.
 * Reuse the same audioSequence when redelivering a result; a new load gets a new sequence.
 */
export type WindowAudio = { audioEnabled: boolean; audioSequence: number };

export type MemberAction =
  | { action: 'rules'; rules: Rules; answerSeconds?: AnswerSeconds }
  | { action: 'songSelection'; songSelection: SongSelection }
  | { action: 'retryCatalog' }
  | ({ action: 'startGame'; lobbyEndsAt: number; lobbyTimerRevision: number; revision: number } & WindowAudio)
  | ({ action: 'ready'; ready: boolean; revision: number } & WindowAudio)
  | ({ action: 'audio' } & WindowAudio)
  | { action: 'removePlayer'; playerId: string; confirmedOfflineAt: number }
  | { action: 'rematch'; rematchAt: number }
  | ({ action: 'clipLoaded'; roundId: string; ok: boolean } & WindowAudio)
  | ({ action: 'startCountdown'; roundId: string } & WindowAudio)
  | ({ action: 'finishEarly'; roundId: string; earlyFinishAt: number; earlyFinishTarget: EarlyFinishTarget } & WindowAudio)
  | { action: 'replace' | 'advance'; roundId: string }
  | ({
      action: 'guess'; roundId: string; answers: Answers; changeId: string;
    } & Partial<WindowAudio> & (
      | { choiceOnly: true; expectedAnswerRevision?: never } // Confirm these choices without replacing any text.
      | { choiceOnly?: never; expectedAnswerRevision?: number } // Automatic draft retry; 0 means no prior draft.
    ));

export type Action =
  | { action: 'create'; nickname: string }
  | ({ room: string } & (MemberAction | { action: 'join'; nickname: string }));

export interface Timed<T> {
  value: T;
  sentAt: number;
  receivedAt: number;
}

const SESSION_CODES = new Set(['csrf', 'invalid_csrf', 'csrf_invalid', 'session_expired']);

export class RequestError extends Error {
  constructor(readonly status: number | null, readonly code: string, message: string) {
    super(message);
  }

  get needsSession(): boolean {
    return this.status === 401 || (this.status === 403 && SESSION_CODES.has(this.code));
  }

  get connectionIssue(): boolean {
    return this.status === null || this.status >= 500 || this.needsSession;
  }
}

export const isRequestConnectionIssue = (error: unknown) =>
  error instanceof RequestError && error.connectionIssue;

async function readSession(response: Response): Promise<SessionResponse> {
  const session: SessionResponse = await response.json();
  if (!session || typeof session.csrf !== 'string' || !session.csrf || typeof session.demo !== 'boolean') {
    throw new Error('Invalid session response');
  }
  return session;
}

async function readRoom(response: Response): Promise<RoomResponse> {
  const result: RoomResponse = await response.json();
  if (!result?.state || typeof result.state.code !== 'string'
    || !Number.isFinite(result.state.revision) || !Number.isFinite(result.state.serverTime)
    || !Array.isArray(result.state.players)) {
    throw new Error('Invalid room response');
  }
  return result;
}

type GameWindow = { windowId: string; windowVersion: number };

function gameWindow(): GameWindow {
  const fresh = { windowId: crypto.randomUUID(), windowVersion: 1 };
  if (typeof window === 'undefined') return fresh;

  // Only reuse this tab's history entry on a reload. A duplicated tab may inherit the entry.
  const navigation = performance.getEntriesByType('navigation')[0] as PerformanceNavigationTiming | undefined;
  const previous: GameWindow | undefined = history.state?.songGuessrWindow;
  const current = navigation?.type === 'reload' && previous
    ? { windowId: previous.windowId, windowVersion: previous.windowVersion + 1 }
    : fresh;
  try {
    history.replaceState({ ...history.state, songGuessrWindow: current }, '');
  } catch { /* The session still owns the seat when history storage is unavailable. */ }
  return current;
}

export class SongGuessrApi {
  private readonly gameWindow = gameWindow();
  private token: SessionResponse | null = null;
  private pendingSession: Promise<SessionResponse> | null = null;

  constructor(
    private readonly life: AbortSignal,
    private readonly onSession: (session: SessionResponse) => void,
    private readonly now: () => number,
  ) {}

  session(): Promise<SessionResponse> {
    if (this.token) return Promise.resolve(this.token);

    this.pendingSession ??= this.request('api/session.php', { method: 'GET' }, this.life, 5_000, readSession)
      .then(({ value }) => {
        this.token = value;
        this.onSession(value);
        return value;
      })
      .finally(() => { this.pendingSession = null; });

    return this.pendingSession;
  }

  status(room: string, audio: WindowAudio, signal: AbortSignal,
    check?: { roundId: string; pendingChangeId: string }): Promise<Timed<RoomResponse>> {
    return this.post('api/status.php', { room, ...audio, ...check }, signal, 4_000);
  }

  action(payload: Action, signal: AbortSignal): Promise<Timed<RoomResponse>> {
    return this.post('api/action.php', payload, signal, 8_000);
  }

  async clip(room: string, roundId: string, signal: AbortSignal): Promise<ArrayBuffer> {
    const query = new URLSearchParams({ room, roundId });
    const { value } = await this.withSession(signal, () =>
      this.request(`api/clip.php?${query}`, { method: 'GET' }, signal, 8_000, res => res.arrayBuffer()));
    return value;
  }

  private post(url: string, payload: object, signal: AbortSignal, timeout: number) {
    return this.withSession(signal, session => this.request(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': session.csrf },
      body: JSON.stringify({ ...payload, ...this.gameWindow }),
    }, signal, timeout, readRoom));
  }

  private async withSession<T>(signal: AbortSignal, send: (session: SessionResponse) => Promise<T>): Promise<T> {
    signal.throwIfAborted();
    const session = await this.session();
    try {
      return await send(session);
    } catch (error) {
      signal.throwIfAborted();
      if (!(error instanceof RequestError) || !error.needsSession) throw error;

      // Only retry a rejection known to occur before the server applied an action.
      if (this.token === session) this.token = null;
      return send(await this.session());
    }
  }

  private async request<T>(
    url: string,
    init: RequestInit,
    signal: AbortSignal,
    timeout: number,
    read: (response: Response) => Promise<T>,
  ): Promise<Timed<T>> {
    signal.throwIfAborted();
    const request = new AbortController();
    const cancel = () => request.abort();
    signal.addEventListener('abort', cancel, { once: true });
    const timer = setTimeout(cancel, timeout);
    try {
      const sentAt = this.now();
      const response = await fetch(url, {
        ...init, credentials: 'same-origin', mode: 'same-origin', cache: 'no-store', signal: request.signal,
      });
      const receivedAt = this.now();
      if (!response.ok) {
        const body = await response.json().catch(() => null);
        request.signal.throwIfAborted();
        const code = typeof body?.error?.code === 'string' ? body.error.code : 'http_error';
        const message = typeof body?.error?.message === 'string' ? body.error.message : 'Die Anfrage ist fehlgeschlagen.';
        throw new RequestError(response.status, code, message);
      }

      const value = await read(response);
      request.signal.throwIfAborted();
      return { value, sentAt, receivedAt };
    } catch (error) {
      signal.throwIfAborted();
      if (error instanceof RequestError) throw error;
      throw new RequestError(null, request.signal.aborted ? 'timeout' : 'network',
        request.signal.aborted ? 'Der Server antwortet nicht rechtzeitig.' : 'Der Server ist gerade nicht erreichbar.');
    } finally {
      clearTimeout(timer);
      signal.removeEventListener('abort', cancel);
    }
  }
}
