import { TEST_USER, playerLabel, tournamentPlayerLabel, tournamentRosterCode } from './testData'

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
function pickTournamentPlayerInAddPanel(searchText: string, optionLabel: string): void {
  cy.intercept('GET', '**/api/players*').as('playerSearch')

  cy.get('[data-cy="tournament-team-add-panel"]')
    .scrollIntoView()
    .should('be.visible')
    .find('[data-cy="tournament-player-search"] .p-autocomplete-input')
    .click()
    .clear()
    .type(searchText, { delay: 40 })

  cy.wait('@playerSearch')
  cy.get('[data-cy="player-search-option"]', { timeout: 10_000 }).contains(optionLabel).click()
}

Cypress.Commands.add('selectTournamentPlayer', (rosterIndex: number) => {
  const code = tournamentRosterCode(rosterIndex)
  pickTournamentPlayerInAddPanel(code, tournamentPlayerLabel(code))
})

Cypress.Commands.add('selectTournamentPlayerByLastName', (lastName: string) => {
  pickTournamentPlayerInAddPanel(lastName, playerLabel(lastName))
})

Cypress.Commands.add('createTournamentPlayerInWizard', (firstName: string, lastName: string) => {
  cy.intercept('POST', '**/api/players').as('createPlayer')
  cy.get('[data-cy="tournament-team-add-panel"]').within(() => {
    cy.get('[data-cy="tournament-player-create-first"] input').click({ force: true }).type(firstName, { force: true })
    cy.get('[data-cy="tournament-player-create-last"] input').click({ force: true }).type(lastName, { force: true })
    cy.get('[data-cy="tournament-player-create"] .create-btn').click()
  })
  cy.wait('@createPlayer').its('response.statusCode').should('eq', 201)
})

function typeTournamentTeamName(teamName: string): void {
  cy.get('[data-cy="tournament-team-add-panel"]').scrollIntoView().should('be.visible').within(() => {
    cy.get('[data-cy="tournament-team-name-field"] input')
      .click({ force: true })
      .type(`{selectAll}${teamName}`, { force: true })
  })
}

function submitTournamentTeamInWizard(teamName: string): void {
  cy.get('[data-cy="tournament-team-add-panel"]').find('[data-cy="tournament-team-submit"]').click()
  cy.contains('.team-summary-name', teamName).should('be.visible')
}

Cypress.Commands.add('addTournamentTeamInWizard', (teamName: string, rosterIndexes: number[]) => {
  typeTournamentTeamName(teamName)
  for (const index of rosterIndexes) {
    cy.selectTournamentPlayer(index)
  }
  submitTournamentTeamInWizard(teamName)
})

Cypress.Commands.add('addTournamentTeamDouble', (teamName: string, rosterIndexA: number, rosterIndexB: number) => {
  typeTournamentTeamName(teamName)
  cy.selectTournamentPlayer(rosterIndexA)
  cy.selectTournamentPlayer(rosterIndexB)
  submitTournamentTeamInWizard(teamName)
})

/**
 * One fixture player from search (already in the database) and one created in the wizard.
 */
Cypress.Commands.add(
  'addTournamentTeamFixtureSearchAndGuest',
  (
    teamName: string,
    pickPlayer: { kind: 'roster'; index: number } | { kind: 'linked'; lastName: string },
    guestFirstName: string,
    guestLastName: string,
  ) => {
    typeTournamentTeamName(teamName)
    if (pickPlayer.kind === 'roster') {
      cy.selectTournamentPlayer(pickPlayer.index)
    } else {
      cy.selectTournamentPlayerByLastName(pickPlayer.lastName)
    }
    cy.createTournamentPlayerInWizard(guestFirstName, guestLastName)
    submitTournamentTeamInWizard(teamName)
  },
)

Cypress.Commands.add('selectTournamentTab', (tab: 'matches' | 'ranking' | 'admin') => {
  cy.get(`[data-cy="tournament-tab-${tab}"]`)
    .parents('.p-togglebutton')
    .then(($option) => {
      if (!$option.hasClass('p-togglebutton-checked')) {
        cy.wrap($option).click()
      }
    })
  cy.get(`[data-cy="tournament-tab-${tab}"]`)
    .parents('.p-togglebutton')
    .should('have.class', 'p-togglebutton-checked')
})

const tournamentApiBase = (): string =>
  (Cypress.env('API_BASE_URL') as string | undefined) ?? 'http://localhost:8081/api'

/**
 * Closes every match that is not finished yet (13–11 by default).
 *
 * Round robin stages can expose dozens of matches across many day tabs; driving PrimeVue score
 * inputs for each one is brittle, so this helper uses the same PATCH endpoint as the UI.
 */
type OpenMatchRow = {
  id: number
  team1Id: number
  team2Id: number
}

function spreadMatchScore(match: OpenMatchRow, index: number): { score1: number; score2: number } {
  // Bias wins toward lower team ids with different margins so Swiss qualifiers do not tie.
  const margin = 4 + ((match.team1Id + match.team2Id + index) % 7)
  if (match.team1Id < match.team2Id) {
    return { score1: 13, score2: Math.min(12, margin) }
  }
  return { score1: Math.min(12, margin), score2: 13 }
}

