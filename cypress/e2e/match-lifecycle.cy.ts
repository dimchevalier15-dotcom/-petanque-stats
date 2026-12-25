import { TEST_PLAYERS } from '../support/testData'

/**
 * Full lifecycle of a classic match, driven exactly like a player would.
 *
 * Format: doublette (2 players per team), standard notation, target score 13.
 * The match is played locally until it is finished; only then is it sent to the API
 * (POST /api/matches, then POST /api/matches/{id}/complete). See ADR-001.
 *
 * The scenario exercises a tight, realistic game: mixed points and shots, every note value
 * from -2 to +2, a distance set on every end, and a final score decided on the last end.
 *
 * Ball order follows a realistic rhythm (pointeur qui enchaîne, tireur qui tire deux fois, etc.),
 * not a fixed A1→B1→A2→B2 loop. When every player has played all 3 balls, the score dialog opens
 * by itself; shorter ends use "Validate end" explicitly (see openEndScoreDialog).
 *
 * Scoring plan (deterministic, no randomness):
 *   End  1: A +2  ->  2 -  0
 *   End  2: B +2  ->  2 -  2
 *   End  3: A +3  ->  5 -  2
 *   End  4: B +1  ->  5 -  3
 *   End  5: A +2  ->  7 -  3
 *   End  6: B +3  ->  7 -  6
 *   End  7: A +1  ->  8 -  6
 *   End  8: B +3  ->  8 -  9
 *   End  9: A +2  -> 10 -  9
 *   End 10: B +2  -> 10 - 11
 *   End 11: A +3  -> 13 - 11  => A wins on the last end, target 13 reached
 */
