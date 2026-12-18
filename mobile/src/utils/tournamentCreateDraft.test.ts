import { describe, expect, it } from "vitest";
import { TOURNAMENT_FORMATS } from "../models/TournamentFormat";
import {
	applyTournamentFormat,
	emptyTournamentCreateDraft,
	firstCreateIssue,
	openCreateStep,
	tournamentCreatePayload,
	validateTournamentCreateStep,
	visibleFormatFields,
} from "./tournamentCreateDraft";

function readyDraft() {
	const draft = emptyTournamentCreateDraft();
	draft.name = "Open de club";
	draft.description = "Sur le terrain du stade";
	draft.admins = [{ id: 4, email: "orga@club.test" }];
	draft.rules = "  Maillot clair  ";
	return draft;
}

describe("visibleFormatFields", () => {
	it("shows only the fields of the selected format", () => {
		expect(visibleFormatFields("championship_single_playoffs_8")).toEqual([
			"pointsForWin",
			"noDraws",
			"fixedQualifiers",
		]);
		expect(visibleFormatFields("swiss_playoffs")).toEqual([
			"swissRounds",
			"playoffQualifiers",
		]);
		expect(visibleFormatFields("knockout")).toEqual(["byes"]);
		expect(visibleFormatFields("knockout_full_ranking")).toEqual([
			"fullRanking",
		]);
		expect(visibleFormatFields("iba_swiss")).toEqual(["swissRounds"]);
		expect(visibleFormatFields("masters")).toEqual(["masters"]);
		expect(visibleFormatFields("slovak_masters")).toEqual(["slovak"]);
		expect(visibleFormatFields("super_melee")).toEqual(["melee"]);
	});

	it("never offers a draw configuration", () => {
		for (const format of TOURNAMENT_FORMATS) {
			expect(visibleFormatFields(format)).not.toContain("drawsAllowed");
			expect(visibleFormatFields(format)).not.toContain("pointsForDraw");
		}
	});
});

describe("applyTournamentFormat", () => {
	it("drops settings that do not belong to the new format", () => {
		const draft = applyTournamentFormat(readyDraft(), "swiss_playoffs");
		draft.swissRounds = 6;
		draft.playoffQualifiers = 4;
		draft.pointsForWin = 3;

		const knockout = applyTournamentFormat(draft, "knockout");
		expect(knockout.swissRounds).toBeNull();
		expect(knockout.playoffQualifiers).toBeNull();
		expect(knockout.pointsForWin).toBe(1);
		expect(knockout.name).toBe("Open de club");
		expect(knockout.rules).toBe("  Maillot clair  ");

		const swiss = applyTournamentFormat(knockout, "iba_swiss");
		expect(swiss.swissRounds).toBe(5);
		expect(swiss.playoffQualifiers).toBeNull();
	});

	it("keeps Swiss rounds when the next format still uses them", () => {
		const swiss = applyTournamentFormat(readyDraft(), "swiss_playoffs");
		swiss.swissRounds = 7;
		swiss.playoffQualifiers = 16;
		const iba = applyTournamentFormat(swiss, "iba_swiss");
		expect(iba.swissRounds).toBe(7);
		expect(iba.playoffQualifiers).toBeNull();
	});
});

describe("validateTournamentCreateStep", () => {
	it("requires a name and an administrator before the team sizes", () => {
		const draft = emptyTournamentCreateDraft();
		expect(validateTournamentCreateStep("general", draft)).toBe("name");
		draft.name = "Coupe";
		expect(validateTournamentCreateStep("general", draft)).toBe("admins");
		draft.admins = [{ id: 1, email: "a@b.c" }];
		expect(validateTournamentCreateStep("general", draft)).toBeNull();
		draft.maxPlayers = 1;
		draft.minPlayers = 2;
		expect(validateTournamentCreateStep("format", draft)).toBe("players");
	});

	it("rejects Swiss rounds and playoff qualifiers outside the allowed values", () => {
		const swiss = applyTournamentFormat(readyDraft(), "swiss_playoffs");
		swiss.swissRounds = 0;
		expect(validateTournamentCreateStep("format", swiss)).toBe("swissRounds");
		swiss.swissRounds = 21;
		expect(validateTournamentCreateStep("format", swiss)).toBe("swissRounds");
		swiss.swissRounds = 4;
		swiss.playoffQualifiers = 6;
		expect(validateTournamentCreateStep("format", swiss)).toBe("qualifiers");
		swiss.playoffQualifiers = 8;
		expect(validateTournamentCreateStep("format", swiss)).toBeNull();
	});

	it("accepts knockout formats without extra numbers", () => {
		const knockout = applyTournamentFormat(readyDraft(), "knockout");
		expect(validateTournamentCreateStep("format", knockout)).toBeNull();
		const full = applyTournamentFormat(
			readyDraft(),
			"knockout_full_ranking",
		);
		expect(validateTournamentCreateStep("format", full)).toBeNull();
	});
});

