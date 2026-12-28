/**
 * @vitest-environment node
 */
import { describe, expect, it } from "vitest";
import { emptyTournamentCreateDraft } from "./tournamentCreateDraft";
import {
	applyStageSystem,
	firstCreateIssue,
	optionsForStage,
	tournamentCreatePayload,
} from "./tournamentCreateDraft";

function readyDraft() {
	const draft = emptyTournamentCreateDraft();
	draft.name = "Coupe";
	draft.admins = [{ id: 1, email: "a@b.c" }];
	draft.countryId = 1;
	return draft;
}

describe("stage dropdowns", () => {
	it("opens a second dropdown after the default first stage", () => {
		const draft = emptyTournamentCreateDraft();
		expect(draft.stages[0]?.system).toBe("round_robin");
		expect(draft.stages).toHaveLength(2);
		expect(draft.stages[1]?.system).toBe("");
	});

	it("filters the next system from the previous one", () => {
		const draft = applyStageSystem(readyDraft(), 0, "round_robin");
		expect(optionsForStage(draft, 1)).toContain("knockout");
		expect(optionsForStage(draft, 1)).not.toContain("round_robin");
		expect(optionsForStage(draft, 1)).not.toContain("melee");
	});

	it("requires a follower after mêlée", () => {
		const draft = applyStageSystem(readyDraft(), 0, "melee");
		expect(firstCreateIssue(draft)?.issue).toBe("stages");
		const next = applyStageSystem(draft, 1, "knockout");
		expect(firstCreateIssue(next)).toBeNull();
	});

	it("sends successive stages", () => {
		const draft = applyStageSystem(
			applyStageSystem(readyDraft(), 0, "swiss"),
			1,
			"knockout",
		);
		const payload = tournamentCreatePayload(draft);
		expect(payload.stages.map((stage) => stage.system)).toEqual(["swiss", "knockout"]);
		expect(payload.stages[0].settings.rounds).toBe(5);
		expect(payload.stages[0].settings.qualifiers).toBe(4);
		expect(payload.stages[0].settings.tieBreak).toBe("buchholz");
		expect(payload.stages[1].settings.thirdPlaceMatch).toBe(true);
	});

	it("sends the third-place match only for a knockout finish", () => {
		const groupsOnly = readyDraft();
		expect(tournamentCreatePayload(groupsOnly).stages[0].settings.thirdPlaceMatch).toBeUndefined();

		const draft = applyStageSystem(readyDraft(), 1, "knockout");
		expect(tournamentCreatePayload(draft).stages[1].settings.thirdPlaceMatch).toBe(true);

		draft.stages[1].thirdPlaceMatch = false;
		const payload = tournamentCreatePayload(draft);
		expect(payload.stages.map((stage) => stage.system)).toEqual(["round_robin", "knockout"]);
		expect(payload.stages[1].settings.thirdPlaceMatch).toBe(false);
	});

	it("requires a country on the general step", () => {
		const draft = readyDraft();
		draft.countryId = null;
		expect(firstCreateIssue(draft)?.issue).toBe("country");
	});

	it("sends the selected country", () => {
		const draft = readyDraft();
		draft.countryId = 8;
		expect(tournamentCreatePayload(draft).countryId).toBe(8);
	});
});
