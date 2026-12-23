import { useEffect, useRef, useState } from 'react';
import type { FormEvent, KeyboardEvent, ReactNode } from 'react';
import { ANSWER_SECONDS, earlyFinishDecision } from './protocol';
import type { Answers, AnswerSeconds, Category, Player, PreviousReveal, Reveal, RoomState, RuleMode, Rules, Standing } from './protocol';
import { useSongGuessr } from './useSongGuessr';
import { SongSelectionSettings } from './SongSelectionSettings';

type Controller = ReturnType<typeof useSongGuessr>;

const CATEGORIES: Category[] = ['title', 'artist', 'year'];
const CATEGORY_LABELS = {
  title: 'Songtitel',
  artist: 'Interpret / Band',
  year: 'Erscheinungsjahr',
};
const RULE_MODES: RuleMode[] = ['off', 'choice', 'text'];
const RULE_LABELS = { off: 'Aus', choice: 'A/B/C/D', text: 'Eingabe' };
const OPTION_LETTERS = ['A', 'B', 'C', 'D'];
const CHOICE_ARROWS: Partial<Record<string, number>> = { ArrowUp: -1, ArrowLeft: -1, ArrowDown: 1, ArrowRight: 1 };
const TIP_FEEDBACK = { correct: 'Richtig', late: 'Richtig, aber zu spät', wrong: 'Falsch', incomplete: 'Unvollständig' };
const ANSWER_STATUS = {
  pending: 'Änderung ausstehend …',
  saved: 'Gesichert',
  interrupted: 'Übertragung unterbrochen – Änderung unbestätigt',
  rejected: 'Änderung abgelehnt',
};
const PHASE_LABELS = {
  lobby: 'Lobby',
  preload: 'Vorladen',
  countdown: 'Countdown',
  playing: 'Hören & raten',
  expired: 'Zeit abgelaufen',
  reveal: 'Auflösung',
  finale: 'Finale',
};

type DisplayPhase = keyof typeof PHASE_LABELS;

function displayPhase(room: RoomState, controller: Controller): DisplayPhase {
  if (controller.answerSecondsLeft === 0) return 'expired';
  return room.phase === 'countdown' && controller.canGuess ? 'playing' : room.phase;
}

const iconPaths = {
  wave: <path d="M4 10v4m4-8v12m4-16v20m4-16v12m4-8v4" />,
  arrow: <path d="M4 12h15m-6-6 6 6-6 6" />,
  link: <path d="m10 13 4-4m-5 6-1.5 1.5a3.5 3.5 0 0 1-5-5L7 7a3.5 3.5 0 0 1 5 0m3 2 1.5-1.5a3.5 3.5 0 0 1 5 5L17 17a3.5 3.5 0 0 1-5 0" />,
  people: <><circle cx="9" cy="8" r="3" /><path d="M3 20v-1a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v1M16 5a3 3 0 0 1 0 6m5 9v-1a4 4 0 0 0-3-3.9" /></>,
  lock: <><rect x="5" y="11" width="14" height="10" rx="2" /><path d="M8 11V7a4 4 0 0 1 8 0v4m-4 4v2" /></>,
  headphones: <path d="M3 14v-2a9 9 0 1 1 18 0v2M3 14a2 2 0 0 1 2-2h1a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zm13 0a2 2 0 0 1 2-2h1a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2z" />,
  volume: <path d="M3 9v6h4l5 4V5L7 9zm13 .5a3.5 3.5 0 0 1 0 5m2.8-8a7.5 7.5 0 0 1 0 11" />,
  check: <path d="m5 12 4 4L19 6" />,
  note: <><path d="M10 17V5l10-2v12M10 9l10-2" /><ellipse cx="7" cy="17" rx="3" ry="2" /><ellipse cx="17" cy="15" rx="3" ry="2" /></>,
  trophy: <><path d="M8 4h8v6a4 4 0 1 1-8 0zm0 2H4v2a4 4 0 0 0 4 4m8-6h4v2a4 4 0 0 1-4 4m-4 2v5m-4 1h8" /></>,
  external: <path d="M13 5h6v6m0-6-8 8m5 0v5H6V8h5" />,
  alert: <><circle cx="12" cy="12" r="9" /><path d="M12 7v5m0 4h.01" /></>,
  repeat: <path d="m16 3 4 4-4 4m4-4H7a3 3 0 0 0-3 3m4 11-4-4 4-4m-4 4h13a3 3 0 0 0 3-3" />,
  sparkle: <path d="M12 2c1 6 4 9 10 10-6 1-9 4-10 10-1-6-4-9-10-10 6-1 9-4 10-10Z" />,
};

function Icon({ name, size = 20 }: { name: keyof typeof iconPaths; size?: number }) {
  return (
    <svg
      aria-hidden="true"
      focusable="false"
      width={size}
      height={size}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.7"
      strokeLinecap="round"
      strokeLinejoin="round"
    >
      {iconPaths[name]}
    </svg>
  );
}

function RecordArt() {
  return (
    <div className="record-art" aria-hidden="true">
      <span className="sleeve-label">SONGGUESSR<br />PLATTENCLUB</span>
      <div className="record">
        <div className="record-label"><Icon name="wave" size={38} /></div>
      </div>
      <span className="sleeve-spark"><Icon name="sparkle" size={30} /></span>
      <span className="sleeve-number">SG / 001</span>
    </div>
  );
}

function Message({ text, warning = false }: { text: string; warning?: boolean }) {
  return (
    <div className={`message${warning ? ' message--warning' : ''}`} role={warning ? 'alert' : 'status'}>
      <Icon name="alert" />
      <span>{text}</span>
    </div>
  );
}

function ConnectionMessages({ controller }: { controller: Controller }) {
  return (
    <>
      {controller.connectionIssue && (
        <Message warning text="Die Verbindung ist unterbrochen. Wir versuchen, sie wiederherzustellen." />
      )}
      {controller.error && <Message warning text={controller.error} />}
    </>
  );
}

