import type { PlayerTournamentMatch } from "../../models/PlayerTournamentRecord";
import type { TournamentDay } from "../../models/TournamentDay";
import type {
	TournamentTeam,
	TournamentTeamPlayer,
} from "../../models/TournamentTeam";

export interface PlayerTournamentDaySummary {
	id: number;
	name: string;
	status: string;
}

export interface PlayerTournamentDayScout {
	name: string;
	results: PlayerTournamentMatch[];
	againstMe: PlayerTournamentMatch[];
}

export interface PlayerTournamentDayStanding {
	position: number;
	played: number;
	wins: number;
}

export interface PlayerTournamentDayHeadToHead {
	won: number;
	lost: number;
}

export interface PlayerTournamentDay {
	tournamentId: number;
	name: string;
	status: string;
	state: string;
	dayNumber: number | null;
	phase: string | null;
	playoffRound: string | null;
	laneNumber: number | null;
	partners: string[];
	opponents: string[];
	scoreFor: number | null;
	scoreAgainst: number | null;
	standing: PlayerTournamentDayStanding | null;
	headToHead: PlayerTournamentDayHeadToHead | null;
	matches: PlayerTournamentMatch[];
	scout: PlayerTournamentDayScout[];
	currentDay: TournamentDay | null;
	teams: TournamentTeam[];
	meleePlayers: TournamentTeamPlayer[];
	viewerTeamId: number | null;
}
