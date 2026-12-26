/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import type { TournamentStanding } from "../models/TournamentStanding";
import {
	formatTournamentRankingPdfDiff,
	tournamentRankingPdfRow,
} from "./exportTournamentRankingPdf";

const standing: TournamentStanding = {
	position: 1,
	teamId: 4,
	teamName: "Les Boulistes",
	played: 3,
	wins: 2,
	draws: 0,
	losses: 1,
	points: 4,
	pointsFor: 39,
	pointsAgainst: 28,
	pointsDifference: 11,
	tieUnresolved: false,
	qualifiedForPlayoffs: true,
};

describe("tournamentRankingPdfRow", () => {
	it("formats ranking values for the PDF table", () => {
		expect(tournamentRankingPdfRow(standing, "(1)")).toEqual({
			seeding: "(1)",
			position: "1",
			name: "Les Boulistes",
			played: "3",
			wins: "2",
			losses: "1",
			points: "4",
			pointsFor: "39",
			pointsAgainst: "28",
			difference: "+11",
			qualified: true,
		});
	});
});

describe("formatTournamentRankingPdfDiff", () => {
	it("keeps the sign of the difference", () => {
		expect(formatTournamentRankingPdfDiff(4)).toBe("+4");
		expect(formatTournamentRankingPdfDiff(-2)).toBe("-2");
		expect(formatTournamentRankingPdfDiff(0)).toBe("0");
	});
});
