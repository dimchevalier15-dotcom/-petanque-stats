import type { TournamentMatch } from '../models/TournamentDay'
import type { TournamentStatsLink } from '../models/TournamentStats'

export type TournamentMatchAction =
  | 'track'
  | 'resume'
  | 'viewStats'
  | 'unlinkStats'
  | 'followLive'
  | 'liveOverlay'

function tournamentSidesKnown(match: TournamentMatch): boolean {
  return [match.team1, match.team2].every((side) => !side.fictional && Boolean(side.name))
}

function canUseTournamentLive(match: TournamentMatch): boolean {
  return (
    match.viewerCanEditScore &&
    match.status !== 'finished' &&
    !match.fictional &&
    tournamentSidesKnown(match)
  )
}

function withTournamentLive(actions: TournamentMatchAction[], match: TournamentMatch): TournamentMatchAction[] {
  if (canUseTournamentLive(match)) {
    actions.push('followLive', 'liveOverlay')
  }
  return actions
}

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
    return withTournamentLive(actions, match)
  }
  if (draftInProgress) return withTournamentLive(['resume'], match)
  const sidesKnown = tournamentSidesKnown(match)
  const trackable = match.viewerCanEditScore && match.status !== 'finished' && !match.fictional && sidesKnown
  if (trackable) return withTournamentLive(['track'], match)
  return canUseTournamentLive(match) ? ['followLive', 'liveOverlay'] : []
}
