import type { Player } from "../models/Player";
import type { TournamentPendingTeam } from "../models/TournamentPendingTeam";

export function canCommitTeamDraft(
	name: string,
	playerCount: number,
	maxPlayersPerTeam: number,
): boolean {
	return (
		(name.trim() !== "" || playerCount > 0) && playerCount <= maxPlayersPerTeam
	);
}

export function defaultTeamPlayerLabel(
	player: Pick<Player, "firstName" | "lastName">,
): string {
	const lastName = player.lastName.trim();
	const firstName = player.firstName.trim();
	if (lastName !== "" && firstName !== "") {
		const initial = Array.from(firstName)[0]?.toLocaleUpperCase("fr") ?? "";
		return `${lastName} ${initial}.`;
	}
	return lastName || firstName;
}

export function teamNamePlaceholderFromPlayers(players: Player[]): string {
	return players
		.map((player) => defaultTeamPlayerLabel(player))
		.filter((label) => label !== "")
		.join(" / ");
}

export function displayPendingTeamName(team: TournamentPendingTeam): string {
	const custom = team.name.trim();
	if (custom !== "") {
		return custom;
	}
	return teamNamePlaceholderFromPlayers(team.players);
}

export function rosterPlayerIdsFromPending(
	teams: TournamentPendingTeam[],
): number[] {
	const ids: number[] = [];
	for (const team of teams) {
		for (const player of team.players) {
			ids.push(player.id);
		}
	}
	return ids;
}

export function newPendingTeamId(): string {
	return crypto.randomUUID();
}