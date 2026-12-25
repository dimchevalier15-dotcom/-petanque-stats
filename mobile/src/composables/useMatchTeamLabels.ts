import { computed, type Ref } from 'vue'
import type { ComposerTranslation } from 'vue-i18n'
import type { MatchTeamNames } from '../models/MatchContext'
import type { TeamSide } from '../models/MatchPlay'
import type { MatchParticipant } from '../models/MatchDraft'

function resolveTeamLabel(name: string | null | undefined, fallback: string): string {
  const trimmed = name?.trim()
  return trimmed ? trimmed : fallback
}

/**
 * Default team name, mirroring MatchService::resolveTeamName on the server: the first player's
 * last name. Keeping both sides identical means the scoreboard and the end-score dialog show the
 * same label before and after the match is saved, instead of a generic "Team A" during play.
 */
export function defaultTeamName(participants: readonly MatchParticipant[]): string | null {
  const lastName = participants[0]?.lastName?.trim()
  return lastName ? lastName : null
}

/**
 * @param source explicit team names (the user may have typed them)
 * @param t translation helper
 * @param participants optional starting rosters, used to derive the default names locally
 */
export function useMatchTeamLabels(
  source: Ref<MatchTeamNames | null>,
  t: ComposerTranslation,
  participants?: Ref<{ teamA: readonly MatchParticipant[]; teamB: readonly MatchParticipant[] } | null>,
) {
  const teamALabel = computed(() =>
    resolveTeamLabel(
      source.value?.teamAName ?? defaultTeamName(participants?.value?.teamA ?? []),
      t('matches.teams.a'),
    ),
  )
  const teamBLabel = computed(() =>
    resolveTeamLabel(
      source.value?.teamBName ?? defaultTeamName(participants?.value?.teamB ?? []),
      t('matches.teams.b'),
    ),
  )

  function labelForTeam(team: TeamSide): string {
    return team === 'A' ? teamALabel.value : teamBLabel.value
  }

  return { teamALabel, teamBLabel, labelForTeam }
}
