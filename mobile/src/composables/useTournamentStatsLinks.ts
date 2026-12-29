import { computed, inject, onMounted, provide, ref, type InjectionKey } from 'vue'
import type { TournamentStatsLink } from '../models/TournamentStats'
import { tournamentStatsService } from '../services/tournamentStats'

export interface TournamentStatsLinks {
  tournamentId: number
  linkFor: (matchId: number) => TournamentStatsLink | undefined
  unlink: (matchId: number) => Promise<void>
}

const KEY: InjectionKey<TournamentStatsLinks> = Symbol('tournamentStatsLinks')

/** Provided by the signed-in tournament page: match cards without it (public view) have no menu. */
export function provideTournamentStatsLinks(tournamentId: number, onError: (caught: unknown) => void) {
  const links = ref<TournamentStatsLink[]>([])
  const byMatch = computed(() => new Map(links.value.map((link) => [link.matchId, link])))

  async function reload(): Promise<void> {
    try {
      links.value = await tournamentStatsService.getLinks(tournamentId)
    } catch {
      // Secondary information: the tournament stays usable, the next refresh retries.
    }
  }

  provide(KEY, {
    tournamentId,
    linkFor: (matchId) => byMatch.value.get(matchId),
    unlink: async (matchId) => {
      try {
        await tournamentStatsService.unlink(tournamentId, matchId)
        await reload()
      } catch (caught) {
        onError(caught)
      }
    },
  })
  onMounted(reload)

  return { reload }
}

export function useTournamentStatsLinks(): TournamentStatsLinks | null {
  return inject(KEY, null)
}
