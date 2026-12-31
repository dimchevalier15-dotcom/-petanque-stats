/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import type { TournamentDay, TournamentMatch } from "../models/TournamentDay";
import { buildBrackets } from "./tournamentBracket";

function match(
	slot: number,
	team1: number,
	team2: number,
	score?: [number, number],
): TournamentMatch {
	return {
		id: team1 * 100 + team2,
		team1: { teamId: team1 },
		team2: { teamId: team2 },
		score1: score?.[0] ?? null,
		score2: score?.[1] ?? null,
		status: score ? "finished" : "scheduled",
		playoffSlot: slot,
		playoffRound: null,
	} as TournamentMatch;
}

function day(
	number: number,
	bracketKey: string,
	drawOrder: number[],
	matches: TournamentMatch[],
	extra: Partial<TournamentDay> = {},
): TournamentDay {
	return { number, bracketKey, drawOrder, matches, ...extra } as TournamentDay;
}

describe("buildBrackets", () => {
	it("places byes at their seed position and draws the rounds to come", () => {
		const [section] = buildBrackets("knockout", [
			day(1, "ko-1", [1, 2, 3, 4, 5], [match(1, 4, 5, [13, 2])], {
				byeTeamIds: [1, 2, 3],
			}),
		]);
		expect(section.columns.map((column) => column.length)).toEqual([4, 2, 1]);
		expect(section.columns[0].map((node) => node.teamIds)).toEqual([
			[1],
			[4, 5],
			[2],
			[3],
		]);
		expect(section.columns[1].map((node) => node.teamIds)).toEqual([
			[1, 4],
			[2, 3],
		]);
		expect(section.columns[2][0].teamIds).toEqual([null, null]);
	});

	it("builds the opening round from matches when draw order is missing", () => {
		const [section] = buildBrackets("knockout", [
			day(1, "ko-1", [], [
				match(1, 10, 11, [13, 8]),
				match(2, 12, 13, [13, 7]),
			]),
			day(2, "ko-2", [], [match(1, 10, 12, [13, 6])]),
		]);
		expect(section.columns[0].map((node) => node.teamIds)).toEqual([
			[10, 11],
			[12, 13],
		]);
		expect(section.columns[1][0].teamIds).toEqual([10, 12]);
	});

	it("does not advance a team on a live score", () => {
		const live = { ...match(1, 1, 4, [9, 3]), status: "in_progress" as const };
		const [section] = buildBrackets("knockout", [
			day(1, "ko-1", [1, 2, 3, 4], [live, match(2, 2, 3, [13, 7])]),
		]);
		expect(section.columns[1][0].teamIds).toEqual([null, 2]);
	});

	it("opens one ABCD tree per set of losers, with its ranking places", () => {
		const sections = buildBrackets("abcd", [
			day(
				1,
				"R",
				[1, 2, 3, 4],
				[match(1, 1, 4, [13, 2]), match(2, 2, 3, [13, 7])],
			),
			day(2, "R/W", [1, 2], [match(1, 1, 2)]),
			day(3, "R/L", [4, 3], [match(1, 4, 3)]),
		]);
		expect(sections.map((section) => section.title)).toEqual([
			{ kind: "places", from: 1, to: 4 },
			{ kind: "places", from: 3, to: 4 },
		]);
		expect(sections[0].columns.map((column) => column.length)).toEqual([2, 1]);
	});
});
