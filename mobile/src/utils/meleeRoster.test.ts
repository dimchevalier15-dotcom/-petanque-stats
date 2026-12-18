import { describe, expect, it } from "vitest";
import { meleePlayersMissing, meleeSittingOut } from "./meleeRoster";

describe("meleePlayersMissing", () => {
	it("lets every field of at least two players start", () => {
		expect(meleePlayersMissing(2, 2)).toBe(0);
		expect(meleePlayersMissing(3, 3)).toBe(0);
		expect(meleePlayersMissing(7, 2)).toBe(0);
		expect(meleePlayersMissing(8, 3)).toBe(0);
	});

	it("counts the players still needed for a one against one", () => {
		expect(meleePlayersMissing(0, 2)).toBe(2);
		expect(meleePlayersMissing(1, 3)).toBe(1);
	});
});

describe("meleeSittingOut", () => {
	it("sits nobody out once a match can be formed", () => {
		expect(meleeSittingOut(2, 2)).toBe(0);
		expect(meleeSittingOut(7, 2)).toBe(0);
		expect(meleeSittingOut(7, 3)).toBe(0);
		expect(meleeSittingOut(1, 2)).toBe(1);
	});
});