function Landing({ controller }: { controller: Controller }) {
  const [nickname, setNickname] = useState('');
  const [editedCode, setEditedCode] = useState<string | null>(null);
  const [missingCode, setMissingCode] = useState(false);
  const nicknameInput = useRef<HTMLInputElement>(null);
  const codeInput = useRef<HTMLInputElement>(null);
  const code = editedCode ?? controller.inviteCode;
  const hasCode = code.trim().length > 0;
  const disabled = controller.busy || !controller.sessionReady;

  function enter(intent: 'create' | 'join') {
    if (disabled) return;
    if (!nickname.trim()) {
      nicknameInput.current?.setCustomValidity('Gib einen Spitznamen ein.');
      nicknameInput.current?.focus();
      nicknameInput.current?.reportValidity();
      return;
    }
    if (intent === 'create') {
      void controller.create(nickname.trim());
    } else if (hasCode) {
      void controller.join(nickname.trim(), code.trim());
    } else {
      setMissingCode(true);
      codeInput.current?.focus();
    }
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    enter(hasCode ? 'join' : 'create');
  }

  return (
    <>
      <section className="intro" aria-labelledby="intro-title">
        <div>
          <p className="eyebrow eyebrow--line">Das Musikquiz für eure Runde</p>
          <h1 id="intro-title">Kennst du<br /><em>den Song?</em></h1>
          <p className="intro-description">Ihr hört denselben Clip in Schleife und ratet Titel, Interpret oder Jahr. Für jede richtige Kategorie gibt es einen Punkt.</p>
          <div className="intro-tags">
            <span className="tag"><Icon name="people" size={16} /> 2–6 Personen</span>
            <span className="tag"><Icon name="lock" size={15} /> Privater Raum</span>
          </div>
        </div>
        <RecordArt />
      </section>

      <div className="landing-grid">
        <section className="panel entry" aria-labelledby="entry-heading">
          <p className="eyebrow">01 / Einlass</p>
          <h2 id="entry-heading">Rein ins Quiz</h2>
          <p className="muted">
            {controller.inviteCode
              ? 'Du hast eine Einladung. Wähle einen Spitznamen und tritt dem Raum bei.'
              : 'Erstelle einen Raum für deine Runde oder tritt mit einem Raumcode bei.'}
          </p>
          <ConnectionMessages controller={controller} />
          <form onSubmit={submit} className="entry-form" noValidate>
            <div className="entry-fields">
              <div className="field">
                <label htmlFor="nickname">Spitzname</label>
                <input
                  id="nickname"
                  ref={nicknameInput}
                  autoComplete="nickname"
                  placeholder="z. B. Lena"
                  required
                  value={nickname}
                  onChange={(event) => {
                    event.currentTarget.setCustomValidity('');
                    setNickname(event.currentTarget.value);
                  }}
                />
              </div>
              <div className="field">
                <label htmlFor="room-code">Raumcode <small>zum Beitreten</small></label>
                <input
                  id="room-code"
                  className="code-input"
                  ref={codeInput}
                  autoComplete="off"
                  autoCapitalize="characters"
                  spellCheck={false}
                  placeholder="z. B. K7M4QX"
                  maxLength={6}
                  value={code}
                  aria-invalid={missingCode || undefined}
                  aria-describedby={missingCode ? 'room-code-hint' : undefined}
                  onChange={(event) => {
                    setEditedCode(event.currentTarget.value.toUpperCase());
                    setMissingCode(false);
                  }}
                />
              </div>
            </div>
            {missingCode && <p className="field-warning" id="room-code-hint" role="status">Gib einen Raumcode ein, um beizutreten.</p>}
            <div className="entry-actions">
              <button
                className={`button ${hasCode ? 'button--secondary' : 'button--primary'}`}
                type={hasCode ? 'button' : 'submit'}
                onClick={hasCode ? () => enter('create') : undefined}
                disabled={disabled}
              >
                Raum erstellen <Icon name="arrow" size={18} />
              </button>
              <button
                className={`button ${hasCode ? 'button--primary' : 'button--secondary'}`}
                type={hasCode ? 'submit' : 'button'}
                onClick={hasCode ? undefined : () => enter('join')}
                disabled={disabled}
              >
                Beitreten <Icon name="arrow" size={18} />
              </button>
            </div>
            {!controller.sessionReady && !controller.error && (
              <p className="help" role="status">Verbindung wird aufgebaut …</p>
            )}
          </form>
        </section>

        <section className="panel howto" aria-labelledby="howto-heading">
          <p className="eyebrow">02 / Spielprinzip</p>
          <h2 id="howto-heading">So läuft’s</h2>
          <ol className="howto-list">
            <li><span>01</span><div><strong>Ton testen</strong><p>Sind mindestens zwei Personen online und alle Anwesenden bereit, läuft der Starttimer automatisch 15 Sekunden. Der Host kann mit „Jetzt starten“ die Wartezeit überspringen.</p></div></li>
            <li><span>02</span><div><strong>Zeitrunde</strong><p>Bei A/B/C/D zählt die erste Wahl je Kategorie. Freitext bleibt bis zum Ablauf änderbar. Dann gewinnt, wer am längsten durchgehend richtig liegt.</p></div></li>
            <li><span>03</span><div><strong>Eingaberunde</strong><p>Nur eigene Eingaben? Ihr habt beliebig viele Versuche ohne Zeitlimit. Der erste vollständig richtige Tipp gewinnt sofort.</p></div></li>
          </ol>
        </section>
      </div>

      {controller.demo && <p className="demo-note"><Icon name="note" size={17} /> Im Demomodus hörst du eigens erstellte Melodien mit erfundenen Titeln und Namen.</p>}
    </>
  );
}

function inviteUrl(code: string) {
  const url = new URL(window.location.href);
  url.search = '';
  url.hash = '';
  url.searchParams.set('raum', code);
  return url.href;
}

function Invite({ code }: { code: string }) {
  const url = inviteUrl(code);
  const linkField = useRef<HTMLInputElement>(null);
  const [copyStatus, setCopyStatus] = useState('');

  async function copy() {
    try {
      await navigator.clipboard.writeText(url);
      setCopyStatus('Einladungslink kopiert.');
    } catch {
      linkField.current?.focus();
      linkField.current?.select();
      setCopyStatus('Der Link ist markiert. Du kannst ihn manuell kopieren.');
    }
  }

  return (
    <div className="invite">
      <div className="invite-heading"><Icon name="link" size={18} /><label htmlFor="invite-link">Einladungslink</label></div>
      <div className="invite-controls">
        <input id="invite-link" ref={linkField} readOnly value={url} />
        <button className="button button--secondary" type="button" onClick={() => void copy()}>Link kopieren</button>
      </div>
      <p className="help copy-status" role="status">{copyStatus}</p>
    </div>
  );
}

function showOnArrival(element: HTMLElement | null) {
  const active = document.activeElement;
  if (element && (active === document.body || active?.matches(':disabled') || element.parentElement?.contains(active))) {
    element.scrollIntoView({ block: 'nearest' });
  }
}

