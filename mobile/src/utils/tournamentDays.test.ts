/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import type { TournamentDay, TournamentMatch } from "../models/TournamentDay";
import { defaultRoundDayId } from "./tournamentDays";

function match(id: number, played: boolean): TournamentMatch {
	return {
		id,
		team1: {
			teamId: 1,
			fakeTeamId: null,
			name: "A",
			fictional: false,
			pendingWinnerOfRound: null,
			pendingWinnerOfSlot: null,
		},
		team2: {
			teamId: 2,
			fakeTeamId: null,
			name: "B",
			fictional: false,
			pendingWinnerOfRound: null,
			pendingWinnerOfSlot: null,
		},
		score1: played ? 13 : null,
		score2: played ? 7 : null,
		laneNumber: 1,
		status: played ? "finished" : "scheduled",
		fictional: false,
		phase: "round_robin",
		playoffRound: null,
		playoffSlot: null,
		highlighted: false,
		viewerCanEditScore: true,
	};
}

function day(
	id: number,
	status: TournamentDay["status"],
	phase: TournamentDay["phase"] = "round_robin",
	played: boolean[] = [false],
): TournamentDay {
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
		matches: played.map((isPlayed, index) => match(id * 10 + index, isPlayed)),
	};
}

describe("defaultRoundDayId", () => {
	it("opens the first round when none has been fully played", () => {
		expect(
			defaultRoundDayId([
				day(1, "generated", "round_robin", [false, false]),
				day(2, "generated", "round_robin", [false, false]),
				day(3, "generated", "round_robin", [false, false]),
			]),
		).toBe(1);
	});

	it("opens the round after the last fully played round", () => {
		expect(
			defaultRoundDayId([
				day(1, "closed", "round_robin", [true, true]),
				day(2, "closed", "round_robin", [true, true]),
				day(3, "generated", "round_robin", [false, false]),
				day(4, "generated", "round_robin", [false, false]),
			]),
		).toBe(3);
	});

	it("stays on a partially played round after the last fully played one", () => {
		expect(
			defaultRoundDayId([
				day(1, "closed", "round_robin", [true, true]),
				day(2, "in_progress", "round_robin", [true, false]),
				day(3, "generated", "round_robin", [false, false]),
			]),
		).toBe(2);
	});

	it("opens the last round when every match has been played", () => {
		expect(
			defaultRoundDayId([
				day(1, "closed", "round_robin", [true]),
				day(2, "closed", "round_robin", [true]),
			]),
		).toBe(2);
	});

	it("opens the next generated swiss or knockout round after the previous one is fully played", () => {
		expect(
			defaultRoundDayId([
				day(1, "closed", "swiss", [true, true]),
				day(2, "generated", "swiss", [false, false]),
			]),
		).toBe(2);
		expect(
			defaultRoundDayId([
				day(1, "in_progress", "knockout", [true]),
				day(4, "generated", "knockout", [false]),
			]),
		).toBe(4);
	});
});
