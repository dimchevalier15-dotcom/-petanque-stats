import './commands'
import { TEST_USER } from './testData'

/**
 * Runs before every spec.
 *
 * Each scenario starts from a clean browser: no session, no draft. This keeps specs independent
 * from one another, as required, without relying on fixed delays.
 */
beforeEach(() => {
  cy.clearAllLocalStorage()
  cy.clearAllCookies()
  cy.clearAllSessionStorage()
})

export { TEST_USER }