function Lobby({ room, controller }: { room: RoomState; controller: Controller }) {
  const [ruleWarning, setRuleWarning] = useState(false);
  const host = room.me === room.hostId;
  const me = room.players.find((player) => player.id === room.me);
  const online = room.players.filter((player) => player.online);
  const { lobbySecondsLeft } = controller;

  function changeRules(rules: Rules, answerSeconds?: AnswerSeconds) {
    if (controller.busy) return;
    if (CATEGORIES.every((key) => rules[key] === 'off')) {
      setRuleWarning(true);
      return;
    }
    setRuleWarning(false);
    void controller.updateRules(rules, answerSeconds);
  }

  return (
    <div className="stage-stack">
      <section className="panel stage-panel lobby-hero" aria-labelledby="lobby-heading">
        <p className="eyebrow">Die Lobby</p>
        <h1 id="lobby-heading">Eure Runde, euer Quiz.</h1>
        <p className="muted">Schick den Einladungslink in euren Anruf und wartet hier aufeinander.</p>
        <Invite code={room.code} />
      </section>

      <section className="panel stage-panel" aria-labelledby="rules-heading">
        <p className="eyebrow">Eure Spielregeln</p>
        <h2 id="rules-heading">Was wird geraten?</h2>
        <p className="muted">
          {host ? 'Wähle für jede Kategorie ein Format. Mindestens eine muss aktiv bleiben.' : 'Der Host legt fest, welche Kategorien und Formate ihr spielt.'}
        </p>
        {host ? (
          <div className="rules">
            {CATEGORIES.map((category) => (
              <fieldset key={category} className="rule-row" aria-labelledby={`rule-heading-${category}`} aria-disabled={controller.busy || undefined}>
                <span className="rule-name" id={`rule-heading-${category}`}>{CATEGORY_LABELS[category]}</span>
                <div className="segments">
                  {RULE_MODES.map((mode) => (
                    <label className="radio-tile" key={mode}>
                      <input
                        type="radio"
                        name={`rule-${category}`}
                        value={mode}
                        checked={room.rules[category] === mode}
                        onChange={() => changeRules({ ...room.rules, [category]: mode })}
                      />
                      <span className="segment-surface">{RULE_LABELS[mode]}</span>
                    </label>
                  ))}
                </div>
              </fieldset>
            ))}
            {room.answerSeconds !== null && (
              <fieldset className="rule-row" aria-labelledby="answer-time" aria-disabled={controller.busy || undefined}>
                <span className="rule-name" id="answer-time">Antwortzeit</span>
                <div className="segments">
                  {ANSWER_SECONDS.map((seconds) => (
                    <label className="radio-tile" key={seconds}>
                      <input
                        type="radio"
                        name="answer-seconds"
                        value={seconds}
                        aria-label={`${seconds} Sekunden`}
                        checked={room.answerSeconds === seconds}
                        onChange={() => changeRules(room.rules, seconds)}
                      />
                      <span className="segment-surface">{seconds} s</span>
                    </label>
                  ))}
                </div>
              </fieldset>
            )}
            {ruleWarning && <p className="field-warning" role="status">Mindestens eine Kategorie muss aktiv bleiben.</p>}
          </div>
        ) : (
          <dl className="rules">
            {CATEGORIES.map((category) => (
              <div className="rule-row" key={category}>
                <dt className="rule-name">{CATEGORY_LABELS[category]}</dt>
                <dd><span className={`tag${room.rules[category] === 'off' ? '' : ' tag--active'}`}>{RULE_LABELS[room.rules[category]]}</span></dd>
              </div>
            ))}
          </dl>
        )}
        <p className="rule-summary" role="status">
          {room.answerSeconds === null ? 'Eingaberunde ohne Zeitlimit' : `Zeitrunde · ${room.answerSeconds} Sekunden Antwortzeit`}
        </p>

        <SongSelectionSettings selection={room.songSelection} options={room.songSelectionOptions}
          busy={controller.busy} onSave={controller.updateSongSelection} />

        <div className="ready-actions">
          <div className="action-group">
            <button type="button" className={`button ${me?.consented ? 'button--secondary' : 'button--primary'}`}
              disabled={room.catalogBlocked && !me?.consented} aria-disabled={controller.busy || undefined}
              onClick={() => { if (!controller.busy) void controller.toggleReady(); }}>
              <Icon name={me?.consented ? 'check' : 'headphones'} size={18} />
              {me?.consented ? 'Nicht mehr bereit' : 'Ton testen & bereit'}
            </button>
            <p className="help">{room.catalogBlocked ? 'Nach der Korrektur bestätigen alle erneut ihre Bereitschaft.'
              : !me?.consented ? 'Ein kurzer Testton startet.' : me.ready ? 'Du bist bereit.'
              : 'Du hast zugesagt. Aktiviere den Ton in allen Spielfenstern.'}</p>
            <AudioMessage room={room} controller={controller} />
          </div>
          {room.catalogBlocked && host && (
            <button type="button" className="button button--primary" onClick={() => void controller.retryCatalog()} disabled={controller.busy}>
              <Icon name="repeat" size={18} /> Katalog erneut prüfen
            </button>
          )}
          {lobbySecondsLeft !== null ? (
            <div className="action-group action-group--start" ref={showOnArrival}>
              <strong className="lobby-timer" role="timer" aria-label="Sekunden bis zum Spielstart">
                {lobbySecondsLeft > 0 ? `Spielstart in ${lobbySecondsLeft} s` : 'Start wird geprüft …'}
              </strong>
              <p className="help" role="status">{online.length < room.players.length
                ? 'Wer offline ist, kann später einsteigen.' : 'Alle sind bereit. Gleich laden wir den ersten Clip.'}</p>
              {host && !room.catalogBlocked && (
                <button type="button" className="button button--primary" onClick={() => void controller.startGame(room)} disabled={controller.busy}>
                  Jetzt starten <Icon name="arrow" size={18} />
                </button>
              )}
            </div>
          ) : !room.catalogBlocked && (
            <p className="help">{online.length < 2 ? 'Für den Start müssen mindestens zwei Personen online sein.'
              : 'Sobald alle Anwesenden bereit sind, läuft der Starttimer 15 Sekunden. Der Host kann die Wartezeit überspringen.'}</p>
          )}
        </div>
      </section>
    </div>
  );
}

function rankPlayers<T extends Standing>(players: T[]) {
  let rank = 0;
  let previousScore: number | undefined;
  return [...players].sort((a, b) => b.score - a.score).map((player, index) => {
    if (player.score !== previousScore) rank = index + 1;
    previousScore = player.score;
    return { player, rank };
  });
}

const CLIP_STATUS = { waiting: 'Clip lädt', ready: 'Clip geladen', error: 'Clip-Fehler' };

