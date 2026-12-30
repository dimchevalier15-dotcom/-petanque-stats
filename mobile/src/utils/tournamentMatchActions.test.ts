import { describe, expect, it } from 'vitest'
import type { TournamentMatch, TournamentMatchSide } from '../models/TournamentDay'
import { tournamentMatchActions } from './tournamentMatchActions'

function side(name: string | null, fictional = false): TournamentMatchSide {
  return { teamId: 1, fakeTeamId: null, name, fictional, pendingWinnerOfRound: null, pendingWinnerOfSlot: null }
}

function match(overrides: Partial<TournamentMatch> = {}): TournamentMatch {
  return {
    id: 1,
    team1: side('A'),
    team2: side('B'),
    score1: null,
    score2: null,
    laneNumber: 1,
    status: 'scheduled',
    fictional: false,
    phase: 'knockout',
    playoffRound: null,
    playoffSlot: null,
    highlighted: false,
    viewerCanEditScore: true,
    ...overrides,
  }
}

const liveActions = ['followLive', 'liveOverlay'] as const

describe('tournamentMatchActions', () => {
  it('offers tracking to who may enter the score of an open match', () => {
    expect(tournamentMatchActions(match(), undefined, false)).toEqual(['track', ...liveActions])
  })

  it('offers nothing on a match that cannot be tracked', () => {
    expect(tournamentMatchActions(match({ viewerCanEditScore: false }), undefined, false)).toEqual([])
    expect(tournamentMatchActions(match({ status: 'finished' }), undefined, false)).toEqual([])
    expect(tournamentMatchActions(match({ team2: side(null) }), undefined, false)).toEqual([])
    expect(tournamentMatchActions(match({ team2: side('Ghost', true) }), undefined, false)).toEqual([])
  })

  it('resumes the match tracked on this device', () => {
    expect(tournamentMatchActions(match(), undefined, true)).toEqual(['resume', ...liveActions])
  })

  it('opens and unlinks saved statistics according to the rights', () => {
    const link = { matchId: 1, gameId: 9, canUnlink: true }
    expect(tournamentMatchActions(match(), link, true)).toEqual(['viewStats', 'unlinkStats', ...liveActions])
    expect(tournamentMatchActions(match(), { ...link, gameId: null, canUnlink: false }, false)).toEqual([...liveActions])
  })
})