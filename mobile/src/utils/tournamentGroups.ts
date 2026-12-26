import type { TournamentDetail } from "../models/TournamentDetail";
import type { TournamentMatch } from "../models/TournamentDay";

export interface TournamentMatchGroup {
	number: number | null;
	matches: TournamentMatch[];
}

export function stageTeamGroups(
	stages: TournamentDetail["stages"],
	stageId: number | undefined,
): Map<number, number> {
	const groups = stages.find((stage) => stage.id === stageId)?.ranking.groups;
	const teamGroups = new Map<number, number>();
	if (!groups || groups.length < 2) {
		return teamGroups;
	}
	for (const group of groups) {
		for (const row of group.rows) {
			teamGroups.set(row.teamId, group.number);
		}
	}
	return teamGroups;
}

// The viewer's group comes first, then the others by number. Order inside a group is kept.
export function groupMatches(
	matches: TournamentMatch[],
	teamGroups: Map<number, number>,
	viewerTeamId: number | null,
): TournamentMatchGroup[] {
	if (teamGroups.size === 0) {
		return [{ number: null, matches }];
	}
	const viewerGroup =
		viewerTeamId === null ? null : (teamGroups.get(viewerTeamId) ?? null);
	const byGroup = new Map<number | null, TournamentMatch[]>();
	for (const match of matches) {
		const teamId = match.team1.teamId ?? match.team2.teamId;
		const number = teamId === null ? null : (teamGroups.get(teamId) ?? null);
		byGroup.set(number, [...(byGroup.get(number) ?? []), match]);
	}
	const rank = (number: number | null): number => {
		if (number === null) {
			return Number.MAX_SAFE_INTEGER;
		}
		return number === viewerGroup ? 0 : number;
	};
	return [...byGroup.entries()]
		.sort(([left], [right]) => rank(left) - rank(right))
		.map(([number, items]) => ({ number, matches: items }));
}
