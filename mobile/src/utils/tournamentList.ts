import type { TournamentSummary } from "../models/TournamentSummary";

export type TournamentListFilterMode = "default" | "excluded";

export interface TournamentListSection {
	status: TournamentSummary["status"];
	tournaments: TournamentSummary[];
}

/** Player-only membership with participation denied; admins always stay visible. */
export function tournamentHiddenFromList(tournament: TournamentSummary): boolean {
	if (tournament.viewerIsAdmin) {
		return false;
	}

	return tournament.viewerParticipationCounted === false;
}

export function filterTournamentsForList(
	tournaments: TournamentSummary[],
	mode: TournamentListFilterMode,
): TournamentSummary[] {
	if (mode === "excluded") {
		return tournaments.filter(tournamentHiddenFromList);
	}

	return tournaments.filter((tournament) => !tournamentHiddenFromList(tournament));
}

export function tournamentListDate(tournament: TournamentSummary): string {
	return tournament.startsAt ?? tournament.endsAt ?? tournament.createdAt;
}

function listTimestamp(tournament: TournamentSummary): number {
	const dateOnly = tournament.startsAt ?? tournament.endsAt;
	if (dateOnly) {
		const time = Date.parse(`${dateOnly}T00:00:00`);
		return Number.isNaN(time) ? 0 : time;
	}
	const created = Date.parse(tournament.createdAt);
	return Number.isNaN(created) ? 0 : created;
}

function compareByListDate(
	left: TournamentSummary,
	right: TournamentSummary,
	direction: 1 | -1,
): number {
	const delta = listTimestamp(left) - listTimestamp(right);
	if (delta !== 0) {
		return delta * direction;
	}
	return left.id - right.id;
}

const SECTION_ORDER = ["in_progress", "upcoming", "finished"] as const;

// Empty sections are left out. Finished tournaments read from the most recent.
export function groupTournamentsForList(
	tournaments: TournamentSummary[],
): TournamentListSection[] {
	return SECTION_ORDER.map((status) => ({
		status,
		tournaments: tournaments
			.filter((tournament) => tournament.status === status)
			.sort((left, right) =>
				compareByListDate(left, right, status === "finished" ? -1 : 1),
			),
	})).filter((section) => section.tournaments.length > 0);
}
