import type { MatchTournamentLink, TournamentStatsLink, TournamentStatsPrefill } from '../models/TournamentStats'
import api from './http'

export const tournamentStatsService = {
  async getLinks(tournamentId: number): Promise<TournamentStatsLink[]> {
    const { data } = await api.get<TournamentStatsLink[]>(`/tournaments/${tournamentId}/stats-links`)
    return data
  },
  async getPrefill(tournamentId: number, matchId: number): Promise<TournamentStatsPrefill> {
    const { data } = await api.get<TournamentStatsPrefill>(
      `/tournaments/${tournamentId}/matches/${matchId}/stats-prefill`,
    )
    return data
  },
  async unlink(tournamentId: number, matchId: number): Promise<void> {
    await api.delete(`/tournaments/${tournamentId}/matches/${matchId}/stats-link`)
  },
  async getMatchLink(gameId: number): Promise<MatchTournamentLink | null> {
    const { data } = await api.get<{ link: MatchTournamentLink | null }>(`/matches/${gameId}/tournament-link`)
    return data.link
  },
  /** Running score only: the final one is sent by the server when the match is saved. */
  async pushLiveScore(ref: { tournamentId: number; matchId: number }, score1: number, score2: number): Promise<void> {
    await api.patch(`/tournaments/${ref.tournamentId}/matches/${ref.matchId}/score`, { score1, score2, live: true })
  },
}
