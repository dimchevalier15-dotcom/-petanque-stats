import type { TournamentTeam } from "../models/TournamentTeam";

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
