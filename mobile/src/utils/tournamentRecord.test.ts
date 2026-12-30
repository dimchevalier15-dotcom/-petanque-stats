/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import type {
	PlayerTournamentEntry,
	PlayerTournamentMatch,
	TournamentResultLevel,
} from "../models/PlayerTournamentRecord";
import type { TournamentTeamPlayer } from "../models/TournamentTeam";
import {
	filterEntries,
	frequentPartners,
	groupByPhase,
	headToHead,
	summarize,
} from "./tournamentRecord";

function player(id: number): TournamentTeamPlayer {
	return { id, firstName: "P", lastName: String(id), nickname: "", userId: null };
}

function match(
	scoreFor: number,
	scoreAgainst: number,
	opponents: number[] = [],
	partners: number[] = [],
): PlayerTournamentMatch {
	return {
		id: 1,
		system: "knockout",
		round: 1,
		playoffRound: null,
		scoreFor,
		scoreAgainst,
		opponents: opponents.map(player),
		partners: partners.map(player),
	};
}

function entry(
	level: TournamentResultLevel | null,
	overrides: Partial<PlayerTournamentEntry> = {},
): PlayerTournamentEntry {
	return {
		tournamentId: 1,
		name: "Cup",
		date: "2026-12-12",
		status: level === null ? "in_progress" : "finished",
		countsInStats: true,
		randomTeams: false,
		teamSize: 2,
		teamCount: 8,
		registration: "unofficial",
		participationCounted: true,
		viewerCanOpen: true,
		teammates: [],
		result: level === null ? null : { level, place: null, poolPlace: null },
		matches: [],
		...overrides,
	};
}

const superMelee = entry("winner", {
	countsInStats: false,
	randomTeams: true,
	teamSize: null,
	matches: [match(13, 0, [9])],
});

describe("tournamentRecord", () => {
	it("counts each tournament once, at the best level reached", () => {
		const summary = summarize([
			entry("winner", { matches: [match(13, 5), match(9, 13)] }),
			entry("third"),
			entry("quarter"),
			entry("round_of_16"),
			entry(null),
			superMelee,
		]);

		expect(summary).toMatchObject({
			tournaments: 5,
			wins: 1,
			podiums: 2,
			quarters: 1,
			roundsOf16: 1,
			won: 1,
			lost: 1,
			winRate: 50,
		});
	});

	it("shows no win rate without a decided match", () => {
		expect(summarize([]).winRate).toBeNull();
	});

	it("filters by season and team size", () => {
		const entries = [entry(null), entry(null, { date: "2025-05-01", teamSize: 3 })];

		const registrations = ["official", "unofficial"];
		expect(filterEntries(entries, { season: 2025, teamSize: null, registrations, showRefused: false })).toEqual([entries[1]]);
		expect(filterEntries(entries, { season: null, teamSize: 2, registrations, showRefused: false })).toEqual([entries[0]]);
		expect(filterEntries(entries, { season: null, teamSize: null, registrations, showRefused: false })).toEqual(entries);
	});

	it("hides unrecorded tournaments unless asked", () => {
		const entries = [entry(null), entry(null, { registration: "unrecorded" })];
		const filters = { season: null, teamSize: null, showRefused: false };

		expect(filterEntries(entries, { ...filters, registrations: ["official", "unofficial"] })).toEqual([entries[0]]);
		expect(filterEntries(entries, { ...filters, registrations: ["official", "unofficial", "unrecorded"] })).toEqual(entries);
	});

	it("hides tournaments the player says they did not play unless asked", () => {
		const entries = [entry(null), entry(null, { participationCounted: false, countsInStats: false })];
		const filters = { season: null, teamSize: null, registrations: ["official", "unofficial"] };

		expect(filterEntries(entries, { ...filters, showRefused: false })).toEqual([entries[0]]);
		expect(filterEntries(entries, { ...filters, showRefused: true })).toEqual(entries);
	});

	it("splits the matches played against and with the viewer", () => {
		const result = headToHead(
			[
				entry("third", {
					matches: [match(13, 2, [9]), match(5, 13, [9]), match(13, 1, [4], [9]), match(13, 1, [4])],
				}),
				superMelee,
			],
			9,
		);

		expect(result.against).toMatchObject({ won: 1, lost: 1 });
		expect(result.against.matches).toHaveLength(2);
		expect(result.together).toMatchObject({ won: 1, lost: 0 });
	});

	it("groups matches by phase in playing order", () => {
		const pool = match(13, 2);
		const final = { ...match(13, 4), playoffRound: "final" };

		const phases = groupByPhase([pool, pool, final]);

		expect(phases.map((phase) => [phase.system, phase.matches.length])).toEqual([
			[pool.system, 2],
			[null, 1],
		]);
	});

	it("counts unrecorded tournaments once they pass the filter", () => {
		expect(
			summarize([entry("winner", { registration: "unrecorded", countsInStats: false, matches: [match(13, 4)] })]),
		).toMatchObject({ tournaments: 1, wins: 1, won: 1 });
	});

	it("lists the three most frequent chosen partners", () => {
		const with2 = entry(null, { teammates: [player(2)], matches: [match(13, 1), match(1, 13)] });
		const partners = frequentPartners([
			with2,
			with2,
			entry(null, { teammates: [player(3)] }),
			entry(null, { teammates: [player(4)] }),
			entry(null, { teammates: [player(5)] }),
			entry(null, { teammates: [player(6)], randomTeams: true }),
		]);

		expect(partners.map((partner) => partner.player.id)).toEqual([2, 3, 4]);
		expect(partners[0]).toMatchObject({
			record: { tournaments: 2, won: 2, lost: 2 },
		});
	});
});
