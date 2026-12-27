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

  beforeEach(() => {
    cy.viewport(390, 844)
    cy.login()
    cy.window().then((win) => win.localStorage.setItem('locale', 'fr'))
  })

  it('shows the result, the partner and the head to head', () => {
    const ids: Record<string, number> = {}
    for (const name of Object.values(TEST_PLAYERS)) {
      playerId(name).then((id) => {
        ids[name] = id
      })
    }

    api<{ id: number }>('GET', '/auth/me').then((me) => {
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
        stages: [{ system: 'knockout', settings: { thirdPlaceMatch: false } }],
      }).then(({ id }) => {
        cy.then(() => {
          api('POST', `/tournaments/${id}/teams`, { name: 'Gagnants', playerIds: [ids.Alpha, ids.Charlie], seeding: 0 })
          api('POST', `/tournaments/${id}/teams`, { name: 'Finalistes', playerIds: [ids.Bravo, ids.Delta], seeding: 0 })
        })
        api<{ days: { matches: { id: number; team1: { name: string } }[] }[] }>('POST', `/tournaments/${id}/rounds`, {}).then(
          ({ days }) => {
            const match = days[0].matches[0]
            const winnersAtHome = match.team1.name === 'Gagnants'
            api('PATCH', `/tournaments/${id}/matches/${match.id}/score`, {
              score1: winnersAtHome ? 13 : 7,
              score2: winnersAtHome ? 7 : 13,
            })
          },
        )
        api('POST', `/tournaments/${id}/finish`, {})

        cy.visit('/home')
        cy.get('[data-cy="home-my-record"]').click()
        cy.get('[data-cy="record-wins"]').should('contain', '1')
        cy.get('[data-cy="record-podiums"]').should('contain', '1')
        cy.contains('Partenaires habituels')
        cy.contains('Face à face avec toi').should('not.exist')
        cy.get('[data-cy="record-tournament"]').contains('Cypress palmarès').click()
        cy.contains('13 – 7')
        cy.screenshot('record-mine', { capture: 'viewport' })

        cy.visit(`/tournaments/${id}`)
        cy.get('.team-hint').contains('Finalistes').click()
        cy.screenshot('record-bubble', { capture: 'viewport' })
        cy.get('.composition a').contains(TEST_PLAYERS.bravo).click()

        cy.location('pathname').should('match', /\/players\/\d+\/tournaments/)
        cy.get('[data-cy="record-wins"]').should('contain', '0')
        cy.get('[data-cy="record-podiums"]').should('contain', '1')
        cy.contains('Face à face avec toi')
        cy.contains('button', 'Contre').should('contain', '0 V / 1 D').click()
        cy.contains('7 – 13')
        cy.screenshot('record-opponent', { capture: 'viewport' })
      })
    })
  })
})
