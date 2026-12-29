import type { TournamentTeamPlayer } from './TournamentTeam'

/** Tournament match a tracked match belongs to. */
export interface TournamentMatchRef {
  tournamentId: number
  matchId: number
}

export interface TournamentStatsLink {
  matchId: number
  /** Null when the viewer may not open the statistics. */
  gameId: number | null
  canUnlink: boolean
}

export interface TournamentStatsSide {
  name: string | null
  players: TournamentTeamPlayer[]
}

export interface TournamentStatsPrefill extends TournamentMatchRef {
  tournamentName: string
  laneNumber: number
  teamA: TournamentStatsSide
  teamB: TournamentStatsSide
  /** Team A = tournament side 1. Score already on the board in the tournament. */
  openingScoreA?: number
  openingScoreB?: number
}

export interface MatchTournamentLink extends TournamentMatchRef {
  tournamentName: string
  canOpen: boolean
}
