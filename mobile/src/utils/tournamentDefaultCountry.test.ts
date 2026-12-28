/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import { countryIdFromClub } from "./tournamentDefaultCountry";

describe("countryIdFromClub", () => {
	const clubs = [
		{ id: 4, country: { id: 12 } },
		{ id: 7, country: { id: 3 } },
	];

	it("returns the country of the player's club", () => {
		expect(countryIdFromClub(7, clubs)).toBe(3);
	});

	it("returns null when the player has no club", () => {
		expect(countryIdFromClub(null, clubs)).toBeNull();
	});
});
