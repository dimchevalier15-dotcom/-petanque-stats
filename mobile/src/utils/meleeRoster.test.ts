import { describe, expect, it } from "vitest";
import { meleePlayersMissing } from "./meleeRoster";

describe("meleePlayersMissing", () => {
	it("accepts complete doublette and triplette fields", () => {
		expect(meleePlayersMissing(8, 2)).toBe(0);
		expect(meleePlayersMissing(12, 3)).toBe(0);
	});

	it("counts the players still needed to complete the matches", () => {
		expect(meleePlayersMissing(5, 2)).toBe(3);
		expect(meleePlayersMissing(4, 3)).toBe(2);
		expect(meleePlayersMissing(0, 2)).toBe(4);
		expect(meleePlayersMissing(1, 3)).toBe(5);
	});
});
