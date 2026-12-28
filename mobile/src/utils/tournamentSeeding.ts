import type { TournamentDetail } from "../models/TournamentDetail";
import type { TournamentTeam } from "../models/TournamentTeam";

/** From the second stage on, a team is seeded by the rank it inherits from the previous one. */
export function stageTeams(
	teams: TournamentTeam[],
	stages: TournamentDetail["stages"],
	stageId: number | null | undefined,
): TournamentTeam[] {
	const stage = stages.find((item) => item.id === stageId);
	if (!stage || stage.position <= 1) {
		return teams;
	}
	const seeds = new Map(
		(stage.seeds ?? []).map((entry) => [entry.teamId, entry.seed]),
	);
	return teams.map((team) => ({ ...team, seeding: seeds.get(team.id) ?? null }));
}

export function formatTournamentSeeding(
	seeding: number | null | undefined,
): string {
	if (typeof seeding !== "number" || !Number.isFinite(seeding) || seeding <= 0) {
		return "";
	}
	return `(${seeding})`;
}

export function tournamentTeamSeeding(
	teams: TournamentTeam[],
	teamId: number | null | undefined,
): number | null {
	if (teamId === null || teamId === undefined) {
		return null;
	}
	const seeding = teams.find((team) => team.id === teamId)?.seeding;
	return typeof seeding === "number" ? seeding : null;
}

export function teamNameWithSeeding(
	name: string,
	seeding: number | null | undefined,
): string {
	const mark = formatTournamentSeeding(seeding);
	if (name === "" || mark === "") {
		return name;
	}
	return `${name} ${mark}`;
}
