/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import type { TournamentMatch } from "../models/TournamentDay";
import { groupMatches } from "./tournamentGroups";

function match(id: number, team1: number, team2: number): TournamentMatch {
	const side = (teamId: number) => ({ teamId }) as TournamentMatch["team1"];
	return { id, team1: side(team1), team2: side(team2) } as TournamentMatch;
}

const teamGroups = new Map([
	[1, 1],
	[2, 1],
	[3, 2],
	[4, 2],
	[5, 3],
	[6, 3],
]);
const matches = [match(30, 5, 6), match(10, 1, 2), match(20, 3, 4)];

function order(viewerTeamId: number | null): (number | null)[] {
	return groupMatches(matches, teamGroups, viewerTeamId).map(
		(group) => group.number,
	);
}

describe("groupMatches", () => {
	it("orders groups by number without a viewer team", () => {
		expect(order(null)).toEqual([1, 2, 3]);
	});

	it("puts the viewer's group first, then the others in order", () => {
		expect(order(4)).toEqual([2, 1, 3]);
	});

	it("keeps the received order inside a group, so the viewer's match stays first", () => {
		const day = [match(2, 2, 3), match(1, 1, 4)];
		const single = new Map([
			[1, 1],
			[2, 1],
			[3, 1],
			[4, 1],
		]);
		expect(groupMatches(day, single, 2)[0].matches.map((m) => m.id)).toEqual([
			2, 1,
		]);
	});

	it("does not split a day without groups", () => {
		expect(groupMatches(matches, new Map(), 1)).toEqual([
			{ number: null, matches },
		]);
	});
});
