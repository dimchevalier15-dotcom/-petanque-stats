/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import {
	formatTournamentDayPdfScore,
	sanitizeTournamentDayPdfFileName,
	sortTournamentDayPdfRows,
} from "./exportTournamentDayPdf";

describe("sanitizeTournamentDayPdfFileName", () => {
	it("strips unsafe characters", () => {
		expect(sanitizeTournamentDayPdfFileName("Coupe Club / Journée 2")).toBe(
			"Coupe-Club-Journée-2",
		);
	});

	it("falls back when empty", () => {
		expect(sanitizeTournamentDayPdfFileName("   /// ")).toBe("journee");
	});
});

describe("formatTournamentDayPdfScore", () => {
	it("returns an empty cell when no score exists", () => {
		expect(formatTournamentDayPdfScore(null, null)).toBe("");
	});

	it("formats a complete score", () => {
		expect(formatTournamentDayPdfScore(13, 7)).toBe("13 – 7");
	});

	it("keeps a partial live score", () => {
		expect(formatTournamentDayPdfScore(8, null)).toBe("8 – –");
	});
});

describe("sortTournamentDayPdfRows", () => {
	it("orders by wave then lane", () => {
		const sorted = sortTournamentDayPdfRows([
			{ lane: 2, wave: 2, team1: "C", team2: "D", score1: null, score2: null },
			{ lane: 2, wave: 1, team1: "A", team2: "B", score1: 13, score2: 4 },
			{ lane: 1, wave: 1, team1: "E", team2: "F", score1: null, score2: null },
		]);
		expect(sorted.map((row) => `${row.wave}-${row.lane}`)).toEqual([
			"1-1",
			"1-2",
			"2-2",
		]);
	});
});
