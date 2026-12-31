import type { TournamentDetail } from "../models/TournamentDetail";
import type { TournamentTeam } from "../models/TournamentTeam";

type TournamentStage = TournamentDetail["stages"][number];

/** Classement de l’étape précédente (ex. place au Swiss), pas le seed d’inscription. */
function inheritedRankByTeamId(
	stages: TournamentDetail["stages"],
	stage: TournamentStage,
): Map<number, number> {
	const ranks = new Map<number, number>();
	const previous = stages.find((item) => item.position === stage.position - 1);
	// Group positions repeat from one group to the next: the server seed stays the reference.
	if (previous && (previous.ranking?.groups ?? []).length === 0) {
		for (const row of previous.ranking?.rows ?? []) {
			ranks.set(row.teamId, row.position);
		}
	}
	for (const entry of stage.seeds ?? []) {
		if (!ranks.has(entry.teamId)) {
			ranks.set(entry.teamId, entry.seed);
		}
	}
	return ranks;
}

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
	const ranks = inheritedRankByTeamId(stages, stage);
	return teams.map((team) => ({
		...team,
		seeding: ranks.get(team.id) ?? null,
	}));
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
