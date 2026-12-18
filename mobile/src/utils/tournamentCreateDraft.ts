import type { CreateTournamentRequest } from "../dto/tournament/CreateTournamentRequest";
import type {
	TournamentCreateDraft,
	TournamentCreateIssue,
	TournamentCreateStep,
	TournamentFormatField,
} from "../models/TournamentCreateDraft";
import { TOURNAMENT_CREATE_STEPS } from "../models/TournamentCreateDraft";
import {
	CHAMPIONSHIP_FORMAT,
	CHAMPIONSHIP_PLAYOFF_QUALIFIERS,
	formatUsesSwissRounds,
	formatUsesWinPoints,
	isSlovakKnockoutSize,
	PLAYOFF_QUALIFIER_OPTIONS,
	slovakQualifiedCount,
	MELEE_ROUNDS_MAX,
	MELEE_ROUNDS_MIN,
	SWISS_ROUNDS_MAX,
	SWISS_ROUNDS_MIN,
	TOURNAMENT_RULES_MAX,
	type TournamentFormatId,
} from "../models/TournamentFormat";
import { parseLaneNumbers } from "./tournamentLanes";

export function emptyTournamentCreateDraft(): TournamentCreateDraft {
	return {
		name: "",
		description: "",
		admins: [],
		minPlayers: 2,
		maxPlayers: 3,
		format: CHAMPIONSHIP_FORMAT,
		pointsForWin: 1,
		swissRounds: null,
		playoffQualifiers: null,
		slovakGroupCount: 1,
		slovakTeamsPerGroup: 8,
		slovakQualifiersPerGroup: 4,
		slovakDistribution: "fixed_seeding",
		meleeTeamSize: 2,
		meleeRounds: null,
		numberOfLanes: 8,
		excludedText: "",
		startsAt: "",
		endsAt: "",
		rules: "",
		teams: [],
	};
}

export function visibleFormatFields(
	format: TournamentFormatId,
): readonly TournamentFormatField[] {
	switch (format) {
		case "championship_single_playoffs_8":
			return ["pointsForWin", "noDraws", "fixedQualifiers"];
		case "swiss_playoffs":
			return ["swissRounds", "playoffQualifiers"];
		case "knockout":
			return ["byes"];
		case "knockout_full_ranking":
			return ["fullRanking"];
		case "iba_swiss":
			return ["swissRounds"];
		case "masters":
			return ["masters"];
		case "slovak_masters":
			return ["slovak"];
		case "super_melee":
			return ["melee"];
	}
}

export function applyTournamentFormat(
	draft: TournamentCreateDraft,
	format: TournamentFormatId,
): TournamentCreateDraft {
	const next: TournamentCreateDraft = { ...draft, format };
	if (!formatUsesSwissRounds(format)) {
		next.swissRounds = null;
	} else if (next.swissRounds === null) {
		next.swissRounds = 5;
	}
	if (format === "swiss_playoffs") {
		if (
			next.playoffQualifiers === null ||
			!isPlayoffQualifier(next.playoffQualifiers)
		) {
			next.playoffQualifiers = CHAMPIONSHIP_PLAYOFF_QUALIFIERS;
		}
	} else {
		next.playoffQualifiers = null;
	}
	if (!formatUsesWinPoints(format)) {
		next.pointsForWin = 1;
	}
	if (format === "super_melee") {
		if (next.meleeTeamSize !== 2 && next.meleeTeamSize !== 3) {
			next.meleeTeamSize = 2;
		}
		if (
			next.meleeRounds === null ||
			!isIntInRange(next.meleeRounds, MELEE_ROUNDS_MIN, MELEE_ROUNDS_MAX)
		) {
			next.meleeRounds = 5;
		}
	}
	if (format === "slovak_masters") {
		if (!Number.isInteger(next.slovakGroupCount) || next.slovakGroupCount < 1) {
			next.slovakGroupCount = 1;
		}
		if (!Number.isInteger(next.slovakTeamsPerGroup) || next.slovakTeamsPerGroup < 2) {
			next.slovakTeamsPerGroup = 8;
		}
		if (!Number.isInteger(next.slovakQualifiersPerGroup) || next.slovakQualifiersPerGroup < 1) {
			next.slovakQualifiersPerGroup = 4;
		}
	}
	return next;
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
	const format = draft.format;
	return {
		name: draft.name.trim(),
		description: trimToNull(draft.description),
		administratorUserIds: draft.admins.map((admin) => admin.id),
		minPlayersPerTeam: format === "super_melee" ? draft.meleeTeamSize : draft.minPlayers,
		maxPlayersPerTeam: format === "super_melee" ? draft.meleeTeamSize : draft.maxPlayers,
		pointsForWin: formatUsesWinPoints(format) ? draft.pointsForWin : 1,
		pointsForDraw: 0,
		drawsAllowed: false,
		numberOfLanes: draft.numberOfLanes,
		excludedLaneNumbers: parseLaneNumbers(draft.excludedText),
		startsAt: draft.startsAt || null,
		endsAt: draft.endsAt || null,
		format,
		swissRounds: formatUsesSwissRounds(format) ? draft.swissRounds : null,
		playoffQualifiers:
			format === "swiss_playoffs"
				? draft.playoffQualifiers
				: format === CHAMPIONSHIP_FORMAT
					? CHAMPIONSHIP_PLAYOFF_QUALIFIERS
					: null,
		slovakGroupCount: format === "slovak_masters" ? draft.slovakGroupCount : null,
		slovakTeamsPerGroup: format === "slovak_masters" ? draft.slovakTeamsPerGroup : null,
		slovakQualifiersPerGroup:
			format === "slovak_masters" ? draft.slovakQualifiersPerGroup : null,
		slovakDistribution: format === "slovak_masters" ? draft.slovakDistribution : null,
		meleeRounds: format === "super_melee" ? draft.meleeRounds : null,
		rules: trimToNull(draft.rules),
	};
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
	if (draft.startsAt && draft.endsAt && draft.endsAt < draft.startsAt) {
		return "dates";
	}
	return null;
}