function SeatRelease({ player, serverTime, controller }: { player: Player; serverTime: number; controller: Controller }) {
  const dialog = useRef<HTMLDialogElement>(null);
  const offlineAt = useRef(serverTime);
  const heading = `release-${player.id}`;

  function ask() {
    // Keep the snapshot the host saw, even as status polls continue behind the dialog.
    offlineAt.current = serverTime;
    dialog.current?.showModal();
  }

  function confirm() {
    dialog.current?.close();
    void controller.removePlayer(player.id, offlineAt.current);
  }

  return (
    <>
      <button type="button" className="button button--secondary seat-release" aria-haspopup="dialog"
        aria-label={`Platz freigeben: ${player.nickname}`} onClick={ask} disabled={controller.busy}>
        Platz freigeben
      </button>
      <dialog className="panel stage-panel confirmation" ref={dialog} aria-labelledby={heading} aria-describedby={`${heading}-hint`}>
        <h2 id={heading}>Platz von {player.nickname} freigeben?</h2>
        <p className="muted" id={`${heading}-hint`}>Auch der Spitzname wird frei. {player.nickname} muss dem Raum erneut beitreten.</p>
        <div className="phase-actions">
          <button type="button" className="button button--secondary" onClick={() => dialog.current?.close()}>Abbrechen</button>
          <button type="button" className="button button--warning" onClick={confirm} disabled={controller.busy}>Ja, Platz freigeben</button>
        </div>
      </dialog>
    </>
  );
}

function People({ room, controller }: { room: RoomState; controller: Controller }) {
  const rows = room.phase === 'lobby'
    ? room.players
    : rankPlayers(room.players).map(({ player }) => player);
  const canFreeSeats = room.phase === 'lobby' && room.me === room.hostId;

  return (
    <section className="panel side-panel" aria-labelledby="people-heading">
      <div className="side-heading">
        <div>
          <p className="eyebrow">Im Raum</p>
          <h2 id="people-heading">{room.phase === 'lobby' ? 'Mitspielende' : 'Zwischenstand'}</h2>
        </div>
        <span className="tag count-tag" aria-label={`${rows.length} von 6 Plätzen belegt`}>{rows.length} / 6</span>
      </div>
      <ul className="people-list">
        {rows.map((player) => (
          <li key={player.id} className="person">
            <span className="avatar" aria-hidden="true">{Array.from(player.nickname.trim())[0]}</span>
            <div className="person-details">
              <div className="person-identity">
                <strong>{player.nickname}</strong>
                {player.id === room.me && <span className="person-tag">Du</span>}
                {player.id === room.hostId && <span className="person-tag person-tag--host">Host</span>}
              </div>
              <div className="person-status">
                <span className={`presence${player.online ? ' presence--online' : ''}`}>{player.online ? 'Online' : 'Offline'}</span>
                {player.onlineWindows > 1 && <span>{player.onlineWindows} Spielfenster</span>}
                {room.phase === 'lobby' && <span>{player.ready ? 'Bereit' : 'Nicht bereit'}</span>}
                {player.online && !player.audioEnabled && (room.phase === 'preload' || (room.phase === 'lobby' && player.consented)) && (
                  <span>Ton fehlt</span>
                )}
                {player.online && room.phase === 'preload' && (
                  <span className={player.clipStatus === 'error' ? 'clip-error' : ''}>{CLIP_STATUS[player.clipStatus]}</span>
                )}
              </div>
              {canFreeSeats && !player.online && player.id !== room.me && player.id !== room.founderId && (
                <SeatRelease player={player} serverTime={room.serverTime} controller={controller} />
              )}
            </div>
            <span className="score"><strong>{player.score}</strong> Pkt.</span>
          </li>
        ))}
      </ul>
    </section>
  );
}

function Volume({ controller }: { controller: Controller }) {
  const percent = Math.round(controller.volume * 100);
  return (
    <section className="panel side-panel audio-panel" aria-labelledby="audio-heading">
      <div className="side-heading">
        <div>
          <p className="eyebrow">Nur für dich</p>
          <h2 id="audio-heading">Dein Ton</h2>
        </div>
        <span className="side-icon"><Icon name="volume" /></span>
      </div>
      <div className="volume-label">
        <label htmlFor="volume">Lautstärke</label><span aria-hidden="true">{percent} %</span>
      </div>
      <input id="volume" type="range" min="0" max="1" step="0.01" value={controller.volume} aria-valuetext={`${percent} Prozent`} onChange={(event) => controller.setVolume(event.currentTarget.valueAsNumber)} />
    </section>
  );
}

function AudioMessage({ room, controller }: { room: RoomState; controller: Controller }) {
  const activeRound = room.phase === 'preload' || room.phase === 'countdown' || room.phase === 'playing';
  if (!controller.audioIssue && (controller.audioEnabled || !activeRound)) return null;
  const failedPreload = room.phase === 'preload' && controller.windowClipStatus === 'error';
  return (
    <div className="message message--warning message--action" ref={showOnArrival}>
      <Icon name="headphones" />
      <p role="status" id="audio-issue">{controller.audioIssue ?? 'Der Ton ist auf diesem Gerät noch nicht aktiv.'}</p>
      <div className="audio-actions">
        {(!failedPreload || !controller.audioEnabled) && (
          <button type="button" className="button button--warning" aria-describedby="audio-issue"
            onClick={() => void controller.enableAudio()} disabled={controller.busy}>
            Ton aktivieren
          </button>
        )}
        {activeRound && controller.audioIssue && !failedPreload && (controller.audioEnabled || controller.windowClipStatus === 'error') && (
          <button type="button" className="button button--secondary" onClick={() => void controller.retryClip()} disabled={controller.busy}>
            Clip erneut laden
          </button>
        )}
      </div>
    </div>
  );
}

function EarlyFinish({ room, controller }: { room: RoomState; controller: Controller }) {
  const dialog = useRef<HTMLDialogElement>(null);
  const disabled = controller.busy || controller.guessing || controller.connectionIssue;
  const decision = earlyFinishDecision(room);
  if (!decision || !room.round) return null;
  const toLobby = decision.earlyFinishTarget === 'lobby';

  function confirm() {
    dialog.current?.close();
    void controller.finishEarly();
  }

  return (
    <>
      <div className="message message--action">
        <Icon name="people" />
        <p role="status">
          {room.round.earlyFinishAsHost ? 'Niemand ist spielbereit.' : 'Nur du bist spielbereit.'}{' '}
          Du kannst weiter warten oder {toLobby ? 'in die Lobby zurückkehren' : 'ins Finale wechseln'}.
        </p>
        <button type="button" className="button button--secondary" aria-haspopup="dialog"
          onClick={() => dialog.current?.showModal()} disabled={disabled}>Partie vorzeitig beenden</button>
      </div>
      <dialog key={room.round.earlyFinishTarget} className="panel stage-panel confirmation" ref={dialog}
        aria-labelledby="finish-heading" aria-describedby="finish-hint">
        <h2 id="finish-heading">{toLobby ? 'Zurück zur Lobby?' : 'Jetzt ins Finale?'}</h2>
        <p className="muted" id="finish-hint">
          {room.phase !== 'reveal' && 'Diese Runde entfällt ohne Wertung. '}
          {toLobby ? 'Alle müssen ihre Bereitschaft erneut bestätigen.' : 'Alle behalten ihre bisherigen Punkte.'}
        </p>
        <div className="phase-actions">
          <button type="button" className="button button--secondary" onClick={() => dialog.current?.close()}>Weiter warten</button>
          <button type="button" className="button button--warning" onClick={confirm} disabled={disabled}>
            {toLobby ? 'Zurück zur Lobby' : 'Zum Finale'}
          </button>
        </div>
      </dialog>
    </>
  );
}

