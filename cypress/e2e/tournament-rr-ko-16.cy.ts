import { TOURNAMENT_RR_KO_16 } from '../support/testData'
import {
  TOURNAMENT_E2E_TIMEOUT,
  assertTournamentFinished,
  beginTournamentWizard,
  fillTournamentGeneralStep,
  fillTournamentLanesAndRulesStep,
  goToTournamentReviewStep,
  runCreatedTournamentToFinish,
  setSinglesTeamSize,
  submitTournamentCreate,
} from '../support/tournamentE2e'

/**
 * Full singles tournament: 16 players in 2 round-robin groups of 8, 2 qualified per group, then KO.
 */
describe('Tournament round robin then knockout', () => {
  it('runs a 16-player singles RR+KO tournament from creation to finish', { defaultCommandTimeout: TOURNAMENT_E2E_TIMEOUT }, () => {
    beginTournamentWizard()
    fillTournamentGeneralStep(TOURNAMENT_RR_KO_16.name)

    cy.get('[data-cy="tournament-stage-system-0"]').should('have.value', 'round_robin')
    cy.get('[data-cy="tournament-stage-system-1"]').select('knockout')
    cy.get('[data-cy="tournament-stage-0-group-count"]').click().type('{selectAll}2')
    cy.get('[data-cy="tournament-stage-0-qualifiers-per-group"]').click().type('{selectAll}2')
    cy.get('[data-cy="tournament-stage-0-distribution"]').select('random')
    setSinglesTeamSize()
    cy.get('[data-cy="tournament-stage-1-third-place"]').uncheck({ force: true })
    cy.get('[data-cy="tournament-create-next"]').click()

    fillTournamentLanesAndRulesStep(TOURNAMENT_RR_KO_16.lanes)

    for (let team = 1; team <= TOURNAMENT_RR_KO_16.teamCount; team += 1) {
      cy.addTournamentTeamInWizard(`Équipe ${team}`, [team])
    }
    goToTournamentReviewStep()
    submitTournamentCreate(TOURNAMENT_RR_KO_16.teamCount)

    runCreatedTournamentToFinish()
    assertTournamentFinished()
  })
})