/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import {
	formatTournamentSeeding,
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
});
