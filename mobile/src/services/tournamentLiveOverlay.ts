import axios from 'axios'
import type { MatchDraft } from '../models/MatchDraft'
import type { TournamentMatch } from '../models/TournamentDay'
import type { TournamentStatsPrefill } from '../models/TournamentStats'
import {
  buildLiveMatchDataFromDraft,
  buildLiveMatchDataFromTournament,
} from '../utils/buildLiveMatchData'
import { loadMatchDraft } from './matchDraftStorage'
import { liveMatchesService } from './liveMatches'
import {
  buildLiveMatchOverlayUrl,
  buildLiveMatchUrl,
  loadLiveMatchUuid,
  saveLiveMatchUuid,
  tournamentLiveStorageKey,
} from './liveMatchStorage'
import { tournamentStatsService } from './tournamentStats'

/** Names/teams snapshot for score-only overlay updates (not ball-by-ball stats). */
const overlayPrefillByTournamentMatchId = new Map<number, TournamentStatsPrefill | null>()

function tournamentMatchTrackedOnDevice(matchId: number, userId: number | null): boolean {
  const draft = loadMatchDraft(userId)
  return draft?.tournamentMatch?.matchId === matchId
}

function rememberOverlayPrefill(matchId: number, prefill: TournamentStatsPrefill | null): void {
  overlayPrefillByTournamentMatchId.set(matchId, prefill)
}

async function finishLiveUuidIfTournamentOver(uuid: string, match: TournamentMatch): Promise<void> {
  if (match.status !== 'finished') {
    return
  }
  try {
    await liveMatchesService.finish(uuid)
  } catch (error) {
    if (axios.isAxiosError(error) && (error.response?.status === 404 || error.response?.status === 409)) {
      return
    }
  }
}

/** Push tournament page live scores to an existing overlay URL (best effort). */
export async function syncTournamentLiveOverlayScore(
  match: TournamentMatch,
  score1: number | null,
  score2: number | null,
  translate: (key: string, params?: Record<string, unknown>) => string,
  userId: number | null,
): Promise<void> {
  if (tournamentMatchTrackedOnDevice(match.id, userId)) {
    return
  }

  const uuid = loadLiveMatchUuid(tournamentLiveStorageKey(match.id))
  if (!uuid) {
    return
  }

  const prefill = overlayPrefillByTournamentMatchId.get(match.id) ?? null
  const data = buildLiveMatchDataFromTournament({ ...match, score1, score2 }, prefill, translate)

  try {
    await liveMatchesService.update(uuid, { data })
    await finishLiveUuidIfTournamentOver(uuid, { ...match, score1, score2 })
  } catch (error) {
    if (axios.isAxiosError(error) && (error.response?.status === 404 || error.response?.status === 409)) {
      return
    }
  }
}

/** After the tournament result is validated, close the public live session. */
export async function finishTournamentLiveForMatch(
  match: TournamentMatch,
  translate: (key: string, params?: Record<string, unknown>) => string,
): Promise<void> {
  const uuid = loadLiveMatchUuid(tournamentLiveStorageKey(match.id))
  if (!uuid) {
    return
  }
  const prefill = overlayPrefillByTournamentMatchId.get(match.id) ?? null
  const data = buildLiveMatchDataFromTournament(match, prefill, translate)
  try {
    await liveMatchesService.update(uuid, { data })
    await liveMatchesService.finish(uuid)
  } catch (error) {
    if (axios.isAxiosError(error) && (error.response?.status === 404 || error.response?.status === 409)) {
      return
    }
  }
}

export async function ensureTournamentLiveUuid(
  tournamentId: number,
  match: TournamentMatch,
  draft: MatchDraft | null,
  translate: (key: string, params?: Record<string, unknown>) => string,
): Promise<string> {
  const storageKey = tournamentLiveStorageKey(match.id)
  const liveDraft =
    draft !== null && draft.tournamentMatch?.matchId === match.id ? draft : null

  let prefill: TournamentStatsPrefill | null = null
  if (liveDraft === null) {
    try {
      prefill = await tournamentStatsService.getPrefill(tournamentId, match.id)
    } catch (error) {
      if (!axios.isAxiosError(error) || error.response?.data?.error !== 'match_already_tracked') {
        throw error
      }
    }
    rememberOverlayPrefill(match.id, prefill)
  }

  const data = () =>
    liveDraft !== null
      ? buildLiveMatchDataFromDraft(liveDraft)
      : buildLiveMatchDataFromTournament(match, prefill, translate)

  let uuid = loadLiveMatchUuid(storageKey)
  if (uuid) {
    try {
      await liveMatchesService.update(uuid, { data: data() })
    } catch (error) {
      if (axios.isAxiosError(error) && (error.response?.status === 404 || error.response?.status === 409)) {
        uuid = null
      } else {
        throw error
      }
    }
  }

  if (!uuid) {
    const created = await liveMatchesService.create({ data: data() })
    uuid = created.uuid
    saveLiveMatchUuid(storageKey, uuid)
  }

  if (liveDraft === null) {
    await finishLiveUuidIfTournamentOver(uuid, match)
  }

  return uuid
}

export async function copyTournamentLiveOverlayUrl(
  tournamentId: number,
  match: TournamentMatch,
  draft: MatchDraft | null,
  translate: (key: string, params?: Record<string, unknown>) => string,
): Promise<void> {
  const uuid = await ensureTournamentLiveUuid(tournamentId, match, draft, translate)
  await navigator.clipboard.writeText(buildLiveMatchOverlayUrl(uuid))
}

export async function copyTournamentLiveSpectatorUrl(
  tournamentId: number,
  match: TournamentMatch,
  draft: MatchDraft | null,
  translate: (key: string, params?: Record<string, unknown>) => string,
): Promise<string> {
  const uuid = await ensureTournamentLiveUuid(tournamentId, match, draft, translate)
  const url = buildLiveMatchUrl(uuid)
  await navigator.clipboard.writeText(url)
  return url
}