function validateFormat(
	draft: TournamentCreateDraft,
): TournamentCreateIssue | null {
	if (
		formatUsesWinPoints(draft.format) &&
		!isIntInRange(draft.pointsForWin, 0, 20)
	) {
		return "points";
	}
	if (
		formatUsesSwissRounds(draft.format) &&
		(draft.swissRounds === null ||
			!isIntInRange(draft.swissRounds, SWISS_ROUNDS_MIN, SWISS_ROUNDS_MAX))
	) {
		return "swissRounds";
	}
	if (
		draft.format === "swiss_playoffs" &&
		(draft.playoffQualifiers === null ||
			!isPlayoffQualifier(draft.playoffQualifiers))
	) {
		return "qualifiers";
	}
	if (draft.format === "slovak_masters" && !isCoherentSlovakDraft(draft)) {
		return "slovak";
	}
	if (
		draft.format !== "super_melee" &&
		(!isIntInRange(draft.minPlayers, 1, 10) ||
			!isIntInRange(draft.maxPlayers, 1, 10) ||
			draft.maxPlayers < draft.minPlayers)
	) {
		return "players";
	}
	if (
		draft.format === "super_melee" &&
		(draft.meleeRounds === null ||
			!isIntInRange(draft.meleeRounds, MELEE_ROUNDS_MIN, MELEE_ROUNDS_MAX) ||
			(draft.meleeTeamSize !== 2 && draft.meleeTeamSize !== 3))
	) {
		return "melee";
	}
	return null;
}

function isCoherentSlovakDraft(draft: TournamentCreateDraft): boolean {
	return (
		isIntInRange(draft.slovakGroupCount, 1, 16) &&
		isIntInRange(draft.slovakTeamsPerGroup, 2, 16) &&
		isIntInRange(draft.slovakQualifiersPerGroup, 1, draft.slovakTeamsPerGroup - 1) &&
		isSlovakKnockoutSize(
			slovakQualifiedCount(draft.slovakGroupCount, draft.slovakQualifiersPerGroup),
		) &&
		(draft.slovakDistribution === "fixed_seeding" || draft.slovakDistribution === "random")
	);
}

function validateLanes(draft: TournamentCreateDraft): TournamentCreateIssue | null {
	if (!isIntInRange(draft.numberOfLanes, 1, 40)) {
		return "lanes";
	}
	return null;
}

function isPlayoffQualifier(value: number): boolean {
	return (PLAYOFF_QUALIFIER_OPTIONS as readonly number[]).includes(value);
}

function isIntInRange(value: number, min: number, max: number): boolean {
	return Number.isInteger(value) && value >= min && value <= max;
}

function trimToNull(value: string): string | null {
	const trimmed = value.trim();
	return trimmed === "" ? null : trimmed;
}
