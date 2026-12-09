import { describe, expect, it } from 'vitest'
import type { TournamentDay } from '../models/TournamentDay'
import { latestRoundDayId } from './tournamentDays'

function day(id: number, status: TournamentDay['status'], phase: TournamentDay['phase'] = 'championship'): TournamentDay {
  return {
    id,
    number: id,
    phase,
    status,
    playoffRound: null,
    closedAt: null,
    excludedLaneNumbers: [],
    usableLaneNumbers: [],
    readyToClose: false,
    deletable: false,
    matches: [],
  }
}

describe('latestRoundDayId', () => {
  it('opens the most recent round', () => {
    expect(latestRoundDayId([day(1, 'generated'), day(2, 'generated')])).toBe(2)
  })

  it('keeps the latest round even when an earlier one is still open', () => {
    expect(latestRoundDayId([day(1, 'closed'), day(2, 'in_progress'), day(3, 'generated')])).toBe(3)
  })

  it('ignores playoff days when choosing the round', () => {
    expect(latestRoundDayId([day(1, 'closed'), day(2, 'closed'), day(9, 'generated', 'playoff')])).toBe(2)
  })

  it('opens the latest knockout round', () => {
    expect(latestRoundDayId([day(1, 'in_progress', 'knockout'), day(4, 'generated', 'knockout')])).toBe(4)
  })

  it('opens the knockout once masters groups are finished', () => {
    expect(
      latestRoundDayId([
        day(1, 'closed', 'group'),
        day(3, 'closed', 'group'),
        day(4, 'generated', 'knockout'),
      ]),
    ).toBe(4)
  })
})
