/**
 * Stable identifiers of the Cypress fixtures.
 *
 * These values mirror api/src/Command/Cypress/LoadCypressFixturesCommand.php. They are duplicated
 * here on purpose: the specs must not depend on the API container being reachable to know who to
 * log in as.
 */
export const TEST_USER = {
  email: 'cypress@petanque.test',
  password: 'cypress-password',
} as const

/** Players created by the fixtures, in a stable order. */
export const TEST_PLAYERS = {
  alpha: 'Alpha',
  bravo: 'Bravo',
  charlie: 'Charlie',
  delta: 'Delta',
} as const

/**
 * Label the application displays for a fixture player.
 *
 * Mirrors formatPlayerLabel(): "Nickname (First Last)". The fixtures set nickname = last name and
 * first name = "Cypress", so the label is fully predictable and can be asserted exactly.
 */
export function playerLabel(lastName: string): string {
  return `${lastName} (Cypress ${lastName})`
}

/** Tournoi T01 … T40 roster players for tournament E2E (fixtures). */
export function tournamentRosterCode(index: number): string {
  return `T${String(index).padStart(2, '0')}`
}

export function tournamentPlayerLabel(code: string): string {
  return `${code} (Tournoi ${code})`
}

export const TOURNAMENT_RR_KO_16 = {
  name: 'Cypress RR+KO 16 simple',
  teamCount: 16,
  lanes: 8,
} as const

export const TOURNAMENT_SWISS_KO_20 = {
  name: 'Cypress Swiss+KO 20 doublette',
  teamCount: 20,
  swissRounds: 5,
  qualifiers: 8,
  lanes: 10,
  /** Player created in the wizard (not in fixtures before the run). */
  guestPlayer: { firstName: 'Invité', lastName: 'SwissE2E' },
} as const

/** @deprecated use TOURNAMENT_RR_KO_16 */
export const TOURNAMENT_E2E = TOURNAMENT_RR_KO_16

/** The match format used by the end-to-end scenario. */
export const MATCH_TYPE = 'Doublette' as const