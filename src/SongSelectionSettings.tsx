import { useState } from 'react';
import type { FormEvent } from 'react';
import type { SongSelection, SongSelectionOptions } from './protocol';

const MODES = {
  all: 'Mix aus allen',
  genre: 'Genre',
  playlist: 'Playlist',
  playlistMix: 'Playlist-Mix',
};

function selectionLabel(selection: SongSelection) {
  switch (selection.mode) {
    case 'all': return MODES.all;
    case 'genre':
    case 'playlist': return `${MODES[selection.mode]}: ${selection.label}`;
    case 'playlistMix': return `${MODES.playlistMix}: ${selection.playlists.join(', ')}`;
  }
}

interface SettingsProps {
  selection: SongSelection;
  options?: SongSelectionOptions;
  busy: boolean;
  onSave(selection: SongSelection): Promise<void>;
}

export function SongSelectionSettings({ selection, options, busy, onSave }: SettingsProps) {
  const canEdit = options && (options.genres.length > 0 || options.playlists.length > 0 || selection.mode !== 'all');
  return (
    <section className="song-selection" aria-labelledby="song-selection-heading">
      <h3 id="song-selection-heading">Songauswahl</h3>
      <p className="help" role="status">Für die Partie: {selectionLabel(selection)}</p>
      {canEdit && <SelectionEditor selection={selection} options={options} busy={busy} onSave={onSave} />}
    </section>
  );
}

function SelectionEditor({ selection, options, busy, onSave }: SettingsProps & { options: SongSelectionOptions }) {
  const [draft, setDraft] = useState<SongSelection | null>(null);
  const edited = draft ?? selection;
  const playlistMix = edited.mode === 'playlistMix' ? edited.playlists : [];
  const labels = edited.mode === 'genre' ? options.genres : options.playlists;
  const singleLabel = edited.mode === 'genre' || edited.mode === 'playlist';
  const valid = singleLabel ? labels.includes(edited.label) : edited.mode === 'all'
    || (playlistMix.length >= 2 && playlistMix.every(label => options.playlists.includes(label)));
  const canSave = !busy && valid && JSON.stringify(edited) !== JSON.stringify(selection);

  function chooseMode(mode: SongSelection['mode']) {
    if (mode === selection.mode) {
      setDraft(null);
    } else if (mode === 'genre' || mode === 'playlist') {
      setDraft({ mode, label: '' });
    } else {
      setDraft(mode === 'all' ? { mode } : { mode, playlists: [] });
    }
  }

  function choosePlaylist(label: string, checked: boolean) {
    const playlists = options.playlists.filter(option => option === label ? checked : playlistMix.includes(option));
    setDraft({ mode: 'playlistMix', playlists });
  }

  async function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!canSave) return;
    await onSave(edited);
    setDraft(null);
  }

  return (
    <form className="song-selection-form" onSubmit={save}>
      <div className="field">
        <label htmlFor="song-selection-mode">Songquelle</label>
        <select id="song-selection-mode" disabled={busy} value={edited.mode}
          onChange={event => chooseMode(event.currentTarget.value as SongSelection['mode'])}>
          <option value="all">{MODES.all}</option>
          <option value="genre" disabled={options.genres.length === 0}>{MODES.genre}</option>
          <option value="playlist" disabled={options.playlists.length === 0}>{MODES.playlist}</option>
          <option value="playlistMix" disabled={options.playlists.length < 2}>{MODES.playlistMix}</option>
        </select>
      </div>
      {singleLabel && (
        <div className="field">
          <label htmlFor="song-selection-label">{MODES[edited.mode]}</label>
          <select id="song-selection-label" disabled={busy} value={labels.includes(edited.label) ? edited.label : ''}
            onChange={event => setDraft({ mode: edited.mode, label: event.currentTarget.value })}>
            <option value="" disabled>Bitte wählen</option>
            {labels.map(label => <option key={label} value={label}>{label}</option>)}
          </select>
        </div>
      )}
      {edited.mode === 'playlistMix' && (
        <fieldset className="song-selection-playlists" disabled={busy} aria-describedby="playlist-mix-help">
          <legend>Playlists für den Mix</legend>
          <p className="help" id="playlist-mix-help">Wähle mindestens zwei verschiedene Playlists.</p>
          {options.playlists.map(label => (
            <label key={label}>
              <input type="checkbox" checked={playlistMix.includes(label)}
                onChange={event => choosePlaylist(label, event.currentTarget.checked)} />
              {label}
            </label>
          ))}
        </fieldset>
      )}
      <button className="button button--secondary" type="submit" disabled={!canSave}>Songauswahl übernehmen</button>
    </form>
  );
}
