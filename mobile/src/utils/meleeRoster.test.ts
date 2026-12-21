import { describe, expect, it } from "vitest";
import { meleePlayersMissing, meleeSittingOut } from "./meleeRoster";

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
});

describe("meleeSittingOut", () => {
	it("never sits a player out", () => {
		expect(meleeSittingOut(2, 2)).toBe(0);
		expect(meleeSittingOut(7, 2)).toBe(0);
		expect(meleeSittingOut(7, 3)).toBe(0);
		expect(meleeSittingOut(1, 2)).toBe(0);
	});
});
