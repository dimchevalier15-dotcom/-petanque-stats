/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import type { TournamentTeam } from "../models/TournamentTeam";
import {
	formatTournamentPlayerFullName,
	tournamentMatchSideFirstPlayerName,
	tournamentMatchSidePlayers,
	tournamentMeleeSidePlayers,
	tournamentTeamFirstPlayerName,
} from "./tournamentMatchSideName";

function team(id: number, players: TournamentTeam["players"]): TournamentTeam {
	return { id, name: "Jojo", players };
}

describe("tournamentMatchSideName", () => {
	it("formats the first player's first and last name", () => {
		expect(
			formatTournamentPlayerFullName({
				id: 1,
				firstName: "Jean",
				lastName: "Dupont",
				nickname: "Jojo",
				userId: null,
			}),
		).toBe("Jean Dupont");
		expect(
			formatTournamentPlayerFullName({
				id: 2,
				firstName: "  ",
				lastName: "",
				nickname: "Jojo",
				userId: null,
			}),
		).toBe("");
	});

	it("returns the first team player's full name when the team exists", () => {
		const teams = [
			team(10, [
				{
					id: 1,
					firstName: "Jean",
					lastName: "Dupont",
					nickname: "Jojo",
					userId: null,
				},
				{
					id: 2,
					firstName: "Paul",
					lastName: "Martin",
					nickname: "",
					userId: null,
				},
			]),
			team(11, []),
		];

		expect(tournamentTeamFirstPlayerName(teams, 10)).toBe("Jean Dupont");
		expect(tournamentTeamFirstPlayerName(teams, 11)).toBe("");
		expect(tournamentTeamFirstPlayerName(teams, 99)).toBe("");
		expect(tournamentTeamFirstPlayerName(teams, null)).toBe("");
		expect(
			tournamentMatchSideFirstPlayerName(
				{
					teamId: 10,
					fakeTeamId: null,
					name: "Jojo",
					fictional: false,
					pendingWinnerOfRound: null,
					pendingWinnerOfSlot: null,
				},
				teams,
			),
		).toBe("Jean Dupont");
	});

	it("returns the full team roster, including super melee sides", () => {
		const jean = {
			id: 1,
			firstName: "Jean",
			lastName: "Dupont",
			nickname: "Jojo",
			userId: null,
		};
		const paul = {
			id: 2,
			firstName: "Paul",
			lastName: "Martin",
			nickname: "",
			userId: null,
		};
		const teams = [team(10, [jean, paul])];

		expect(
			tournamentMatchSidePlayers(
				{
					teamId: 10,
					fakeTeamId: null,
					name: "Jojo",
					fictional: false,
					pendingWinnerOfRound: null,
					pendingWinnerOfSlot: null,
				},
				teams,
			),
		).toEqual([jean, paul]);
		expect(
			tournamentMeleeSidePlayers("Dupont J. / Martin P.", [jean, paul]),
		).toEqual([jean, paul]);
	});
});
