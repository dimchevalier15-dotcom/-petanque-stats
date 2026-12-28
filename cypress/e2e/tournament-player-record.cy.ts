import { TEST_PLAYERS } from '../support/testData'

/**
 * A finished doublette final, then the player record reached from the home page
 * and from the team composition bubble.
 */
describe('Player tournament record', () => {
  const api = <T>(method: string, url: string, body?: object): Cypress.Chainable<T> =>
    cy.window().then((win) =>
      cy
        .request<T>({ method, url: `/api${url}`, body, headers: { Authorization: `Bearer ${win.localStorage.getItem('auth_token')}` } })
        .its('body'),
    )

  const playerId = (lastName: string): Cypress.Chainable<number> =>
    api<{ id: number; lastName: string; firstName: string }[]>('GET', `/players?q=${lastName}`).then(
      (players) => players.find((player) => player.lastName === lastName && player.firstName === 'Cypress')!.id,
    )

  /** Cypress fires the four lookups one after the other; the object is full before the next command runs. */
  const fixturePlayerIds = (): Cypress.Chainable<Record<string, number>> => {
    const ids: Record<string, number> = {}
    return cy
      .wrap(Object.values(TEST_PLAYERS))
      .each((lastName: string) => {
        playerId(lastName).then((id) => {
          ids[lastName] = id
        })
      })
      .then(() => ids)
  }

  const expectSummary = (wins: string, podiums: string, winRate?: string) => {
    cy.get('[data-cy="record-summary"]').should('be.visible')
    cy.get('[data-cy="record-wins"] strong').should('have.text', wins)
    cy.get('[data-cy="record-podiums"] strong').should('have.text', podiums)
    if (winRate !== undefined) {
      cy.get('[data-cy="record-winRate"] strong').should('contain', winRate)
    }
  }

  /** The header only toggles the match list; links sit inside that panel. */
  const openRecordTournament = (name: string) => {
    cy.get('[data-cy="record-tournament"]')
      .contains('.identity strong', name)
      .closest('[data-cy="record-tournament"]')
      .find('button.summary')
      .click()
  }

  beforeEach(() => {
    cy.viewport(390, 844)
    cy.login()
    cy.window().then((win) => win.localStorage.setItem('locale', 'fr'))
  })

  it('shows the result, the partner and the head to head', () => {
    fixturePlayerIds().then((ids) => {
      api<{ id: number }>('GET', '/auth/me').then((me) => {
        api<{ id: number }[]>('GET', '/countries').then((countries) => {
          api<{ id: number }>('POST', '/tournaments', {
            name: 'Cypress palmarès',
            administratorUserIds: [me.id],
            minPlayersPerTeam: 2,
            maxPlayersPerTeam: 2,
            pointsForWin: 1,
            pointsForDraw: 0,
            drawsAllowed: false,
            numberOfLanes: 4,
            excludedLaneNumbers: [],
            registration: 'official',
            stages: [{ system: 'knockout', settings: { thirdPlaceMatch: false } }],
            countryId: countries[0].id,
          }).then(({ id: tournamentId }) => {
            api('POST', `/tournaments/${tournamentId}/teams`, {
              name: 'Gagnants',
              playerIds: [ids.Alpha, ids.Charlie],
              seeding: 0,
            })
              .then(() =>
                api('POST', `/tournaments/${tournamentId}/teams`, {
                  name: 'Finalistes',
                  playerIds: [ids.Bravo, ids.Delta],
                  seeding: 0,
                }),
              )
              .then(() => api<{ days: { matches: { id: number; team1: { name: string } }[] }[] }>('POST', `/tournaments/${tournamentId}/rounds`, {}))
              .then(({ days }) => {
                const match = days[0].matches[0]
                const winnersAtHome = match.team1.name === 'Gagnants'
                return api('PATCH', `/tournaments/${tournamentId}/matches/${match.id}/score`, {
                  score1: winnersAtHome ? 13 : 7,
                  score2: winnersAtHome ? 7 : 13,
                })
              })
              .then(() => api('POST', `/tournaments/${tournamentId}/finish`, {}))
              .then(() => {
                cy.visit('/home')
                cy.get('[data-cy="home-my-record"]').click()
                cy.get('[data-cy="record-summary"]', { timeout: 15_000 }).should('be.visible')
                expectSummary('1', '1', '100')
                cy.get('[data-cy="record-tournaments"] strong').should('have.text', '1')
                cy.contains('Partenaires habituels')
                  .parents('section')
                  .should('contain', `Cypress ${TEST_PLAYERS.charlie}`)
                  .and('contain', '1 V')
                  .and('contain', '0 D')
                cy.contains('Face à face avec toi').should('not.exist')
                openRecordTournament('Cypress palmarès')
                cy.contains('13 – 7')
                cy.get('[data-cy="record-open-tournament"]').should('be.visible').click()
                cy.location('pathname').should('eq', `/tournaments/${tournamentId}`)
                cy.location('search').should('include', 'from=record')
                cy.get('.back-btn').click()
                cy.location('pathname').should('match', /\/players\/\d+\/tournaments/)
                cy.screenshot('record-mine', { capture: 'viewport' })

                cy.visit(`/tournaments/${tournamentId}`)
                cy.get('.team-hint').contains('Finalistes').click()
                cy.screenshot('record-bubble', { capture: 'viewport' })
                cy.get('.composition a').contains(TEST_PLAYERS.bravo).click()

                cy.location('pathname').should('match', /\/players\/\d+\/tournaments/)
                cy.get('[data-cy="record-summary"]', { timeout: 15_000 }).should('be.visible')
                expectSummary('0', '1')
                cy.contains('Face à face avec toi')
                cy.contains('button', 'Contre').should('contain', '0 V').and('contain', '1 D').click()
                cy.contains('7 – 13')
                cy.screenshot('record-opponent', { capture: 'viewport' })
              })
          })
        })
      })
    })
  })
})