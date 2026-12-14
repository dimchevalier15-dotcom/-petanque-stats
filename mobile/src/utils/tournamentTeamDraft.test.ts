import { describe, expect, it } from "vitest";
import type { Player } from "../models/Player";
import {
	canCommitTeamDraft,
	displayPendingTeamName,
	rosterPlayerIdsFromPending,
	teamNamePlaceholderFromPlayers,
} from "./tournamentTeamDraft";

function player(id: number, nickname = ""): Player {
	return {
		id,
		firstName: "Jean",
		lastName: "Dupont",
		nickname,
	};
}

describe("tournamentTeamDraft", () => {
	it("accepts a name or at least one player within the maximum", () => {
		expect(canCommitTeamDraft("", 0, 3)).toBe(false);
		expect(canCommitTeamDraft("Les voisins", 0, 3)).toBe(true);
		expect(canCommitTeamDraft("", 1, 3)).toBe(true);
		expect(canCommitTeamDraft("A", 4, 3)).toBe(false);
	});

	it("builds a placeholder and display name from players", () => {
		const players = [player(1, "Jojo"), player(2)];
		expect(teamNamePlaceholderFromPlayers(players)).toBe("Jojo / Jean");
		expect(
			displayPendingTeamName({
				localId: "a",
				name: "",
				players,
				seeding: null,
			}),
		).toBe("Jojo / Jean");
		expect(
			displayPendingTeamName({
				localId: "b",
				name: "Équipe club",
				players: [],
				seeding: null,
			}),
		).toBe("Équipe club");
	});

	it("lists roster ids without duplicates across teams", () => {
		const ids = rosterPlayerIdsFromPending([
			{ localId: "1", name: "A", players: [player(1), player(2)], seeding: null },
			{ localId: "2", name: "B", players: [player(3)], seeding: null },
		]);
		expect(ids).toEqual([1, 2, 3]);
	});
});