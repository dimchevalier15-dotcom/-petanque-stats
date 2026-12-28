/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import type { TournamentSummary } from "../models/TournamentSummary";
import {
	filterTournamentsForList,
	groupTournamentsForList,
	tournamentHiddenFromList,
	tournamentListDate,
} from "./tournamentList";

function tournament(
	overrides: Partial<TournamentSummary> & Pick<TournamentSummary, "id">,
): TournamentSummary {
	return {
		name: `T${overrides.id}`,
		description: null,
		status: "upcoming",
		format: "swiss",
		startsAt: null,
		endsAt: null,
		createdAt: "2026-01-01T00:00:00+00:00",
		viewerIsAdmin: false,
		viewerParticipationCounted: true,
		...overrides,
	};
}

describe("tournamentListDate", () => {
	it("prefers the start date, then the end date, then creation", () => {
		expect(
			tournamentListDate(
				tournament({
					id: 1,
					startsAt: "2026-06-01",
					endsAt: "2026-06-02",
					createdAt: "2026-01-01T00:00:00+00:00",
				}),
			),
		).toBe("2026-06-01");
		expect(
			tournamentListDate(
				tournament({
					id: 2,
					endsAt: "2026-06-02",
					createdAt: "2026-01-01T00:00:00+00:00",
				}),
			),
		).toBe("2026-06-02");
		expect(
			tournamentListDate(
				tournament({
					id: 3,
					createdAt: "2026-01-01T00:00:00+00:00",
				}),
			),
		).toBe("2026-01-01T00:00:00+00:00");
	});
});

describe("tournamentHiddenFromList", () => {
	it("hides only when the player refused participation and is not an admin", () => {
		expect(
			tournamentHiddenFromList(
				tournament({ id: 1, viewerParticipationCounted: false }),
			),
		).toBe(true);
		expect(
			tournamentHiddenFromList(
				tournament({
					id: 2,
					viewerIsAdmin: true,
					viewerParticipationCounted: false,
				}),
			),
		).toBe(false);
		expect(
			tournamentHiddenFromList(
				tournament({ id: 3, viewerParticipationCounted: true }),
			),
		).toBe(false);
	});
});

describe("filterTournamentsForList", () => {
	it("switches between the default list and excluded-only", () => {
		const items = [
			tournament({ id: 1, viewerParticipationCounted: true }),
			tournament({ id: 2, viewerParticipationCounted: false }),
		];

		expect(filterTournamentsForList(items, "default").map((item) => item.id)).toEqual([1]);
		expect(filterTournamentsForList(items, "excluded").map((item) => item.id)).toEqual([2]);
	});
});

describe("groupTournamentsForList", () => {
	it("leaves out empty sections", () => {
		const grouped = groupTournamentsForList([
			tournament({ id: 1, status: "finished" }),
		]);

		expect(grouped.map((section) => section.status)).toEqual(["finished"]);
	});

	it("orders in progress, upcoming, finished and sorts each by the list date", () => {
		const grouped = groupTournamentsForList([
			tournament({
				id: 1,
				status: "finished",
				startsAt: "2026-03-01",
			}),
			tournament({
				id: 2,
				status: "in_progress",
				startsAt: "2026-05-10",
			}),
			tournament({
				id: 3,
				status: "upcoming",
				endsAt: "2026-04-01",
			}),
			tournament({
				id: 4,
				status: "finished",
				createdAt: "2026-08-01T12:00:00+00:00",
			}),
			tournament({
				id: 5,
				status: "upcoming",
				startsAt: "2026-04-15",
			}),
			tournament({
				id: 6,
				status: "finished",
				startsAt: "2026-07-01",
			}),
		]);

		expect(
			grouped.map((section) => [
				section.status,
				section.tournaments.map((item) => item.id),
			]),
		).toEqual([
			["in_progress", [2]],
			["upcoming", [3, 5]],
			["finished", [4, 6, 1]],
		]);
	});
});
