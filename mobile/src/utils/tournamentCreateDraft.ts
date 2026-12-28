import type { CreateTournamentRequest } from "../dto/tournament/CreateTournamentRequest";
import type {
	TournamentCreateDraft,
	TournamentCreateIssue,
	TournamentCreateStep,
	TournamentStageDraft,
} from "../models/TournamentCreateDraft";
import { TOURNAMENT_CREATE_STEPS } from "../models/TournamentCreateDraft";
import {
	MELEE_ROUNDS_MAX,
	MELEE_ROUNDS_MIN,
	SWISS_ROUNDS_MAX,
	SWISS_ROUNDS_MIN,
	TOURNAMENT_RULES_MAX,
	type TournamentSystemId,
	isTournamentSystemId,
	stageFollowers,
	usesIndividualRoster,
} from "../models/TournamentFormat";
import { DEFAULT_TOURNAMENT_REGISTRATION } from "../models/TournamentRegistration";
import { parseLaneNumbers } from "./tournamentLanes";

export function emptyStageDraft(): TournamentStageDraft {
	return {
		system: "",
		rounds: 5,
		qualifiers: 4,
		tieBreak: "buchholz",
		groupCount: 1,
		qualifiersPerGroup: 2,
		distribution: "fixed_seeding",
		teamSize: 2,
		thirdPlaceMatch: true,
	};
}

export function emptyTournamentCreateDraft(): TournamentCreateDraft {
	return applyStageSystem(
		{
			name: "",
			description: "",
			admins: [],
			minPlayers: 2,
			maxPlayers: 3,
			stages: [emptyStageDraft()],
			numberOfLanes: 8,
			excludedText: "",
			startsAt: "",
			endsAt: "",
			rules: "",
			registration: DEFAULT_TOURNAMENT_REGISTRATION,
			countryId: null,
			teams: [],
		},
		0,
		"round_robin",
	);
}

export function selectedSystems(draft: TournamentCreateDraft): TournamentSystemId[] {
	return draft.stages
		.map((stage) => stage.system)
		.filter((system): system is TournamentSystemId => isTournamentSystemId(system));
}

export function firstSystem(draft: TournamentCreateDraft): TournamentSystemId | null {
	const system = draft.stages[0]?.system ?? "";
	return isTournamentSystemId(system) ? system : null;
}

export function optionsForStage(
	draft: TournamentCreateDraft,
	index: number,
): readonly TournamentSystemId[] {
	if (index === 0) {
		return stageFollowers(null);
	}
	const previous = draft.stages[index - 1]?.system ?? "";
	if (!isTournamentSystemId(previous)) {
		return [];
	}
	return stageFollowers(previous);
}

export function applyStageSystem(
	draft: TournamentCreateDraft,
	index: number,
	system: TournamentSystemId | "",
): TournamentCreateDraft {
	const stages = draft.stages.slice(0, index + 1).map((stage) => ({ ...stage }));
	while (stages.length <= index) {
		stages.push(emptyStageDraft());
	}
	stages[index] = { ...emptyStageDraft(), ...stages[index], system };
	const followers = system === "" ? [] : stageFollowers(system);
	if (followers.length > 0 && stages.length < 3 && stages.length === index + 1) {
		stages.push(emptyStageDraft());
	}
	return { ...draft, stages };
}

export function validateTournamentCreateStep(
	step: TournamentCreateStep,
	draft: TournamentCreateDraft,
): TournamentCreateIssue | null {
	switch (step) {
		case "general":
			return validateGeneral(draft);
		case "format":
			return validateFormat(draft);
		case "lanes":
			return validateLanes(draft);
		case "rules":
			return draft.rules.trim().length > TOURNAMENT_RULES_MAX ? "rules" : null;
		case "teams":
			return null;
		case "review":
			return null;
	}
}

export function openCreateStep(
	draft: TournamentCreateDraft,
	current: number,
	target: number,
	furthest: number,
): { step: number; issue: TournamentCreateIssue | null } {
	const last = TOURNAMENT_CREATE_STEPS.length - 1;
	const bounded = Math.min(Math.max(target, 0), last);
	if (bounded > furthest + 1) {
		return { step: current, issue: null };
	}
	if (bounded <= current) {
		return { step: bounded, issue: null };
	}
	for (let index = 0; index < bounded; index += 1) {
		const issue = validateTournamentCreateStep(
			TOURNAMENT_CREATE_STEPS[index],
			draft,
		);
		if (issue) {
			return { step: index, issue };
		}
	}
	return { step: bounded, issue: null };
}

export function firstCreateIssue(draft: TournamentCreateDraft): {
	step: number;
	issue: TournamentCreateIssue;
} | null {
	for (let index = 0; index < TOURNAMENT_CREATE_STEPS.length; index += 1) {
		const issue = validateTournamentCreateStep(
			TOURNAMENT_CREATE_STEPS[index],
			draft,
		);
		if (issue) {
			return { step: index, issue };
		}
	}
	return null;
}

