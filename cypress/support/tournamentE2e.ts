/**
 * Shared tournament E2E flow: wizard entry, creation, scoring, and round generation.
 */

export const TOURNAMENT_E2E_TIMEOUT = 120_000

export function beginTournamentWizard(): void {
  cy.login()
  cy.visit('/tournaments')
  cy.get('[data-cy="tournament-create-open"]').click()
  cy.location('pathname').should('eq', '/tournaments/new')
}

export function fillTournamentGeneralStep(name: string): void {
  cy.get('[data-cy="tournament-create-name"]').type(name)
  cy.get('[data-cy="tournament-create-next"]').click()
}

export function fillTournamentLanesAndRulesStep(numberOfLanes: number): void {
  cy.get('[data-cy="tournament-create-lanes"]').click().type(`{selectAll}${numberOfLanes}`)
  cy.get('[data-cy="tournament-create-next"]').click()
  cy.get('[data-cy="tournament-create-next"]').click()
}

export function setDoubletteTeamSize(): void {
  cy.get('[data-cy="tournament-create-min-players"]').click().type('{selectAll}2')
  cy.get('[data-cy="tournament-create-max-players"]').click().type('{selectAll}2')
}

export function setSinglesTeamSize(): void {
  cy.get('[data-cy="tournament-create-min-players"]').click().type('{selectAll}1')
  cy.get('[data-cy="tournament-create-max-players"]').click().type('{selectAll}1')
}

export function goToTournamentReviewStep(): void {
  cy.get('[data-cy="tournament-create-next"]').click()
}

export function submitTournamentCreate(expectedTeamCount: number): void {
  cy.intercept('POST', '/api/tournaments').as('createTournament')
  cy.intercept('POST', '/api/tournaments/*/teams').as('createTeam')
  cy.get('[data-cy="tournament-create-submit"]').click()
  cy.wait('@createTournament').its('response.statusCode').should('eq', 201)
  for (let index = 0; index < expectedTeamCount; index += 1) {
    cy.wait('@createTeam').its('response.statusCode').should('eq', 201)
  }
  cy.location('pathname', { timeout: 30_000 }).should('match', /^\/tournaments\/\d+$/)
}

export function tournamentIdFromPath(): Cypress.Chainable<number> {
  return cy.location('pathname').then((pathname) => {
    const id = Number(pathname.match(/\/tournaments\/(\d+)/)?.[1])
    expect(id, `tournament id from ${pathname}`).to.be.greaterThan(0)
    return id
  })
}

export function scoreAllPendingMatches(mode: 'uniform' | 'spread' = 'uniform'): void {
  tournamentIdFromPath().then((tournamentId) => {
    cy.scoreAllOpenTournamentMatches(tournamentId, 13, 11, mode)
    cy.visit(`/tournaments/${tournamentId}`)
  })
}

/**
 * @param allowTournamentComplete When true, a 422 `tournament_complete` is ignored (admin still shows
 *   "Generate" although every stage is done — the loop should pick "Finish" on the next pass).
 */
export function clickGenerateRound(allowTournamentComplete = false): void {
  cy.intercept('POST', '**/api/tournaments/*/rounds').as('generateRound')
  cy.selectTournamentTab('admin')
  cy.get('[data-cy="tournament-generate-round"]', { timeout: 10_000 }).should('be.visible').click()
  cy.wait('@generateRound').then((interception) => {
    const status = interception.response?.statusCode
    const body = interception.response?.body as { error?: string } | undefined
    if (allowTournamentComplete && status === 422) {
      if (body?.error === 'tournament_complete') {
        return
      }
      if (body?.error === 'tie_unresolved') {
        tournamentIdFromPath().then((id) => {
          cy.breakSwissQualifyingTie(id)
        })
        return
      }
    }
    expect(status, `generateRound body: ${JSON.stringify(body)}`).to.eq(201)
  })
  cy.selectTournamentTab('matches')
}

/**
 * Scores every open match, then generates rounds until the organizer can finish the tournament.
 */
export function runTournamentUntilFinish(
  maxAttempts = 40,
  scoring: 'uniform' | 'spread' = 'uniform',
): void {
  const step = (attempt: number): void => {
    if (attempt > maxAttempts) {
      throw new Error('Tournament progress exceeded the safe iteration limit')
    }

    scoreAllPendingMatches(scoring)

    cy.selectTournamentTab('admin')

    cy.get('[data-cy="tournament-finish"], [data-cy="tournament-generate-round"]', { timeout: 10_000 }).then(
      ($actions) => {
        const $finish = $actions.filter('[data-cy="tournament-finish"]:visible')
        if ($finish.length > 0) {
          cy.intercept('POST', '**/api/tournaments/*/finish').as('finishTournament')
          cy.wrap($finish).click()
          cy.wait('@finishTournament').its('response.statusCode').should('eq', 200)
          return
        }

        const $generate = $actions.filter('[data-cy="tournament-generate-round"]:visible')
        if ($generate.length === 0) {
          throw new Error('Admin panel shows neither "Generate round" nor "Finish tournament"')
        }

        clickGenerateRound(true)
        step(attempt + 1)
      },
    )
  }

  step(0)
}

export function runCreatedTournamentToFinish(scoring: 'uniform' | 'spread' = 'uniform'): void {
  clickGenerateRound()
  runTournamentUntilFinish(40, scoring)
}

export function assertTournamentFinished(): void {
  cy.get('[data-cy="tournament-finished-hint"]').should('be.visible')
}