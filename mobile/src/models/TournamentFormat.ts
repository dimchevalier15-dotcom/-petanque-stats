export const TOURNAMENT_SYSTEMS = [
	"round_robin",
	"double_elim_pools",
	"swiss",
	"knockout",
	"double_elimination",
	"abcd",
	"super_melee",
	"melee",
] as const;

export type TournamentSystemId = (typeof TOURNAMENT_SYSTEMS)[number];

export const TOURNAMENT_FORMATS = TOURNAMENT_SYSTEMS;

export type TournamentFormatId = TournamentSystemId;

export const SWISS_ROUNDS_MIN = 1;

export const SWISS_ROUNDS_MAX = 20;

export const MELEE_ROUNDS_MIN = 1;

export const MELEE_ROUNDS_MAX = 30;

export const MELEE_TEAM_SIZES = [2, 3] as const;

export const TOURNAMENT_RULES_MAX = 8000;

export const STAGE_DISTRIBUTIONS = ["fixed_seeding", "random"] as const;

export type StageDistribution = (typeof STAGE_DISTRIBUTIONS)[number];

export const SWISS_TIE_BREAKS = ["buchholz", "point_average"] as const;

export type SwissTieBreak = (typeof SWISS_TIE_BREAKS)[number];

export const MAX_STAGES = 3;

const FOLLOWERS: Record<TournamentSystemId, readonly TournamentSystemId[]> = {
	melee: [
		"round_robin",
		"swiss",
		"double_elim_pools",
		"knockout",
		"double_elimination",
		"abcd",
	],
	round_robin: [
		"swiss",
		"double_elim_pools",
		"knockout",
		"double_elimination",
		"abcd",
	],
	swiss: [
		"round_robin",
		"double_elim_pools",
		"knockout",
		"double_elimination",
		"abcd",
	],
	double_elim_pools: [
		"round_robin",
		"swiss",
		"knockout",
		"double_elimination",
		"abcd",
	],
	knockout: [],
	double_elimination: [],
	abcd: [],
	super_melee: [],
};

export function isTournamentSystemId(value: string): value is TournamentSystemId {
	return (TOURNAMENT_SYSTEMS as readonly string[]).includes(value);
}

export function isTournamentFormatId(value: string): value is TournamentFormatId {
	return isTournamentSystemId(value);
}

export function usesIndividualRoster(system: string): boolean {
	return system === "melee" || system === "super_melee";
}

export function formatHasRanking(format: string): boolean {
	return format !== "";
}

export function stageFollowers(
	current: TournamentSystemId | null,
): readonly TournamentSystemId[] {
	if (current === null) {
		return TOURNAMENT_SYSTEMS;
	}
	return FOLLOWERS[current];
}

export function isStageDistribution(value: string): value is StageDistribution {
	return (STAGE_DISTRIBUTIONS as readonly string[]).includes(value);
}
