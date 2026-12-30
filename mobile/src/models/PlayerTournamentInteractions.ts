import type { TournamentTeamPlayer } from "./TournamentTeam";

export interface PlayerInteractionBalance {
	player: TournamentTeamPlayer;
	won: number;
	lost: number;
}

export interface PlayerPartnerWinRate {
	player: TournamentTeamPlayer;
	won: number;
	lost: number;
	winRate: number;
}

export interface PlayerFrequentPartner {
	player: TournamentTeamPlayer;
	tournaments: number;
	wins: number;
	podiums: number;
	quarters: number;
	roundsOf16: number;
	won: number;
	lost: number;
}

export interface PlayerTournamentInteractions {
	nemesis: PlayerInteractionBalance | null;
	victim: PlayerInteractionBalance | null;
	bestDoublette: PlayerPartnerWinRate | null;
	bestTriplette: PlayerPartnerWinRate | null;
	bestWinRate: PlayerPartnerWinRate | null;
	frequentPartners: PlayerFrequentPartner[];
}

export interface PlayerTournamentInteractionsQuery {
	season: number | null;
	teamSize: number | null;
	registrations: readonly string[];
	showRefused: boolean;
}
