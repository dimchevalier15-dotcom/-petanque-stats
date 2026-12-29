import { watch, type Ref } from 'vue'
import type { TournamentMatchRef } from '../models/TournamentStats'
import { tournamentStatsService } from '../services/tournamentStats'

/**
 * Shows the running score in the tournament while the match is tracked.
 * Best effort: offline entry goes on, and saving the match sends the final score.
 */
export function useTournamentLiveScore(
  tournamentMatch: TournamentMatchRef | undefined,
  scoreA: Readonly<Ref<number>>,
  scoreB: Readonly<Ref<number>>,
): void {
  if (!tournamentMatch) return
  // One request after the other, so an older score never lands last.
  let queue: Promise<unknown> = Promise.resolve()

  watch(
    [scoreA, scoreB],
    ([a, b]) => {
      queue = queue
        .then(() => tournamentStatsService.pushLiveScore(tournamentMatch, Math.min(13, a), Math.min(13, b)))
        .catch(() => {})
    },
    { immediate: true },
  )
}
