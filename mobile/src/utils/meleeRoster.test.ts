import { describe, expect, it } from "vitest";
import {
	meleePlayersMissing,
	meleeRoundScored,
	meleeSittingOut,
} from "./meleeRoster";

describe("meleePlayersMissing", () => {
	it("lets every field of at least four players start", () => {
		expect(meleePlayersMissing(4, 2)).toBe(0);
		expect(meleePlayersMissing(7, 2)).toBe(0);
		expect(meleePlayersMissing(8, 3)).toBe(0);
	});

	it("counts the players still needed to reach four", () => {
		expect(meleePlayersMissing(0, 2)).toBe(4);
		expect(meleePlayersMissing(1, 3)).toBe(3);
		expect(meleePlayersMissing(3, 2)).toBe(1);
	});

	it("ignores a live score until the match is finished", () => {
		expect(
			meleeRoundScored({
				matches: [{ status: "in_progress", score1: 9, score2: 4 }],
			}),
		).toBe(false);
	});
});

describe("meleeSittingOut", () => {
	it("never sits a player out", () => {
		expect(meleeSittingOut(2, 2)).toBe(0);
		expect(meleeSittingOut(7, 2)).toBe(0);
		expect(meleeSittingOut(7, 3)).toBe(0);
		expect(meleeSittingOut(1, 2)).toBe(0);
	});

	it("ignores a live score until the match is finished", () => {
		expect(
			meleeRoundScored({
				matches: [{ status: "in_progress", score1: 9, score2: 4 }],
			}),
		).toBe(false);
	});
});

describe("meleeRoundScored", () => {
	it("requires every match to have a decisive score", () => {
		expect(meleeRoundScored({ matches: [] })).toBe(false);
		expect(
			meleeRoundScored({
				matches: [
					{ status: "finished", score1: 13, score2: 7 },
					{ status: "finished", score1: 8, score2: 11 },
				],
			}),
		).toBe(true);
		expect(
			meleeRoundScored({
				matches: [
					{ status: "finished", score1: 13, score2: 7 },
					{ status: "finished", score1: null, score2: null },
				],
			}),
		).toBe(false);
		expect(
			meleeRoundScored({
				matches: [{ status: "finished", score1: 10, score2: 10 }],
			}),
		).toBe(false);
	});

	it("ignores a live score until the match is finished", () => {
		expect(
			meleeRoundScored({
				matches: [{ status: "in_progress", score1: 9, score2: 4 }],
			}),
		).toBe(false);
	});
});
