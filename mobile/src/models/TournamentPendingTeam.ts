import type { Player } from "./Player";

export interface TournamentPendingTeam {
	localId: string;
	name: string;
	players: Player[];
	seeding: number | null;
}