function Preload({ room, controller }: { room: RoomState; controller: Controller }) {
  const [keepWaiting, setKeepWaiting] = useState(false);
  const online = room.players.filter((player) => player.online);
  const loaded = online.filter((player) => player.clipStatus === 'ready').length;
  const waiting = online.filter(player => !player.audioEnabled || player.clipStatus !== 'ready');
  const enoughReady = online.length - waiting.length >= 2;
  const decisionAt = room.round?.preloadDecisionAt;
  const canStart = enoughReady && decisionAt != null && room.serverTime >= decisionAt;
  const hasError = online.some((player) => player.clipStatus === 'error');
  const me = room.players.find((player) => player.id === room.me);
  const otherWindowFailed = me?.clipStatus === 'error' && me.onlineWindows > 1 && controller.windowClipStatus === 'ready';
  let hint = 'Ihr startet gemeinsam, sobald in allen Spielfenstern der Clip geladen und der Ton aktiv ist.';
  if (!enoughReady) {
    hint = 'Für den Countdown müssen mindestens zwei Personen spielbereit sein.';
  } else if (canStart) {
    hint = 'Der Host kann jetzt den Countdown starten. Wer noch fehlt, kann später einsteigen.';
  } else if (hasError && room.round?.isReplacement) {
    hint = 'Nach 15 Sekunden kann der Host mit den Spielbereiten starten oder weiter warten.';
  }
  return (
    <section className="panel stage-panel phase-panel" aria-labelledby="preload-heading">
      <span className="phase-icon"><Icon name="note" size={32} /></span>
      <p className="eyebrow">Clip wird vorgeladen</p>
      <h1 id="preload-heading">{enoughReady ? 'Gleich kommt Musik.' : 'Wir warten noch.'}</h1>
      <p className="muted">{hint}</p>
      <div className="load-status" role="status">
        <p>Clip geladen: {loaded} von {online.length}</p>
        {waiting.length > 0 && <p className="help">Noch nicht spielbereit: {new Intl.ListFormat('de').format(waiting.map(player => player.nickname))}</p>}
      </div>
      {hasError && (
        <p className="field-warning" role="status">
          {room.round?.isReplacement
            ? 'Auch der Ersatzclip konnte nicht überall geladen werden. In dieser Runde ist kein weiterer Austausch möglich.'
            : 'Der Clip konnte nicht überall geladen werden.'}
          {otherWindowFailed
            ? ' Lade ihn im anderen Spielfenster erneut oder schließe das Fenster.'
            : ' Betroffene können den Clip erneut laden.'}
        </p>
      )}
      <div className="phase-actions">
        {canStart && room.me === room.hostId && (
          <>
            {keepWaiting ? <p className="help" role="status">Ihr wartet weiter.</p> : (
              <button type="button" className="button button--secondary" onClick={() => setKeepWaiting(true)} disabled={controller.busy}>
                Weiter warten
              </button>
            )}
            <button type="button" className="button button--primary" onClick={() => void controller.startCountdown()} disabled={controller.busy}>
              Countdown starten <Icon name="arrow" size={18} />
            </button>
          </>
        )}
        {controller.windowClipStatus === 'error' && (
          <button type="button" className="button button--primary" onClick={() => void controller.retryClip()} disabled={controller.busy}>
            <Icon name="repeat" size={18} /> Clip erneut laden
          </button>
        )}
        {room.me === room.hostId && room.round?.canReplaceClip && (
          <button type="button" className="button button--secondary" onClick={() => void controller.replaceClip()} disabled={controller.busy}>
            Clip ersetzen <Icon name="arrow" size={18} />
          </button>
        )}
      </div>
    </section>
  );
}

function Countdown({ seconds }: { seconds: number | null }) {
  return (
    <section className="panel stage-panel phase-panel countdown" aria-labelledby="countdown-heading" ref={showOnArrival}>
      <div>
        <p className="eyebrow">Gemeinsamer Start</p>
        <h1 id="countdown-heading">Kopfhörer auf.</h1>
        <p className="muted">Mit dem ersten Ton öffnen sich die Tippfelder.</p>
      </div>
      <div className="countdown-dial" role="timer" aria-label="Sekunden bis zum Rundenstart">
        <strong>{seconds ?? '–'}</strong>
        <span>Sek.</span>
      </div>
    </section>
  );
}