describe("openCreateStep", () => {
	it("keeps the entered values while moving between steps", () => {
		let draft = readyDraft();
		draft = applyTournamentFormat(draft, "swiss_playoffs");
		draft.swissRounds = 6;
		draft.playoffQualifiers = 4;
		draft.numberOfLanes = 8;
		draft.excludedText = "5, 8";

		let step = 0;
		let furthest = 0;
		for (const target of [1, 2, 3, 4, 5]) {
			const opened = openCreateStep(draft, step, target, furthest);
			expect(opened.issue).toBeNull();
			step = opened.step;
			furthest = Math.max(furthest, step);
		}
		expect(step).toBe(5);
		expect(draft.name).toBe("Open de club");
		expect(draft.swissRounds).toBe(6);
		expect(draft.playoffQualifiers).toBe(4);
		expect(draft.excludedText).toBe("5, 8");

		const back = openCreateStep(draft, step, 1, furthest);
		expect(back.step).toBe(1);
		expect(draft.rules).toBe("  Maillot clair  ");
		const review = openCreateStep(draft, back.step, 5, furthest);
		expect(review.step).toBe(5);
		expect(review.issue).toBeNull();
	});

	it("blocks the jump when an earlier step becomes invalid", () => {
		const draft = readyDraft();
		draft.name = " ";
		const opened = openCreateStep(draft, 0, 5, 5);
		expect(opened.step).toBe(0);
		expect(opened.issue).toBe("name");
	});
});

describe("tournamentCreatePayload", () => {
	it("persists the rules and omits draw settings for every format", () => {
		const championship = tournamentCreatePayload(readyDraft());
		expect(championship.drawsAllowed).toBe(false);
		expect(championship.pointsForDraw).toBe(0);
		expect(championship.format).toBe("championship_single_playoffs_8");
		expect(championship.playoffQualifiers).toBe(8);
		expect(championship.swissRounds).toBeNull();
		expect(championship.rules).toBe("Maillot clair");

		const knockout = tournamentCreatePayload(
			applyTournamentFormat(readyDraft(), "knockout_full_ranking"),
		);
		expect(knockout.drawsAllowed).toBe(false);
		expect(knockout.pointsForDraw).toBe(0);
		expect(knockout.pointsForWin).toBe(1);
		expect(knockout.swissRounds).toBeNull();
		expect(knockout.playoffQualifiers).toBeNull();

		const blankRules = readyDraft();
		blankRules.rules = "   ";
		expect(tournamentCreatePayload(blankRules).rules).toBeNull();
		expect(firstCreateIssue(readyDraft())).toBeNull();
	});

	it("stores Slovak Masters settings and rejects a knockout that is not a power of two", () => {
		const women = applyTournamentFormat(readyDraft(), "slovak_masters");
		expect(women.slovakGroupCount).toBe(1);
		expect(women.slovakTeamsPerGroup).toBe(8);
		expect(women.slovakQualifiersPerGroup).toBe(4);
		expect(validateTournamentCreateStep("format", women)).toBeNull();
		const payload = tournamentCreatePayload(women);
		expect(payload.format).toBe("slovak_masters");
		expect(payload.slovakGroupCount).toBe(1);
		expect(payload.slovakQualifiersPerGroup).toBe(4);
		expect(payload.slovakDistribution).toBe("fixed_seeding");
		expect(payload.swissRounds).toBeNull();
		expect(payload.playoffQualifiers).toBeNull();

		const men = { ...women, slovakGroupCount: 2, slovakQualifiersPerGroup: 2 };
		expect(validateTournamentCreateStep("format", men)).toBeNull();
		const uneven = { ...women, slovakGroupCount: 2, slovakQualifiersPerGroup: 3 };
		expect(validateTournamentCreateStep("format", uneven)).toBe("slovak");

		const championship = tournamentCreatePayload(readyDraft());
		expect(championship.slovakGroupCount).toBeNull();
		expect(championship.slovakDistribution).toBeNull();
		expect(championship.meleeRounds).toBeNull();
	});

	it("stores Super Mêlée composition and round count", () => {
		const melee = applyTournamentFormat(readyDraft(), "super_melee");
		melee.meleeTeamSize = 3;
		melee.meleeRounds = 6;
		melee.minPlayers = 9;
		melee.maxPlayers = 1;
		expect(validateTournamentCreateStep("format", melee)).toBeNull();
		const payload = tournamentCreatePayload(melee);
		expect(payload.format).toBe("super_melee");
		expect(payload.minPlayersPerTeam).toBe(3);
		expect(payload.maxPlayersPerTeam).toBe(3);
		expect(payload.meleeRounds).toBe(6);
		expect(payload.swissRounds).toBeNull();
		expect(validateTournamentCreateStep("format", { ...melee, meleeRounds: 0 })).toBe("melee");
		expect(validateTournamentCreateStep("format", { ...melee, meleeTeamSize: 4 as 2 })).toBe("melee");
	});
});
