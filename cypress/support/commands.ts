import { TEST_USER, playerLabel } from './testData'

/**
 * Logs the fixture user in through the real login form.
 *
 * Going through the UI keeps the suite honest about the authentication flow the application
 * actually ships, and leaves the session in localStorage exactly as a human would.
 */
Cypress.Commands.add('login', () => {
  cy.visit('/login')
  cy.get('[data-cy="login-email"]').clear().type(TEST_USER.email)
  cy.get('[data-cy="login-password"]').clear().type(TEST_USER.password, { log: false })
  cy.get('[data-cy="login-submit"]').click()

  cy.location('pathname', { timeout: 15000 }).should('eq', '/home')
})

/**
 * Clears the stored session and draft, so a spec never inherits another one's state.
 */
Cypress.Commands.add('logout', () => {
  cy.window().then((win) => {
    win.localStorage.removeItem('auth_token')
    win.localStorage.removeItem('match_draft')
    win.localStorage.removeItem('live_match_uuid')
  })
})

/**
 * Picks a real fixture Player in one of the new-match slots.
 *
 * The slot is a PrimeVue AutoComplete. The "add this name" provisional option is offered
 * immediately, before the network answers, so the spec must wait for a *real* player option
 * (data-cy="participant-option-player") and pick that one. Waiting on the option itself means
 * no fixed delay is needed.
 *
 * The final value is asserted exactly: the application stores a Player as "Nickname (First Last)"
 * through formatPlayerLabel(), so a loose matcher would silently accept the provisional option.
 */
Cypress.Commands.add('selectMatchPlayer', (slot: string, lastName: string) => {
  cy.get(`[data-cy="new-match-player-${slot}"] input`)
    .should('be.visible')
    .clear()
    .type(lastName, { delay: 0 })

  cy.get('.p-autocomplete-option')
    .find('[data-cy="participant-option-player"]')
    .contains(lastName)
    .click()

  cy.get(`[data-cy="new-match-player-${slot}"] input`).should(
    'have.value',
    playerLabel(lastName),
  )
})

declare global {
  // eslint-disable-next-line @typescript-eslint/no-namespace
  namespace Cypress {
    interface Chainable {
      login(): Chainable<void>
      logout(): Chainable<void>
      selectMatchPlayer(slot: string, lastName: string): Chainable<void>
    }
  }
}

export {}
