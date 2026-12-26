/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import type { TournamentDay, TournamentMatch } from "../models/TournamentDay";
import { buildTournamentBracketPdfSections } from "./exportTournamentBracketPdf";

function match(
	slot: number,
	team1: number,
	team2: number,
	score?: [number, number],
): TournamentMatch {
	return {
		id: team1 * 100 + team2,
		team1: {
			teamId: team1,
			fakeTeamId: null,
			name: null,
			fictional: false,
			pendingWinnerOfRound: null,
			pendingWinnerOfSlot: null,
		},
		team2: {
			teamId: team2,
			fakeTeamId: null,
			name: null,
			fictional: false,
			pendingWinnerOfRound: null,
			pendingWinnerOfSlot: null,
		},
		score1: score?.[0] ?? null,
		score2: score?.[1] ?? null,
		laneNumber: slot,
		status: score ? "finished" : "scheduled",
		fictional: false,
		phase: "knockout",
		playoffRound: null,
		playoffSlot: slot,
		highlighted: false,
		viewerCanEditScore: false,
	};
}

function day(
	number: number,
	drawOrder: number[],
	matches: TournamentMatch[],
	extra: Partial<TournamentDay> = {},
): TournamentDay {
	return {
		id: number,
		number,
		phase: "knockout",
		status: "generated",
		playoffRound: null,
		closedAt: null,
		excludedLaneNumbers: [],
		usableLaneNumbers: [],
		readyToClose: false,
		deletable: false,
		matches,
		bracketKey: "ko-1",
		drawOrder,
		...extra,
	};
}

describe("buildTournamentBracketPdfSections", () => {
	it("keeps scores and byes on the opening round", () => {
		const sections = buildTournamentBracketPdfSections(
			"knockout",
			[
				day(1, [1, 2, 3, 4], [match(1, 1, 4, [13, 7]), match(2, 2, 3)], {
					byeTeamIds: [],
				}),
			],
			[
				{ id: 1, name: "Alpha", players: [] },
				{ id: 2, name: "Bravo", players: [] },
				{ id: 3, name: "Charlie", players: [] },
				{ id: 4, name: "Delta", players: [] },
			],
			{
				exempt: "Exempt",
				pending: "—",
				thirdPlace: "Petite finale",
				sectionTitle: () => "Tableau principal",
				columnTitle: (_section, index) => `Tour ${index + 1}`,
			},
			(key) => key,
		);

		expect(sections).toHaveLength(1);
		expect(sections[0]?.columns[0]?.nodes[0]).toMatchObject({
			team1: "Alpha",
			team2: "Delta",
			score1: "13",
			score2: "7",
			winner: 1,
		});
		expect(sections[0]?.columns[0]?.nodes[1]).toMatchObject({
			team1: "Bravo",
			team2: "Charlie",
			score1: "",
			score2: "",
			winner: null,
		});
	});
});