describe('Match lifecycle', () => {
  it('creates, plays, finishes and records a doublette match', () => {
    cy.login()

    // ---------------------------------------------------------------- create
    cy.get('[data-cy="home-new-match"]').click()
    cy.location('pathname').should('eq', '/match/new')

    // Doublette is the default format and is already selected. It is asserted rather than
    // clicked: PrimeVue SelectButton deselects an option when it is clicked again
    // (allowEmpty defaults to true), which would leave the form with no format at all.
    cy.get('[data-cy="new-match-type"]')
      .find('.p-togglebutton-checked')
      .should('contain', 'Doublette')

    cy.selectMatchPlayer('A1', TEST_PLAYERS.alpha)
    cy.selectMatchPlayer('A2', TEST_PLAYERS.bravo)
    cy.selectMatchPlayer('B1', TEST_PLAYERS.charlie)
    cy.selectMatchPlayer('B2', TEST_PLAYERS.delta)

    cy.get('[data-cy="new-match-start"]').should('be.enabled').click()

    // ---------------------------------------------------------------- play
    // A null match format makes the draft unreadable and sends the user back home; this
    // assertion makes that regression impossible to miss.
    cy.location('pathname', { timeout: 15000 }).should('match', /^\/matches\/\d+\/score$/)

    // Team names are derived locally from the first player's last name, exactly like the server
    // does, so real names appear during play instead of the generic "Team A" / "Team B".
    cy.get('[data-cy="play-team-a"]').should('have.text', TEST_PLAYERS.alpha)
    cy.get('[data-cy="play-team-b"]').should('have.text', TEST_PLAYERS.charlie)
    cy.get('[data-cy="play-score-a"]').should('have.text', '0')
    cy.get('[data-cy="play-score-b"]').should('have.text', '0')

    const ends: EndPlan[] = [
      {
        // Pointeur A tient le but, tireur B enchaîne sans marquer ; mène validée avant la 12e boule.
        winner: 'A',
        points: 2,
        distance: '6.5',
        balls: endBalls([
          ['A1', 'point', 2],
          ['A1', 'point', 1],
          ['B2', 'tir', -1],
          ['B2', 'tir', 0],
          ['A2', 'tir', 1],
          ['B1', 'point', -1],
          ['A2', 'tir', -1],
          ['B1', 'point', -2],
        ]),
      },
      {
        // B1 place puis rejoue ; B2 tire deux fois de suite.
        winner: 'B',
        points: 2,
        distance: '7',
        balls: endBalls([
          ['B1', 'point', 2],
          ['A1', 'point', -1],
          ['B1', 'point', 1],
          ['A2', 'tir', 0],
          ['B2', 'tir', 1],
          ['B2', 'tir', -1],
          ['A1', 'point', 0],
          ['A2', 'tir', -2],
          ['B1', 'point', 0],
          ['A1', 'point', 1],
          ['A2', 'tir', 2],
          ['B2', 'tir', 0],
        ]),
      },
      {
        // A1 enchaîne deux points ; B1 défend en double aussi.
        winner: 'A',
        points: 3,
        distance: '7.5',
        balls: endBalls([
          ['A1', 'point', 1],
          ['A1', 'point', 2],
          ['B2', 'tir', -1],
          ['A2', 'tir', 1],
          ['B1', 'point', -2],
          ['B1', 'point', 0],
          ['A1', 'point', 0],
          ['B2', 'tir', -2],
          ['B2', 'tir', 1],
          ['A2', 'tir', -1],
          ['A2', 'tir', 2],
          ['B1', 'point', 1],
        ]),
      },
      {
        winner: 'B',
        points: 1,
        distance: '8',
        balls: endBalls([
          ['B1', 'point', 1],
          ['A1', 'point', -1],
          ['B2', 'tir', 0],
          ['A2', 'tir', -2],
          ['B1', 'point', -1],
          ['A1', 'point', 0],
        ]),
      },
      {
        winner: 'A',
        points: 2,
        distance: '8.5',
        balls: endBalls([
          ['A1', 'point', 2],
          ['B2', 'tir', -2],
          ['A2', 'tir', 2],
          ['A2', 'tir', 0],
          ['B1', 'point', 0],
          ['B1', 'point', -1],
          ['A1', 'point', 1],
          ['B2', 'tir', 1],
          ['A1', 'point', -1],
        ]),
      },
      {
        winner: 'B',
        points: 3,
        distance: '9',
        balls: endBalls([
          ['B1', 'point', 2],
          ['A1', 'point', -2],
          ['B2', 'tir', 1],
          ['B2', 'tir', 2],
          ['A2', 'tir', -1],
          ['B1', 'point', 1],
          ['A1', 'point', 0],
          ['A2', 'tir', -2],
          ['A1', 'point', 1],
          ['B1', 'point', 0],
          ['A2', 'tir', 1],
          ['B2', 'tir', -1],
        ]),
      },
      {
        winner: 'A',
        points: 1,
        distance: '9.5',
        balls: endBalls([
          ['A1', 'point', 1],
          ['B1', 'point', 0],
          ['A1', 'point', 0],
          ['B2', 'tir', -2],
          ['A2', 'tir', -1],
          ['B2', 'tir', 1],
          ['B1', 'point', -1],
        ]),
      },
      {
        winner: 'B',
        points: 3,
        distance: '10',
        balls: endBalls([
          ['B1', 'point', 2],
          ['A1', 'point', -1],
          ['B1', 'point', 1],
          ['B2', 'tir', 2],
          ['B2', 'tir', 1],
          ['A2', 'tir', -2],
          ['A1', 'point', 0],
          ['A2', 'tir', -1],
          ['B1', 'point', -2],
          ['A1', 'point', 1],
          ['A2', 'tir', 1],
          ['B2', 'tir', 0],
        ]),
      },
      {
        winner: 'A',
        points: 2,
        distance: '10.5',
        balls: endBalls([
          ['A1', 'point', 1],
          ['B1', 'point', 0],
          ['A2', 'tir', 1],
          ['A2', 'tir', -1],
          ['B2', 'tir', -1],
          ['B2', 'tir', 0],
          ['A1', 'point', 2],
          ['B1', 'point', -2],
          ['A1', 'point', -1],
          ['B1', 'point', 1],
        ]),
      },
      {
        winner: 'B',
        points: 2,
        distance: '11',
        balls: endBalls([
          ['B1', 'point', 2],
          ['A1', 'point', -1],
          ['B2', 'tir', 0],
          ['B2', 'tir', -1],
          ['A2', 'tir', 2],
          ['B1', 'point', 1],
          ['A1', 'point', 0],
          ['A2', 'tir', -1],
          ['B1', 'point', -2],
        ]),
      },
      {
        // Mène de match : tout le monde joue ses trois boules → dialogue de score auto.
        winner: 'A',
        points: 3,
        distance: '12',
        balls: endBalls([
          ['A1', 'point', 2],
          ['B1', 'point', -2],
          ['A1', 'point', 1],
          ['B2', 'tir', -1],
          ['A2', 'tir', 1],
          ['A2', 'tir', 2],
          ['B1', 'point', 0],
          ['B2', 'tir', -2],
          ['B2', 'tir', 0],
          ['A1', 'point', 0],
          ['A2', 'tir', -1],
          ['B1', 'point', 1],
        ]),
      },
    ]

    playEnd(ends[0]!, '1', '2', '0')
    playEnd(ends[1]!, '2', '2', '2')
    playEnd(ends[2]!, '3', '5', '2')
    playEnd(ends[3]!, '4', '5', '3')
    playEnd(ends[4]!, '5', '7', '3')
    playEnd(ends[5]!, '6', '7', '6')
    playEnd(ends[6]!, '7', '8', '6')
    playEnd(ends[7]!, '8', '8', '9')
    playEnd(ends[8]!, '9', '10', '9')
    playEnd(ends[9]!, '10', '10', '11')
    playEnd(ends[10]!, '11', '13', '11')

    // ---------------------------------------------------------------- finish
    cy.get('[data-cy="play-finish"]').click()
    cy.get('[data-cy="finish-dialog"]').should('be.visible')

    // The match only leaves the device now: both API calls are awaited, not slept through.
    cy.intercept('POST', '/api/matches').as('createMatch')
    cy.intercept('POST', '/api/matches/*/complete').as('completeMatch')

    cy.get('[data-cy="finish-confirm"]').click()

    cy.wait('@createMatch').its('response.statusCode').should('eq', 201)
    cy.wait('@completeMatch').its('response.statusCode').should('eq', 200)

    cy.location('pathname', { timeout: 20000 }).should('match', /^\/matches\/\d+\/summary$/)

    // ---------------------------------------------------------------- result
    cy.get('[data-cy="summary-score-a"]').should('have.text', '13')
    cy.get('[data-cy="summary-score-b"]').should('have.text', '11')
    cy.get('[data-cy="summary-winner"]').should('contain', TEST_PLAYERS.alpha)
    cy.get('[data-cy="summary-ends"]').should('contain', '11')

    // ---------------------------------------------------------------- history
    cy.visit('/matches/history')
    cy.get('[data-cy="history-match"]').should('have.length.at.least', 1)
    cy.get('[data-cy="history-match"]').first().should('contain', '13 - 11')
  })
})