function TipDock({ controller, timed }: { controller: Controller; timed: boolean }) {
  const { canGuess: open, guessing, guessFeedback: feedback } = controller;
  const dockRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const dock = dockRef.current;
    const form = dock?.closest('form');
    const viewport = window.visualViewport;
    if (!dock || !form || !viewport) return;
    let frame = 0;

    const syncViewport = () => {
      // Some mobile browsers pan and resize only the visual viewport for the keyboard.
      const visibleBottom = viewport.offsetTop + viewport.height;
      dock.style.setProperty('--visual-bottom', `${Math.max(0, window.innerHeight - visibleBottom)}px`);
      dock.style.setProperty('--visual-left', `${Math.max(0, viewport.offsetLeft)}px`);
      dock.style.setProperty('--visual-right', `${Math.max(0, document.documentElement.clientWidth - viewport.offsetLeft - viewport.width)}px`);

      const field = document.activeElement;
      if (!field || !form.contains(field) || dock.contains(field) || field.matches(':disabled')
        || viewport.scale !== 1 || getComputedStyle(dock).position !== 'fixed') return;
      const top = viewport.offsetTop + 10;
      const bottom = visibleBottom - dock.offsetHeight - 10;
      // Keep the whole tile or labelled field in view when there is room for it.
      let bounds = (field.closest('label, .field') ?? field).getBoundingClientRect();
      if (bounds.height > bottom - top) bounds = field.getBoundingClientRect();
      if (bounds.bottom > bottom) window.scrollBy(0, Math.ceil(bounds.bottom - bottom));
      else if (bounds.top < top) window.scrollBy(0, Math.floor(bounds.top - top));
    };

    function scheduleSync() {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(syncViewport);
    }

    syncViewport();
    // Feedback can add a line without changing the size of the keyboard.
    const dockResize = new ResizeObserver(scheduleSync);
    dockResize.observe(dock);
    form.addEventListener('focusin', scheduleSync);
    viewport.addEventListener('resize', scheduleSync);
    viewport.addEventListener('scroll', scheduleSync);
    window.addEventListener('resize', scheduleSync);
    return () => {
      dockResize.disconnect();
      form.removeEventListener('focusin', scheduleSync);
      viewport.removeEventListener('resize', scheduleSync);
      viewport.removeEventListener('scroll', scheduleSync);
      window.removeEventListener('resize', scheduleSync);
      cancelAnimationFrame(frame);
    };
  }, []);

  if (timed) {
    const status = controller.answerStatus;
    return (
      <div className="tip-dock" ref={dockRef}>
        <strong className="answer-clock" role="timer" aria-label="Verbleibende Antwortzeit">
          Noch {controller.answerSecondsLeft ?? '–'} s
        </strong>
        <p className="answer-status" role="status">
          {status === 'pending' && <span className="spinner" aria-hidden="true" />}
          {status === 'saved' && <Icon name="check" size={18} />}
          {(status === 'interrupted' || status === 'rejected') && <Icon name="alert" size={18} />}
          {status ? ANSWER_STATUS[status] : 'Automatische Abgabe'}
        </p>
      </div>
    );
  }

  return (
    <div className="tip-dock" ref={dockRef}>
      <div className="tip-dock-copy">
        <p className="tip-caption">{open ? 'Ein Tipp für alle aktiven Kategorien.' : 'Tipps sind noch nicht möglich.'}</p>
        <p className="guess-feedback" role="status">{feedback && <><Icon name="alert" size={17} />{feedback}</>}</p>
      </div>
      <button className="button button--primary tip-button" type="submit" disabled={!open} aria-disabled={guessing || undefined} aria-busy={guessing || undefined}>
        Tipp abgeben {guessing ? <span className="spinner" aria-hidden="true" /> : <Icon name="arrow" size={19} />}
      </button>
    </div>
  );
}

function answerLabel(room: RoomState, category: Category) {
  const value = room.round?.myAnswers?.[category];
  return room.rules[category] === 'text'
    ? value?.trim() || 'Keine Eingabe'
    : room.round?.options[category]?.find(option => option.id === value)?.label ?? 'Keine Auswahl';
}

function LastConfirmedAnswers({ room, categories }: { room: RoomState; categories: Category[] }) {
  if (!room.round?.myAnswers) return <p className="personal-tip">Noch keine Antwort bestätigt.</p>;
  const labels = categories.map(category => answerLabel(room, category));
  return <p className="personal-tip">Zuletzt bestätigt: <strong>{labels.join(' · ')}</strong></p>;
}

function focusChoice(event: KeyboardEvent<HTMLInputElement>, index: number) {
  const step = CHOICE_ARROWS[event.key];
  if (!step || event.altKey || event.ctrlKey || event.metaKey) return;
  // Native arrows would commit a choice before the player could reach the next option.
  event.preventDefault();
  const { form, name } = event.currentTarget;
  const options = form?.elements.namedItem(name);
  if (!(options instanceof RadioNodeList)) return;
  const next = options[(index + step + options.length) % options.length];
  if (next instanceof HTMLInputElement) next.focus();
}

type GameProps = { room: RoomState; controller: Controller; phase: DisplayPhase };

function RoundDeck({ room, controller, phase }: GameProps) {
  const [draft, setDraft] = useState<Answers>({});
  const timed = room.round?.answerEndsAt != null;
  const answers = timed ? controller.pendingAnswers ?? room.round?.myAnswers ?? {} : draft;
  const categories = CATEGORIES.filter((category) => room.rules[category] !== 'off');
  const hasText = categories.some(category => room.rules[category] === 'text');
  const open = phase === 'playing' && controller.canGuess;
  if (phase === 'preload') return <Preload room={room} controller={controller} />;
  if (phase === 'countdown') return <Countdown seconds={controller.countdownSeconds} />;

  function change(category: Category, value: string) {
    if (!open) return;
    if (timed && room.round) {
      void controller.changeAnswer(room.round.id, category, value);
    } else {
      if ((draft[category] ?? '') !== value) controller.entryEdited();
      setDraft(previous => ({ ...previous, [category]: value }));
    }
  }

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (timed || !open) return;
    const submitted: Answers = {};
    for (const category of categories) submitted[category] = answers[category] ?? '';
    void controller.guess(submitted);
  }

  return (
    <div className="stage-stack">
      <section className="panel stage-panel playing-banner" aria-labelledby="playing-heading">
        {phase === 'expired' ? (
          <div>
            <h1 id="playing-heading">Antwortzeit abgelaufen</h1>
            <p className="muted">Die Auflösung folgt …</p>
          </div>
        ) : (
          <div>
            <p className="eyebrow"><Icon name="repeat" size={17} /> {open ? 'Clip läuft in Schleife' : 'Audio wird vorbereitet'}</p>
            <h1 id="playing-heading">Hören &amp; raten</h1>
            <p className="muted">{timed ? (
              <>Bei A/B/C/D ist die erste Wahl je Kategorie verbindlich.{hasText && ' Freitext kannst du bis zum Ablauf ändern.'}</>
            ) : 'Die Runde endet beim ersten vollständig richtigen Tipp.'}</p>
          </div>
        )}
        <div className="bars" aria-hidden="true"><i /><i /><i /><i /><i /><i /><i /></div>
      </section>

      <form className="panel stage-panel guess-form" onSubmit={submit} noValidate aria-label="Dein Tipp">
        {timed && <p className="sr-only" id="choice-keyboard-hint">Mit den Pfeiltasten durch die Optionen gehen und mit der Leertaste wählen.</p>}
        <div className="answers">
          {categories.map((category) => {
            if (room.rules[category] === 'choice') {
              const confirmed = room.round?.myAnswers?.[category];
              const selected = confirmed || answers[category];
              const statusId = selected ? `answer-${category}-status` : undefined;
              return (
                <fieldset key={category} className="answer-group" disabled={!open} aria-describedby={statusId ?? 'choice-keyboard-hint'}>
                  <legend>{CATEGORY_LABELS[category]}</legend>
                  <div className="choice-grid">
                    {room.round?.options[category]?.map((option, index) => {
                      // Keep the locked selection itself focusable for keyboard navigation.
                      const checked = selected === option.id;
                      return (
                        <label key={option.id} className="radio-tile">
                          <input type="radio" name={`answer-${category}`} value={option.id} checked={checked}
                            disabled={!!selected && !checked} aria-disabled={checked || undefined}
                            onKeyDown={checked ? undefined : event => focusChoice(event, index)} onChange={() => change(category, option.id)} />
                          <span className="choice-surface">
                            <span className="choice-letter">{OPTION_LETTERS[index]}</span>
                            <span className="choice-label">{option.label}</span>
                            <span className="choice-mark" aria-hidden="true" />
                          </span>
                        </label>
                      );
                    })}
                  </div>
                  {selected && <p className="choice-status" id={statusId}>{confirmed ? 'Auswahl gesichert' : 'Auswahl noch nicht bestätigt'}</p>}
                </fieldset>
              );
            }
            return (
              <div key={category} className="field answer-text">
                <label htmlFor={`answer-${category}`}>{CATEGORY_LABELS[category]}</label>
                <input
                  id={`answer-${category}`}
                  name={category}
                  type="text"
                  inputMode={category === 'year' ? 'numeric' : 'text'}
                  maxLength={category === 'year' ? 4 : undefined}
                  placeholder={category === 'year' ? 'JJJJ' : category === 'title' ? 'Titel eingeben' : 'Interpret oder Band eingeben'}
                  autoComplete="off"
                  autoCorrect="off"
                  spellCheck={false}
                  enterKeyHint={timed ? 'done' : 'send'}
                  disabled={!open}
                  value={answers[category] ?? ''}
                  onChange={(event) => {
                    const raw = event.currentTarget.value;
                    const value = category === 'year' ? raw.replace(/[^0-9]/g, '').slice(0, 4) : raw;
                    change(category, value);
                  }}
                />
              </div>
            );
          })}
        </div>
        {controller.pendingAnswers && <LastConfirmedAnswers room={room} categories={categories} />}
        <TipDock controller={controller} timed={timed} />
      </form>
    </div>
  );
}

