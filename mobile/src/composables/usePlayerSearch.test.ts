/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import type { Player } from "../models/Player";
import { playerToSearchOptionWithBlock } from "./usePlayerSearch";

const player = (id: number): Player => ({
	id,
	firstName: "Jean",
	lastName: "Dupont",
	nickname: "",
});

describe("playerToSearchOptionWithBlock", () => {
	it("marks blocked players and appends a short hint", () => {
		const blocked = new Set([2]);
		expect(
			playerToSearchOptionWithBlock(player(1), blocked, "déjà inscrit"),
		).toEqual({
			id: 1,
			label: "Jean Dupont",
		});
		expect(
			playerToSearchOptionWithBlock(player(2), blocked, "déjà inscrit"),
		).toEqual({
			id: 2,
			label: "Jean Dupont (déjà inscrit)",
			disabled: true,
		});
	});
});