type Slot = 'A1' | 'A2' | 'B1' | 'B2'
type Shot = 'point' | 'tir'

type RawBall = readonly [Slot, Shot, number]

/** Builds a ball plan; each slot may appear up to 3 times in chronological order (1 → 2 → 3). */
function endBalls(sequence: RawBall[]): BallPlan[] {
  const perSlot = new Map<Slot, number>()
  for (const [slot] of sequence) {
    const next = (perSlot.get(slot) ?? 0) + 1
    if (next > 3) {
      throw new Error(`${slot} cannot play more than 3 balls in one end`)
    }
    perSlot.set(slot, next)
  }
  return sequence.map(([slot, shot, note]) => ({ slot, shot, note }))
}

interface BallPlan {
  slot: Slot
  shot: Shot
  note: number
}

interface EndPlan {
  winner: 'A' | 'B'
  points: number
  /** Estimated distance, in meters, recorded for this end. */
  distance: string
  balls: BallPlan[]
}

/**
 * Opens the end-score sheet after the last ball of the plan.
 *
 * When every tracked player has 3 balls, the app opens it automatically and the validate button
 * is hidden; shorter ends still require "Validate end". The marker lives on inner dialog content
 * (PrimeVue does not always forward data-cy on the Dialog root).
 */
function openEndScoreDialog(): void {
  const scoreSheetVisible = (): boolean =>
    Cypress.$('[data-cy="end-score-dialog"]:visible, [data-cy="end-score-points"]:visible').length > 0

  cy.wrap(null, { timeout: 15000 }).should(() => {
    expect(scoreSheetVisible() || Cypress.$('[data-cy="play-validate-end"]:visible').length > 0).to.eq(
      true,
    )
  })

  cy.then(() => {
    if (scoreSheetVisible()) {
      return
    }
    cy.get('[data-cy="play-validate-end"]').scrollIntoView().click()
  })

  cy.get('[data-cy="end-score-points"]').should('be.visible')
}

