import { TEST_PLAYERS, TOURNAMENT_SWISS_KO_20 } from '../support/testData'
import {
  TOURNAMENT_SWISS_E2E_TIMEOUT,
  assertTournamentFinished,
  beginTournamentWizard,
  fillTournamentGeneralStep,
  fillTournamentLanesAndRulesStep,
  goToTournamentReviewStep,
  runCreatedTournamentToFinish,
  setDoubletteTeamSize,
  submitTournamentCreate,
} from '../support/tournamentE2e'

/**
 * Swiss (5 rounds) → knockout, 20 doublette teams, 8 qualifiers.
 * Équipe 1 : joueur lié au compte (Alpha) + invité créé dans l’assistant ; autres équipes : paires Tournoi Txx.
 */
describe('Tournament swiss then knockout', () => {
  it('runs a 20-team doublette Swiss+KO tournament from creation to finish', { defaultCommandTimeout: TOURNAMENT_SWISS_E2E_TIMEOUT }, () => {
    beginTournamentWizard()
    fillTournamentGeneralStep(TOURNAMENT_SWISS_KO_20.name)

    cy.get('[data-cy="tournament-stage-system-0"]').select('swiss')
    cy.get('[data-cy="tournament-stage-system-1"]').select('knockout')
    cy.get('[data-cy="tournament-stage-0-swiss-rounds"]').click().type('{selectAll}5')
    cy.get('[data-cy="tournament-stage-0-qualifiers"]').click().type('{selectAll}8')
    setDoubletteTeamSize()
    cy.get('[data-cy="tournament-stage-1-third-place"]').uncheck({ force: true })
    cy.get('[data-cy="tournament-create-next"]').click()

    fillTournamentLanesAndRulesStep(TOURNAMENT_SWISS_KO_20.lanes)

    const guest = TOURNAMENT_SWISS_KO_20.guestPlayer
    cy.addTournamentTeamFixtureSearchAndGuest(
      'Équipe 1',
      { kind: 'linked', lastName: TEST_PLAYERS.alpha },
      guest.firstName,
      guest.lastName,
    )

    for (let team = 2; team <= TOURNAMENT_SWISS_KO_20.teamCount; team += 1) {
      const rosterA = (team - 2) * 2 + 1
      const rosterB = rosterA + 1
      cy.addTournamentTeamDouble(`Équipe ${team}`, rosterA, rosterB)
    }

    goToTournamentReviewStep()
    submitTournamentCreate(TOURNAMENT_SWISS_KO_20.teamCount)

    runCreatedTournamentToFinish('spread')
    assertTournamentFinished()
  })
})