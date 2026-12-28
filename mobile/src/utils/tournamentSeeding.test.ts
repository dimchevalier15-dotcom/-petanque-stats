/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import {
	formatTournamentSeeding,
	stageTeams,
	teamNameWithSeeding,
	tournamentTeamSeeding,
} from "./tournamentSeeding";

describe("tournamentSeeding", () => {
	it("formats a seeding in parentheses", () => {
		expect(formatTournamentSeeding(6)).toBe("(6)");
		expect(formatTournamentSeeding(0)).toBe("");
		expect(formatTournamentSeeding(null)).toBe("");
	});

	it("reads a team seeding and appends it to the name", () => {
		const teams = [
			{
				id: 5,
				name: "Chevalier D.",
				players: [],
				seeding: 6,
			},
		];
		expect(tournamentTeamSeeding(teams, 5)).toBe(6);
		expect(tournamentTeamSeeding(teams, 9)).toBeNull();
		expect(teamNameWithSeeding("Chevalier D.", 6)).toBe("Chevalier D. (6)");
		expect(teamNameWithSeeding("Chevalier D.", 0)).toBe("Chevalier D.");
		expect(teamNameWithSeeding("Chevalier D.", null)).toBe("Chevalier D.");
	});

	it("replaces the registration seeding with the inherited one after the first stage", () => {
		const teams = [
			{ id: 5, name: "A", customName: "", seeding: 6, players: [] },
			{ id: 8, name: "B", customName: "", seeding: 1, players: [] },
		];
		const stage = {
			system: "knockout",
			status: "in_progress",
			settings: {},
			ranking: { rows: [], groups: [] },
		};
		const stages = [
			{ ...stage, id: 1, position: 1, seeds: [] },
			{ ...stage, id: 2, position: 2, seeds: [{ teamId: 5, seed: 1 }] },
		];

		expect(stageTeams(teams, stages, 1)).toBe(teams);
		expect(stageTeams(teams, stages, 2).map((team) => team.seeding)).toEqual([1, null]);
	});
});
