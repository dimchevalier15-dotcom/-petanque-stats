import type { TournamentMatch } from '../models/TournamentDay'
import type { TournamentStatsLink } from '../models/TournamentStats'

export type TournamentMatchAction = 'track' | 'resume' | 'viewStats' | 'unlinkStats'

/** Entries of the "..." menu of a tournament match. */
export function tournamentMatchActions(
  match: TournamentMatch,
  link: TournamentStatsLink | undefined,
  /** The match is being tracked on this device and not saved yet. */
  draftInProgress: boolean,
): TournamentMatchAction[] {
  if (link) {
    const actions: TournamentMatchAction[] = []
    if (link.gameId !== null) actions.push('viewStats')
    if (link.canUnlink) actions.push('unlinkStats')
    return actions
  }
  if (draftInProgress) return ['resume']
  const sidesKnown = [match.team1, match.team2].every((side) => !side.fictional && Boolean(side.name))
  const trackable = match.viewerCanEditScore && match.status !== 'finished' && !match.fictional && sidesKnown
  return trackable ? ['track'] : []
}
