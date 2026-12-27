import type { TournamentMatchSide } from "../models/TournamentDay";
import type {
	TournamentTeam,
	TournamentTeamPlayer,
} from "../models/TournamentTeam";
import { defaultTeamPlayerLabel } from "./tournamentTeamDraft";

export function formatTournamentMatchSideName(
	side: TournamentMatchSide,
	t: (key: string, params?: Record<string, unknown>) => string,
): string {
	if (side.name) {
		return side.name;
	}
	if (side.pendingWinnerOfRound) {
		return t("tournaments.matches.pending", {
			round: t(`tournaments.matches.rounds.${side.pendingWinnerOfRound}`),
			slot: side.pendingWinnerOfSlot ?? "",
		});
	}
	return "—";
}

export function formatTournamentPlayerFullName(
	player: TournamentTeamPlayer | undefined,
): string {
	if (!player) {
		return "";
	}
	return `${player.firstName} ${player.lastName}`.trim();
}

export function tournamentTeamFirstPlayerName(
	teams: TournamentTeam[],
	teamId: number | null | undefined,
): string {
	if (teamId === null || teamId === undefined) {
		return "";
	}
	const team = teams.find((item) => item.id === teamId);
	return formatTournamentPlayerFullName(team?.players[0]);
}

export function tournamentMatchSideFirstPlayerName(
	side: TournamentMatchSide,
	teams: TournamentTeam[],
): string {
	return tournamentTeamFirstPlayerName(teams, side.teamId);
}

export function tournamentPlayerMatchLabel(
	player: TournamentTeamPlayer,
): string {
	return (
		defaultTeamPlayerLabel(player) ||
		player.nickname.trim() ||
		String(player.id)
	);
}

export function tournamentTeamPlayers(
	teams: TournamentTeam[],
	teamId: number | null | undefined,
): TournamentTeamPlayer[] {
	if (teamId === null || teamId === undefined) {
		return [];
	}
	return teams.find((item) => item.id === teamId)?.players ?? [];
}

export function tournamentMeleeSidePlayers(
	sideName: string | null,
	meleePlayers: TournamentTeamPlayer[],
): TournamentTeamPlayer[] {
	if (!sideName || meleePlayers.length === 0) {
		return [];
	}
	const labels = sideName
		.split(" / ")
		.map((label) => label.trim())
		.filter((label) => label !== "");
	const remaining = [...meleePlayers];
	const found: TournamentTeamPlayer[] = [];
	for (const label of labels) {
		const index = remaining.findIndex(
			(player) => tournamentPlayerMatchLabel(player) === label,
		);
		if (index >= 0) {
			found.push(remaining[index]);
			remaining.splice(index, 1);
		}
	}
	return found;
}

export function tournamentMatchSidePlayers(
	side: TournamentMatchSide,
	teams: TournamentTeam[],
	meleePlayers: TournamentTeamPlayer[] = [],
): TournamentTeamPlayer[] {
	if (side.teamId !== null) {
		return tournamentTeamPlayers(teams, side.teamId);
	}
	return tournamentMeleeSidePlayers(side.name, meleePlayers);
}

/** Full name, or the nickname when the player has none. */
export function formatTournamentPlayerName(
	player: TournamentTeamPlayer,
): string {
	return (
		formatTournamentPlayerFullName(player) ||
		player.nickname.trim() ||
		String(player.id)
	);
}