export function tournamentCreatePayload(
	draft: TournamentCreateDraft,
): CreateTournamentRequest {
	const systems = selectedSystems(draft);
	const individual = systems[0] !== undefined && usesIndividualRoster(systems[0]);
	const teamSize = draft.stages[0]?.teamSize ?? 2;
	return {
		name: draft.name.trim(),
		description: trimToNull(draft.description),
		administratorUserIds: draft.admins.map((admin) => admin.id),
		minPlayersPerTeam: individual ? teamSize : draft.minPlayers,
		maxPlayersPerTeam: individual ? teamSize : draft.maxPlayers,
		pointsForWin: 1,
		pointsForDraw: 0,
		drawsAllowed: false,
		numberOfLanes: draft.numberOfLanes,
		excludedLaneNumbers: parseLaneNumbers(draft.excludedText),
		startsAt: draft.startsAt || null,
		endsAt: draft.endsAt || null,
		stages: systems.map((system, index) => ({
			system,
			settings: stageSettings(draft.stages[index], system, index < systems.length - 1),
		})),
		rules: trimToNull(draft.rules),
		registration: draft.registration,
		countryId: draft.countryId ?? 0,
	};
}

function stageSettings(
	stage: TournamentStageDraft,
	system: TournamentSystemId,
	hasNext: boolean,
): Record<string, number | string | boolean> {
	if (system === "swiss") {
		const settings = { rounds: stage.rounds ?? 5, tieBreak: stage.tieBreak };
		return hasNext
			? { ...settings, qualifiers: stage.qualifiers ?? 4 }
			: settings;
	}
	if (system === "round_robin") {
		return hasNext
			? {
					groupCount: stage.groupCount,
					qualifiersPerGroup: stage.qualifiersPerGroup,
					distribution: stage.distribution,
				}
			: { groupCount: stage.groupCount, distribution: stage.distribution };
	}
	if (system === "double_elim_pools") {
		return {
			distribution: stage.distribution,
			qualifiersPerGroup: hasNext ? stage.qualifiersPerGroup : 2,
		};
	}
	if (system === "melee") {
		return { teamSize: stage.teamSize };
	}
	if (system === "super_melee") {
		return { teamSize: stage.teamSize, rounds: stage.rounds ?? 5 };
	}
	if (system === "knockout") {
		return { thirdPlaceMatch: stage.thirdPlaceMatch };
	}
	return {};
}

function validateGeneral(
	draft: TournamentCreateDraft,
): TournamentCreateIssue | null {
	const name = draft.name.trim();
	if (name.length < 1 || name.length > 120) {
		return "name";
	}
	if (draft.description.trim().length > 2000) {
		return "description";
	}
	if (draft.admins.length < 1) {
		return "admins";
	}
	if (draft.countryId === null) {
		return "country";
	}
	if (draft.startsAt && draft.endsAt && draft.endsAt < draft.startsAt) {
		return "dates";
	}
	return null;
}

function validateFormat(
	draft: TournamentCreateDraft,
): TournamentCreateIssue | null {
	const systems = selectedSystems(draft);
	if (systems.length < 1) {
		return "stages";
	}
	if (systems[0] === "melee" && systems.length < 2) {
		return "stages";
	}
	if (systems[0] === "super_melee" && systems.length !== 1) {
		return "stages";
	}
	for (let index = 1; index < systems.length; index += 1) {
		if (!stageFollowers(systems[index - 1]).includes(systems[index])) {
			return "stages";
		}
	}
	for (let index = 0; index < systems.length; index += 1) {
		const issue = validateStage(draft.stages[index], systems[index], index < systems.length - 1);
		if (issue) {
			return issue;
		}
	}
	const first = systems[0];
	if (
		!usesIndividualRoster(first) &&
		(!isIntInRange(draft.minPlayers, 1, 10) ||
			!isIntInRange(draft.maxPlayers, 1, 10) ||
			draft.maxPlayers < draft.minPlayers)
	) {
		return "players";
	}
	return null;
}

function validateStage(
	stage: TournamentStageDraft,
	system: TournamentSystemId,
	hasNext: boolean,
): TournamentCreateIssue | null {
	if (system === "swiss") {
		if (stage.rounds === null || !isIntInRange(stage.rounds, SWISS_ROUNDS_MIN, SWISS_ROUNDS_MAX)) {
			return "swissRounds";
		}
		if (hasNext && (stage.qualifiers === null || stage.qualifiers < 2)) {
			return "qualifiers";
		}
	}
	if (system === "round_robin") {
		if (!isIntInRange(stage.groupCount, 1, 16)) {
			return "stages";
		}
		if (hasNext && !isIntInRange(stage.qualifiersPerGroup, 1, 15)) {
			return "qualifiers";
		}
	}
	if (system === "double_elim_pools" && hasNext && !isIntInRange(stage.qualifiersPerGroup, 1, 3)) {
		return "qualifiers";
	}
	if (system === "super_melee") {
		if (stage.rounds === null || !isIntInRange(stage.rounds, MELEE_ROUNDS_MIN, MELEE_ROUNDS_MAX)) {
			return "melee";
		}
	}
	if ((system === "melee" || system === "super_melee") && stage.teamSize !== 2 && stage.teamSize !== 3) {
		return "melee";
	}
	return null;
}

function validateLanes(draft: TournamentCreateDraft): TournamentCreateIssue | null {
	if (!isIntInRange(draft.numberOfLanes, 1, 40)) {
		return "lanes";
	}
	return null;
}

function isIntInRange(value: number, min: number, max: number): boolean {
	return Number.isInteger(value) && value >= min && value <= max;
}

function trimToNull(value: string): string | null {
	const trimmed = value.trim();
	return trimmed === "" ? null : trimmed;
}
