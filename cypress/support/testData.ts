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

/** The match format used by the end-to-end scenario. */
export const MATCH_TYPE = 'Doublette' as const
