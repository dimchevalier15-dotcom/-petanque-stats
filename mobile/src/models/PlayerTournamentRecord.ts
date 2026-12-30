import type { Player } from "./Player";
import type { TournamentRegistration } from "./TournamentRegistration";
import type { TournamentTeamPlayer } from "./TournamentTeam";

export type TournamentResultLevel =
	| "winner"
	| "runner_up"
	| "third"
	| "quarter"
	| "round_of_16"
	| "ranked"
	| "pool";

export interface TournamentResult {
	level: TournamentResultLevel;
	place: number | null;
	poolPlace: number | null;
}

export interface PlayerTournamentMatch {
	id: number;
	system: string;
	round: number;
	playoffRound: string | null;
	scoreFor: number;
	scoreAgainst: number;
	partners: TournamentTeamPlayer[];
	opponents: TournamentTeamPlayer[];
	/** Set only when the viewer may open the linked tracked match. */
	statsGameId?: number | null;
	shootingRate?: number | null;
	pointingRate?: number | null;
	bye?: boolean;
	tournamentName?: string | null;
	opponentName?: string | null;
}

export interface PlayerTournamentEntry {
	tournamentId: number;
	name: string;
	date: string;
	status: string;
	countsInStats: boolean;
	randomTeams: boolean;
	teamSize: number | null;
	teamCount: number | null;
	teammates: TournamentTeamPlayer[];
	result: TournamentResult | null;
	matches: PlayerTournamentMatch[];
	registration: TournamentRegistration;
	participationCounted: boolean;
	viewerCanOpen: boolean;
}

export interface PlayerTournamentRecord {
	player: Player;
	tournaments: PlayerTournamentEntry[];
}