/**
 * Picks the scripted winner and points. Ball-note sums often pre-fill a different value in the
 * points field (e.g. 6 instead of 3 on a full end); the value is forced on the native input so it
 * cannot stick to the suggestion.
 */
function fillEndScoreInDialog(winner: 'A' | 'B', points: number): void {
  cy.get(`[data-cy="end-score-winner-${winner}"]`)
    .parents('.p-togglebutton')
    .then(($option) => {
      if (!$option.hasClass('p-togglebutton-checked')) {
        cy.wrap($option).click()
      }
    })

  cy.get(`[data-cy="end-score-winner-${winner}"]`)
    .parents('.p-togglebutton')
    .should('have.class', 'p-togglebutton-checked')

  const pointsText = String(points)
  // Do not .clear(): it emits an empty value and v-model.number leaves points null/empty.
  cy.get('[data-cy="end-score-points"]')
    .should('be.visible')
    .click()
    .type('{selectAll}' + pointsText, { force: true })
  cy.get('[data-cy="end-score-points"]').should('have.value', pointsText)
}

/**
 * Sets the estimated distance for the current end.
 *
 * The value is copied into every ball recorded afterwards, so it has to be set before the balls.
 * It is asserted immediately: a silently rejected value would leave the end without a distance.
 */
function setDistance(meters: string): void {
  cy.get('[data-cy="play-distance"]').clear().type(meters)
  cy.get('[data-cy="play-distance"]').should('have.value', meters)
}

/**
 * Plays one end and validates its score.
 *
 * Balls are recorded in the order of the plan; each player's balls are numbered sequentially,
 * which is what the play screen allows (a ball can only be filled in sequence).
 * The winner and points are imposed explicitly instead of relying on the suggested score.
 */
function playEnd(plan: EndPlan, endNumber: string, expectedScoreA: string, expectedScoreB: string): void {
  cy.get('[data-cy="play-end-number"]').should('have.text', endNumber)

  setDistance(plan.distance)

  const ballsPerSlot = new Map<Slot, number>()
  for (const ball of plan.balls) {
    const ballNumber = (ballsPerSlot.get(ball.slot) ?? 0) + 1
    ballsPerSlot.set(ball.slot, ballNumber)
    enterBall(ball.slot, ballNumber, ball.shot, ball.note)
  }

  openEndScoreDialog()
  fillEndScoreInDialog(plan.winner, plan.points)

  cy.get('[data-cy="end-score-save"]').should('be.enabled').click()

  cy.get('[data-cy="play-score-a"]').should('have.text', expectedScoreA)
  cy.get('[data-cy="play-score-b"]').should('have.text', expectedScoreB)
}

/**
 * Records one ball for a player slot.
 *
 * The ball button opens the note panel. The shot type is always chosen explicitly: the default
 * depends on the player's role, and roles rotate in doublette, so relying on it would make the
 * scenario depend on internal state. The recorded note is asserted on the ball button itself,
 * which proves the value was applied.
 */
function enterBall(slot: Slot, ballNumber: number, shot: Shot, note: number): void {
  cy.get(`[data-cy="play-ball-${slot}-${ballNumber}"]`).should('be.enabled').click()
  cy.get('[data-cy="note-panel"]').should('be.visible')

  chooseShotType(shot)
  cy.get(`[data-cy="note-option-${note}"]`).click()

  const label = note > 0 ? `+${note}` : String(note)
  cy.get(`[data-cy="play-ball-${slot}-${ballNumber}"]`).should('contain', label)
}

/**
 * Selects Point or Tir in the note panel, without ever deselecting the current choice.
 */
function chooseShotType(shot: Shot): void {
  cy.get(`[data-cy="note-shot-type-${shot}"]`)
    .parents('.p-togglebutton')
    .then(($option) => {
      if (!$option.hasClass('p-togglebutton-checked')) {
        cy.wrap($option).click()
      }
    })

  cy.get(`[data-cy="note-shot-type-${shot}"]`)
    .parents('.p-togglebutton')
    .should('have.class', 'p-togglebutton-checked')
}
