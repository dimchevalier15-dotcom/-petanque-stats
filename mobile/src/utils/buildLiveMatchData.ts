import type { MatchDraft } from '../models/MatchDraft'
import type { LiveMatchData } from '../models/LiveMatch'
import type { MatchType } from '../models/Match'
import type { TournamentMatch } from '../models/TournamentDay'
import type { TournamentStatsPrefill } from '../models/TournamentStats'
import { formatTournamentMatchSideName } from './tournamentMatchSideName'

export function buildLiveMatchDataFromDraft(draft: MatchDraft): LiveMatchData {
  const playerNames: Record<number, string> = {}
  const shortPlayerNames: Record<number, string> = {}
  for (const participant of draft.participants) {
    playerNames[participant.id] = participant.label
    shortPlayerNames[participant.id] = participant.shortLabel
  }
  return {
    type: draft.type,
    targetScore: draft.targetScore,
    statisticsMode: draft.statisticsMode,
    teamA: draft.teamA,
    teamB: draft.teamB,
    trackedPlayers: draft.trackedPlayers,
    defaultShotTypes: draft.defaultShotTypes,
    startingRoles: draft.startingRoles,
    currentEndIndex: draft.currentEndIndex,
    ends: draft.ends,
    distanceEstimate: draft.distanceEstimate,
    currentRoles: draft.currentRoles,
    substitutions: draft.substitutions,
    openingScoreA: draft.openingScoreA ?? 0,
    openingScoreB: draft.openingScoreB ?? 0,
    playerNames,
    shortPlayerNames,
    teamALabel: draft.teamAName ?? '',
    teamBLabel: draft.teamBName ?? '',
  }
}

function matchTypeForSize(size: number): MatchType {
  if (size <= 1) return 'tete_a_tete'
  if (size === 2) return 'doublette'
  return 'triplette'
}

/** Live overlay for a tournament scoreboard without ball-by-ball tracking. */
export function buildLiveMatchDataFromTournament(
  match: TournamentMatch,
  prefill: TournamentStatsPrefill | null,
  translate: (key: string, params?: Record<string, unknown>) => string,
): LiveMatchData {
  if (prefill) {
    const sideSizes = [prefill.teamA.players.length, prefill.teamB.players.length]
    const size = Math.max(1, Math.min(3, ...sideSizes))
    const type = matchTypeForSize(size)
    const teamA = prefill.teamA.players.slice(0, size).map((player) => player.id)
    const teamB = prefill.teamB.players.slice(0, size).map((player) => player.id)
    const playerNames: Record<number, string> = {}
    const shortPlayerNames: Record<number, string> = {}
    for (const player of [...prefill.teamA.players, ...prefill.teamB.players]) {
      const label = `${player.firstName} ${player.lastName}`.trim() || player.nickname
      playerNames[player.id] = label
      shortPlayerNames[player.id] = player.nickname.trim() || label
    }
    return {
      type,
      targetScore: 13,
      statisticsMode: 'simple',
      teamA,
      teamB,
      trackedPlayers: [],
      startingRoles: {},
      currentEndIndex: 0,
      ends: [{ index: 1, shots: [] }],
      distanceEstimate: null,
      currentRoles: {},
      openingScoreA: match.score1 ?? prefill.openingScoreA ?? 0,
      openingScoreB: match.score2 ?? prefill.openingScoreB ?? 0,
      playerNames,
      shortPlayerNames,
      teamALabel: prefill.teamA.name ?? formatTournamentMatchSideName(match.team1, translate),
      teamBLabel: prefill.teamB.name ?? formatTournamentMatchSideName(match.team2, translate),
      tournamentMatchStatus: match.status,
    }
  }

  const labelA = formatTournamentMatchSideName(match.team1, translate)
  const labelB = formatTournamentMatchSideName(match.team2, translate)
  return {
    type: 'tete_a_tete',
    targetScore: 13,
    statisticsMode: 'simple',
    teamA: [-1],
    teamB: [-2],
    trackedPlayers: [],
    startingRoles: {},
    currentEndIndex: 0,
    ends: [{ index: 1, shots: [] }],
    distanceEstimate: null,
    currentRoles: {},
    openingScoreA: match.score1 ?? 0,
    openingScoreB: match.score2 ?? 0,
    playerNames: { [-1]: labelA, [-2]: labelB },
    shortPlayerNames: { [-1]: labelA, [-2]: labelB },
    teamALabel: labelA,
    teamBLabel: labelB,
    tournamentMatchStatus: match.status,
  }
}