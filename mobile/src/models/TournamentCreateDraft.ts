import type { TournamentUserSearchResponse } from "../dto/tournament/TournamentUserSearchResponse";
import type {
	StageDistribution,
	SwissTieBreak,
	TournamentSystemId,
} from "./TournamentFormat";
import type { TournamentPendingTeam } from "./TournamentPendingTeam";
import type { TournamentRegistration } from "./TournamentRegistration";

export const TOURNAMENT_CREATE_STEPS = [
	"general",
	"format",
	"lanes",
	"rules",
	"teams",
	"review",
] as const;

export type TournamentCreateStep = (typeof TOURNAMENT_CREATE_STEPS)[number];

export type TournamentCreateIssue =
	| "name"
	| "description"
	| "players"
	| "admins"
	| "country"
	| "dates"
	| "points"
	| "swissRounds"
	| "qualifiers"
	| "lanes"
	| "rules"
	| "stages"
	| "melee";

export interface TournamentStageDraft {
	system: TournamentSystemId | "";
	rounds: number | null;
	qualifiers: number | null;
	tieBreak: SwissTieBreak;
	groupCount: number;
	qualifiersPerGroup: number;
	distribution: StageDistribution;
	teamSize: 2 | 3;
	thirdPlaceMatch: boolean;
}

export interface TournamentCreateDraft {
	name: string;
	description: string;
	admins: TournamentUserSearchResponse[];
	minPlayers: number;
	maxPlayers: number;
	stages: TournamentStageDraft[];
	numberOfLanes: number;
	excludedText: string;
	startsAt: string;
	endsAt: string;
	rules: string;
	registration: TournamentRegistration;
	countryId: number | null;
	teams: TournamentPendingTeam[];
}