function roundPointsLabel(points: number) {
  return `${points > 0 ? '+' : ''}${points} ${points === 1 ? 'Punkt' : 'Punkte'}`;
}

function PersonalTip({ room }: { room: RoomState }) {
  const { round } = room;
  if (!round?.myFeedback) return null;
  const hit = round.myFeedback === 'correct' || round.myFeedback === 'late';
  const correct = round.myCorrectCategories;
  return (
    <div className="personal-tip" role="group" aria-labelledby="personal-tip-heading">
      <p className="eyebrow" id="personal-tip-heading">Nur für dich</p>
      <p>Dein Tipp: <strong><Icon name={hit ? 'check' : 'alert'} size={17} /> {TIP_FEEDBACK[round.myFeedback]}</strong></p>
      {correct && <p>Deine Punkte: <strong>{roundPointsLabel(correct.length)}</strong></p>}
      {CATEGORIES.filter(category => room.rules[category] !== 'off').map(category => (
        <p key={category}>
          {CATEGORY_LABELS[category]}: <strong>{answerLabel(room, category)}</strong>
          {correct && <> · {roundPointsLabel(correct.includes(category) ? 1 : 0)}</>}
        </p>
      ))}
    </div>
  );
}

function RoundAwards({ reveal }: { reveal: Reveal }) {
  if (!reveal.awards) return <p className="winner-line">{roundPointsLabel(reveal.points)}</p>;

  return (
    <div className="round-awards">
      <p className="eyebrow" id="round-awards-heading">Punkte dieser Runde</p>
      <ul aria-labelledby="round-awards-heading">
        {reveal.awards.map(({ id, nickname, points }) => (
          <li key={id}><strong>{nickname}</strong>{' '}<span>{roundPointsLabel(points)}</span></li>
        ))}
      </ul>
    </div>
  );
}

function Solution({ reveal, children }: { reveal: Reveal; children?: ReactNode }) {
  return (
    <>
      <dl className="solution">
        <div className="solution-title"><dt>Songtitel</dt><dd>{reveal.title}</dd></div>
        <div><dt>Interpret / Band</dt><dd>{reveal.artist}</dd></div>
        <div><dt>Erscheinungsjahr</dt><dd>{reveal.releaseYear}</dd></div>
      </dl>
      <div className="result-actions">
        {reveal.youtubeUrl && (
          <a className="button button--secondary" href={reveal.youtubeUrl} target="_blank" rel="noopener noreferrer">
            Auf YouTube ansehen <Icon name="external" size={17} /><span className="sr-only"> (neuer Tab)</span>
          </a>
        )}
        {children}
      </div>
    </>
  );
}

function PreviousRevealPanel({ reveal }: { reveal: PreviousReveal }) {
  return (
    <details className="panel stage-panel previous-result" aria-label="Letzte Auflösung">
      <summary>Letzte Auflösung · Runde {reveal.roundNumber}</summary>
      <p className="winner-line">
        {reveal.winnerNickname ? <><strong>{reveal.winnerNickname}</strong> gewinnt die Runde.</> : 'Kein Treffer.'}
      </p>
      <RoundAwards reveal={reveal} />
      <Solution reveal={reveal} />
    </details>
  );
}

function RevealPanel({ reveal, room, controller }: { reveal: Reveal; room: RoomState; controller: Controller }) {
  const { winnerNickname } = reveal;
  const lastRound = (room.round?.number ?? 0) >= room.totalRounds;
  return (
    <section className="panel stage-panel result-panel" aria-labelledby="reveal-heading">
      <div className="result-top" ref={showOnArrival}>
        <span className="phase-icon"><Icon name={winnerNickname ? 'trophy' : 'note'} size={29} /></span>
        <div>
          <p className="eyebrow">Auflösung</p>
          <h1 id="reveal-heading">{winnerNickname ? 'Treffer!' : 'Kein Treffer'}</h1>
          {winnerNickname && <p className="winner-line"><strong>{winnerNickname}</strong> gewinnt die Runde.</p>}
        </div>
      </div>
      <RoundAwards reveal={reveal} />
      <PersonalTip room={room} />
      <Solution reveal={reveal}>
        {room.me === room.hostId ? (
          <button className="button button--primary" type="button" onClick={() => void controller.advance()} disabled={controller.busy || controller.advanceSeconds !== 0}>
            {lastRound ? 'Zum Finale' : 'Nächste Runde'} <Icon name="arrow" size={18} />
          </button>
        ) : <p className="help">{lastRound ? 'Der Host öffnet das Finale.' : 'Der Host startet die nächste Runde.'}</p>}
        {room.me === room.hostId && (controller.advanceSeconds ?? 0) > 0 && (
          <p className="help" role="timer">Weiter in {controller.advanceSeconds} s</p>
        )}
      </Solution>
    </section>
  );
}

