export const TOURNAMENT_FORMATS = [
	"championship_single_playoffs_8",
	"swiss_playoffs",
	"knockout",
	"knockout_full_ranking",
	"iba_swiss",
	"masters",
	"slovak_masters",
	"super_melee",
] as const;

export type TournamentFormatId = (typeof TOURNAMENT_FORMATS)[number];

export const CHAMPIONSHIP_FORMAT: TournamentFormatId =
	"championship_single_playoffs_8";

export const CHAMPIONSHIP_PLAYOFF_QUALIFIERS = 8;

export const SWISS_ROUNDS_MIN = 1;

export const SWISS_ROUNDS_MAX = 20;

export const MELEE_ROUNDS_MIN = 1;

export const MELEE_ROUNDS_MAX = 30;

export const MELEE_TEAM_SIZES = [2, 3] as const;

export const PLAYOFF_QUALIFIER_OPTIONS = [2, 4, 8, 16, 32] as const;

export const TOURNAMENT_RULES_MAX = 8000;

export const SLOVAK_DISTRIBUTIONS = ["fixed_seeding", "random"] as const;

export type SlovakDistribution = (typeof SLOVAK_DISTRIBUTIONS)[number];

export function isSlovakDistribution(value: string): value is SlovakDistribution {
	return (SLOVAK_DISTRIBUTIONS as readonly string[]).includes(value);
}

export function slovakQualifiedCount(groupCount: number, qualifiersPerGroup: number): number {
	return groupCount * qualifiersPerGroup;
}

export function isSlovakKnockoutSize(qualified: number): boolean {
	return qualified >= 2 && qualified <= 32 && (qualified & (qualified - 1)) === 0;
}

export function isTournamentFormatId(value: string): value is TournamentFormatId {
	return (TOURNAMENT_FORMATS as readonly string[]).includes(value);
}

export function isChampionshipFormat(value: string): boolean {
	return value === CHAMPIONSHIP_FORMAT;
}

export function formatHasRanking(format: string): boolean {
	return format !== "knockout";
}

export function formatUsesSwissRounds(format: TournamentFormatId): boolean {
	return format === "swiss_playoffs" || format === "iba_swiss";
}

export function formatUsesWinPoints(format: TournamentFormatId): boolean {
	return format === CHAMPIONSHIP_FORMAT;
}
