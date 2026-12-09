import type { TournamentUserSearchResponse } from "../dto/tournament/TournamentUserSearchResponse";
import type { TournamentFormatId } from "./TournamentFormat";
import type { TournamentPendingTeam } from "./TournamentPendingTeam";

export const TOURNAMENT_CREATE_STEPS = [
	"general",
	"format",
	"lanes",
	"rules",
	"teams",
	"review",
] as const;

export type TournamentCreateStep = (typeof TOURNAMENT_CREATE_STEPS)[number];

export type TournamentFormatField =
	| "pointsForWin"
	| "swissRounds"
	| "playoffQualifiers"
	| "fixedQualifiers"
	| "noDraws"
	| "byes"
	| "fullRanking"
	| "masters";

export type TournamentCreateIssue =
	| "name"
	| "description"
	| "players"
	| "admins"
	| "dates"
	| "points"
	| "swissRounds"
	| "qualifiers"
	| "lanes"
	| "rules";

export interface TournamentCreateDraft {
	name: string;
	description: string;
	admins: TournamentUserSearchResponse[];
	minPlayers: number;
	maxPlayers: number;
	format: TournamentFormatId;
	pointsForWin: number;
	swissRounds: number | null;
	playoffQualifiers: number | null;
	numberOfLanes: number;
	excludedText: string;
	startsAt: string;
	endsAt: string;
	rules: string;
	teams: TournamentPendingTeam[];
}