function FinalStandings({ players, me, previous = false }: { players: Standing[]; me: string; previous?: boolean }) {
  const ranked = rankPlayers(players);
  const winners = ranked.filter(({ player, rank }) => rank === 1 && player.score > 0).map(({ player }) => player.nickname);
  const Heading = previous ? 'h2' : 'h1';
  return (
    <>
      <div className="result-top">
        <span className="phase-icon"><Icon name={winners.length ? 'trophy' : 'note'} size={29} /></span>
        <div>
          {!previous && <p className="eyebrow">Finale</p>}
          <Heading id="finale-heading">{winners.length > 1 ? 'Geteilter Sieg' : winners.length === 1 ? 'Sieg!' : 'Kein Sieg'}</Heading>
          {winners.length > 0 && (
            <p className="winner-line"><strong>{new Intl.ListFormat('de').format(winners)}</strong> {winners.length === 1 ? 'gewinnt' : 'gewinnen'} die Partie.</p>
          )}
        </div>
      </div>
      {!previous && <h2 className="rank-heading">Rangliste</h2>}
      <ol className="rank-list">
        {ranked.map(({ player, rank }) => (
          <li key={player.id} className={rank === 1 && player.score > 0 ? 'rank-winner' : undefined}>
            <span className="rank-number"><span className="sr-only">Platz </span>{rank}</span>
            <strong>{player.nickname} {player.id === me && <span className="person-tag">Du</span>}</strong>
            <span className="score"><strong>{player.score}</strong> Pkt.</span>
          </li>
        ))}
      </ol>
    </>
  );
}

function Finale({ room, controller }: { room: RoomState; controller: Controller }) {
  const isHost = room.me === room.hostId;
  return (
    <section className="panel stage-panel result-panel" aria-labelledby="finale-heading">
      <FinalStandings players={room.players} me={room.me} />
      <div className="result-actions">
        {isHost && (
          <button className="button button--primary" type="button" onClick={() => void controller.rematch()}
            disabled={controller.busy || controller.advanceSeconds !== 0}>
            <Icon name="repeat" size={18} /> Revanche
          </button>
        )}
        {(controller.advanceSeconds ?? 0) > 0 ? (
          <p className="help" role="timer">Revanche in {controller.advanceSeconds} s möglich.</p>
        ) : !isHost && <p className="help">Der Host kann eine Revanche im selben Raum starten.</p>}
      </div>
    </section>
  );
}

function Game({ room, controller, phase }: GameProps) {
  const phaseLabel = PHASE_LABELS[phase];
  const reveal = room.round?.reveal;
  const outcome = reveal?.winnerNickname ? `${reveal.winnerNickname} gewinnt die Runde.` : 'Kein Treffer.';
  return (
    <>
      <div className="room-header">
        <div className="room-id">
          <Icon name="lock" size={17} /><span>Raum</span> <strong>{room.code}</strong>
        </div>
        <div className="phase-tags">
          {room.round && <span className="round-number">Runde {room.round.number} <span>/ {room.totalRounds}</span></span>}
          <span className={`tag phase-tag phase-tag--${phase}`}>{phaseLabel}</span>
        </div>
      </div>
      <p className="sr-only" role="status">
        {phase === 'reveal' && reveal ? `${outcome} Die Auflösung ist da.` : phaseLabel}
      </p>
      <div className="room-messages">
        <ConnectionMessages controller={controller} />
        {room.notice && room.notice !== controller.error && <Message warning={room.catalogBlocked} text={room.notice} />}
        {phase !== 'lobby' && phase !== 'expired' && <AudioMessage room={room} controller={controller} />}
        <EarlyFinish key={room.round?.id} room={room} controller={controller} />
      </div>
      <div className="room-grid">
        <div className="stage">
          {phase === 'lobby' ? <Lobby room={room} controller={controller} />
            : phase === 'finale' ? <Finale room={room} controller={controller} />
              : phase === 'reveal' ? (
                reveal ? <RevealPanel reveal={reveal} room={room} controller={controller} />
                  : <section className="panel stage-panel"><h1>Auflösung</h1><p className="muted">Die Rundendaten werden geladen.</p></section>
              ) : <RoundDeck key={room.round?.id} room={room} controller={controller} phase={phase} />}
          {phase === 'lobby' && room.previousStandings && (
            <details className="panel stage-panel previous-result" aria-label="Rangliste der letzten Partie">
              <summary>Rangliste der letzten Partie</summary>
              <FinalStandings players={room.previousStandings} me={room.me} previous />
            </details>
          )}
          {phase !== 'reveal' && room.previousReveal && (
            <PreviousRevealPanel key={room.previousReveal.roundId} reveal={room.previousReveal} />
          )}
        </div>
        <aside className="rail" aria-label="Raumübersicht">
          {phase !== 'finale' && <People room={room} controller={controller} />}
          <Volume controller={controller} />
          {controller.demo && <p className="demo-note"><Icon name="note" size={17} /> Demo mit eigens erstellten Melodien und erfundenen Songdaten.</p>}
        </aside>
      </div>
    </>
  );
}

export default function App() {
  const controller = useSongGuessr();
  const { room, demo } = controller;
  const phase = room && displayPhase(room, controller);
  const hasTipDock = phase === 'playing' || phase === 'expired';

  return (
    <div className={`app${hasTipDock ? ' app--tip-dock' : ''}`}>
      <a className="skip-link" href="#inhalt">Zum Inhalt</a>
      <header className="site-header">
        <div className="shell header-inner">
          <a className="wordmark" href="./" aria-label="songguessr. – Startseite">
            <span className="brand-icon"><Icon name="wave" size={21} /></span>
            <span>songguessr<span className="wordmark-dot">.</span></span>
          </a>
          <div className="header-tags">
            <span className="header-description">Privates Musikquiz</span>
            {demo && <span className="tag demo-tag">Demomodus</span>}
          </div>
        </div>
      </header>
      <main id="inhalt" tabIndex={-1} className={`shell ${room ? 'room-page' : 'landing-page'}`}>
        {room && phase ? <Game key={room.code} room={room} controller={controller} phase={phase} /> : <Landing controller={controller} />}
      </main>
      <footer className="shell site-footer">
        <span>SONGGUESSR</span>
        <span>Zusammen hören. Gegeneinander raten.</span>
      </footer>
    </div>
  );
}