Cypress.Commands.add(
  'scoreAllOpenTournamentMatches',
  (
    tournamentId: number,
    homeScore = 13,
    awayScore = 11,
    mode: 'uniform' | 'spread' = 'uniform',
  ) => {
    cy.window().then((win) => {
      const token = win.localStorage.getItem('auth_token')
      expect(token, 'auth_token in localStorage').to.be.a('string')
      const auth = { Authorization: `Bearer ${token}` }
      cy.request({
        url: `${tournamentApiBase()}/tournaments/${tournamentId}`,
        headers: auth,
      }).then(({ body }) => {
        const openMatches: OpenMatchRow[] = []
        for (const day of body.days ?? []) {
          for (const match of day.matches ?? []) {
            if (match.status !== 'finished') {
              openMatches.push({
                id: match.id,
                team1Id: match.team1?.teamId ?? 0,
                team2Id: match.team2?.teamId ?? 0,
              })
            }
          }
        }
        cy.wrap(openMatches).each((row: OpenMatchRow, index) => {
          const payload =
            mode === 'spread'
              ? spreadMatchScore(row, index)
              : { score1: homeScore, score2: awayScore }
          cy.request({
            method: 'PATCH',
            url: `${tournamentApiBase()}/tournaments/${tournamentId}/matches/${row.id}/score`,
            headers: auth,
            body: payload,
          }).its('status').should('eq', 200)
        })
      })
    })
  },
)

/**
 * Gives the current 8th-ranked Swiss team one extra win so the qualifying cutoff is not tied.
 */
Cypress.Commands.add('breakSwissQualifyingTie', (tournamentId: number) => {
  cy.window().then((win) => {
    const token = win.localStorage.getItem('auth_token')
    expect(token, 'auth_token in localStorage').to.be.a('string')
    const auth = { Authorization: `Bearer ${token}` }
    cy.request({
      url: `${tournamentApiBase()}/tournaments/${tournamentId}`,
      headers: auth,
    }).then(({ body }) => {
      const swiss = (body.stages ?? []).find((stage: { system: string }) => stage.system === 'swiss')
      const qualifiers = Number(swiss?.settings?.qualifiers ?? 8)
      const rows = [...(swiss?.ranking?.rows ?? [])] as Array<{ teamId: number; wins: number }>
      rows.sort((left, right) => right.wins - left.wins || left.teamId - right.teamId)
      if (rows.length <= qualifiers || rows[qualifiers - 1].wins !== rows[qualifiers].wins) {
        return
      }
      const demoteTeamId = rows[qualifiers].teamId
      const adjust = (matchId: number, score1: number, score2: number) => {
        cy.request({
          method: 'PATCH',
          url: `${tournamentApiBase()}/tournaments/${tournamentId}/matches/${matchId}/score`,
          headers: auth,
          body: { score1, score2 },
        }).its('status').should('eq', 200)
      }
      for (const day of body.days ?? []) {
        for (const match of day.matches ?? []) {
          if (match.status !== 'finished') {
            continue
          }
          const home = match.team1?.teamId
          const away = match.team2?.teamId
          const s1 = Number(match.score1)
          const s2 = Number(match.score2)
          if (home === demoteTeamId && s1 > s2) {
            adjust(match.id, 5, 13)
            return
          }
          if (away === demoteTeamId && s2 > s1) {
            adjust(match.id, 13, 5)
            return
          }
        }
      }
      const boostTeamId = rows[qualifiers - 1].teamId
      for (const day of body.days ?? []) {
        for (const match of day.matches ?? []) {
          if (match.status !== 'finished') {
            continue
          }
          const home = match.team1?.teamId
          const away = match.team2?.teamId
          const s1 = Number(match.score1)
          const s2 = Number(match.score2)
          if (home === boostTeamId && s1 < s2) {
            adjust(match.id, 13, 5)
            return
          }
          if (away === boostTeamId && s2 < s1) {
            adjust(match.id, 5, 13)
            return
          }
        }
      }
      throw new Error('Could not find a Swiss match to adjust for the qualifying tie')
    })
  })
})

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
      selectTournamentPlayer(rosterIndex: number): Chainable<void>
      selectTournamentPlayerByLastName(lastName: string): Chainable<void>
      createTournamentPlayerInWizard(firstName: string, lastName: string): Chainable<void>
      addTournamentTeamInWizard(teamName: string, rosterIndexes: number[]): Chainable<void>
      addTournamentTeamDouble(teamName: string, rosterIndexA: number, rosterIndexB: number): Chainable<void>
      addTournamentTeamFixtureSearchAndGuest(
        teamName: string,
        pickPlayer: { kind: 'roster'; index: number } | { kind: 'linked'; lastName: string },
        guestFirstName: string,
        guestLastName: string,
      ): Chainable<void>
      selectTournamentTab(tab: 'matches' | 'ranking' | 'admin'): Chainable<void>
      scoreAllOpenTournamentMatches(
        tournamentId: number,
        homeScore?: number,
        awayScore?: number,
        mode?: 'uniform' | 'spread',
      ): Chainable<void>
      breakSwissQualifyingTie(tournamentId: number): Chainable<void>
    }
  }
}

export { tournamentPlayerLabel, tournamentRosterCode }

export {}
