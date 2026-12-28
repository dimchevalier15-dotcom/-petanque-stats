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
    cy.get('[data-cy="tournament-player-create-toggle"]').click()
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
  cy.get(`[data-cy="tournament-tab-${tab}"]`).should('be.visible')
  cy.get(`[data-cy="tournament-tab-${tab}"]`)
    .parents('.p-togglebutton')
    .then(($option) => {
      if ($option.hasClass('p-togglebutton-checked')) {
        return
      }
      cy.wrap($option).click()
    })
  cy.get(`[data-cy="tournament-tab-${tab}"]`)
    .parents('.p-togglebutton')
    .should('have.class', 'p-togglebutton-checked')
})

/** Opens the matches tab after round generation (waits for match rows). */
Cypress.Commands.add('openTournamentMatchesTab', () => {
  cy.selectTournamentTab('matches')
  cy.get('[data-cy="tournament-match"]', { timeout: 20_000 }).should('have.length.at.least', 1)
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

function spreadMatchScore(match: OpenMatchRow): { score1: number; score2: number } {
  const low = Math.min(match.team1Id, match.team2Id)
  const away = 2 + (low % 6)
  if (match.team1Id === low) {
    return { score1: 13, score2: away }
  }
  return { score1: away, score2: 13 }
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
        cy.wrap(openMatches).each((row: OpenMatchRow) => {
          const payload =
            mode === 'spread' ? spreadMatchScore(row) : { score1: homeScore, score2: awayScore }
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

Cypress.Commands.add('resolveSwissQualifyingTieIfNeeded', (tournamentId: number) => {
  cy.window().then((win) => {
    const token = win.localStorage.getItem('auth_token')
    expect(token, 'auth_token in localStorage').to.be.a('string')
    const auth = { Authorization: `Bearer ${token}` }
    cy.request({
      url: `${tournamentApiBase()}/tournaments/${tournamentId}`,
      headers: auth,
    }).then(({ body }) => {
      const swiss = (body.stages ?? []).find(
        (stage: { system: string }) => stage.system === 'swiss',
      ) as SwissStageSlice | undefined
      if (!swiss?.ranking?.tieUnresolved || !swissAwaitingKnockout(body, swiss)) {
        return
      }
      cy.breakSwissQualifyingTie(tournamentId)
    })
  })
})

type SwissStageSlice = {
  id: number
  settings?: { qualifiers?: number }
  ranking?: { tieUnresolved?: boolean; rows?: Array<{ position: number; teamId: number; wins: number }> }
}

function swissDays(body: { days?: Array<{ stageId?: number | null; matches?: unknown[] }> }, swiss: SwissStageSlice) {
  const filtered = (body.days ?? []).filter((day) => day.stageId === swiss.id)
  return filtered.length > 0 ? filtered : (body.days ?? [])
}

function rankRowsByWins(rows: Array<{ position: number; teamId: number; wins: number }>) {
  return [...rows].sort(
    (left, right) => right.wins - left.wins || left.teamId - right.teamId || left.position - right.position,
  )
}

/** True when every configured Swiss round exists and is fully scored (qualifying tie matters only then). */
function swissAwaitingKnockout(
  body: { days?: Array<{ stageId?: number | null; matches?: unknown[] }> },
  swiss: SwissStageSlice,
): boolean {
  const rounds = Number(swiss.settings?.rounds ?? 0)
  if (rounds < 1) {
    return false
  }
  const days = swissDays(body, swiss)
  if (days.length < rounds) {
    return false
  }
  for (const day of days) {
    for (const match of day.matches ?? []) {
      const row = match as { status: string }
      if (row.status !== 'finished') {
        return false
      }
    }
  }
  return true
}

/**
 * Adjusts finished Swiss scores until the qualifying cutoff is no longer tied on wins.
 */
Cypress.Commands.add(
  'breakSwissQualifyingTie',
  (tournamentId: number, usedMatchIds: Set<number> = new Set<number>()) => {
  const maxPasses = 24

  const pass = (attempt: number): void => {
    if (attempt >= maxPasses) {
      throw new Error('Swiss qualifying tie could not be broken within the safe pass limit')
    }

    cy.window().then((win) => {
      const token = win.localStorage.getItem('auth_token')
      expect(token, 'auth_token in localStorage').to.be.a('string')
      const auth = { Authorization: `Bearer ${token}` }
      cy.request({
        url: `${tournamentApiBase()}/tournaments/${tournamentId}`,
        headers: auth,
      }).then(({ body }) => {
        const swiss = (body.stages ?? []).find(
          (stage: { system: string }) => stage.system === 'swiss',
        ) as SwissStageSlice | undefined
        if (!swiss?.ranking?.tieUnresolved || !swissAwaitingKnockout(body, swiss)) {
          return
        }

        const qualifiers = Number(swiss.settings?.qualifiers ?? 8)
        const rows = swiss.ranking?.rows ?? []
        if (rows.length <= qualifiers) {
          throw new Error(
            `Swiss tie reported but ranking has only ${rows.length} rows (qualifiers=${qualifiers})`,
          )
        }

        const byWins = rankRowsByWins(rows)
        if (byWins[qualifiers - 1].wins !== byWins[qualifiers].wins) {
          return
        }

        const demoteCandidates = byWins.slice(qualifiers).filter((row) => row.wins === byWins[qualifiers - 1].wins)
        const demoteTeamId = demoteCandidates[0]?.teamId ?? byWins[qualifiers].teamId
        const boostTeamId = byWins[qualifiers - 1].teamId

        const adjust = (matchId: number, score1: number, score2: number) => {
          cy.request({
            method: 'PATCH',
            url: `${tournamentApiBase()}/tournaments/${tournamentId}/matches/${matchId}/score`,
            headers: auth,
            body: { score1, score2 },
          })
            .its('status')
            .should('eq', 200)
            .then(() => {
              pass(attempt + 1)
            })
        }

        const finishedMatches: Array<{
          id: number
          home?: number
          away?: number
          s1: number
          s2: number
        }> = []
        for (const day of swissDays(body, swiss)) {
          for (const match of day.matches ?? []) {
            const row = match as {
              id: number
              status: string
              score1?: number
              score2?: number
              team1?: { teamId?: number }
              team2?: { teamId?: number }
            }
            if (row.status !== 'finished') {
              continue
            }
            finishedMatches.push({
              id: row.id,
              home: row.team1?.teamId,
              away: row.team2?.teamId,
              s1: Number(row.score1),
              s2: Number(row.score2),
            })
          }
        }

        const tryAdjust = (matchId: number, score1: number, score2: number) => {
          usedMatchIds.add(matchId)
          adjust(matchId, score1, score2)
        }

        for (const match of finishedMatches) {
          if (usedMatchIds.has(match.id)) {
            continue
          }
          if (match.home === demoteTeamId && match.s1 > match.s2) {
            tryAdjust(match.id, 5, 13)
            return
          }
          if (match.away === demoteTeamId && match.s2 > match.s1) {
            tryAdjust(match.id, 13, 5)
            return
          }
        }
        for (const match of finishedMatches) {
          if (usedMatchIds.has(match.id)) {
            continue
          }
          if (match.home === boostTeamId && match.s1 < match.s2) {
            tryAdjust(match.id, 13, 5)
            return
          }
          if (match.away === boostTeamId && match.s2 < match.s1) {
            tryAdjust(match.id, 5, 13)
            return
          }
        }

        throw new Error(
          `Could not find a Swiss match to adjust (demote #${demoteTeamId}, boost #${boostTeamId})`,
        )
      })
    })
  }

  pass(0)
  },
)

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
      openTournamentMatchesTab(): Chainable<void>
      scoreAllOpenTournamentMatches(
        tournamentId: number,
        homeScore?: number,
        awayScore?: number,
        mode?: 'uniform' | 'spread',
      ): Chainable<void>
      breakSwissQualifyingTie(tournamentId: number): Chainable<void>
      resolveSwissQualifyingTieIfNeeded(tournamentId: number): Chainable<void>
    }
  }
}

export { tournamentPlayerLabel, tournamentRosterCode }

export {}
