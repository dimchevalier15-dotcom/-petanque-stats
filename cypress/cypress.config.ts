import { defineConfig } from 'cypress'

/**
 * Cypress configuration for the isolated E2E stack.
 *
 * The base URL points at the dedicated Cypress frontend (port 5174), never at the development
 * frontend (port 5173). Values can be overridden through the CYPRESS_* environment variables
 * documented in docs/cypress-e2e.md.
 */
export default defineConfig({
  e2e: {
    baseUrl: process.env.CYPRESS_BASE_URL ?? 'http://localhost:5174',
    specPattern: 'e2e/**/*.cy.ts',
    supportFile: 'support/e2e.ts',
    fixturesFolder: 'fixtures',
    screenshotsFolder: 'screenshots',
    videosFolder: 'videos',
    // A failed run must leave evidence behind: screenshots on failure and a video per spec.
    video: true,
    screenshotOnRunFailure: true,
    viewportWidth: 1280,
    viewportHeight: 900,
    defaultCommandTimeout: 10000,
    requestTimeout: 15000,
    responseTimeout: 15000,
    // Deterministic runs: retries only mask flakiness, they never fix it.
    retries: { runMode: 0, openMode: 0 },
    setupNodeEvents(on, config) {
      // Nothing custom yet: the suite must stay runnable with a plain `cypress run`.
      return config
    },
  },
})
