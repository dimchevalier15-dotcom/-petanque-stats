import type { Country } from "./Country";
import type { TournamentDay } from "./TournamentDay";
import type { TournamentMember } from "./TournamentMember";
import type { TournamentRegistration } from "./TournamentRegistration";
import type { TournamentRanking } from "./TournamentStanding";
import type { TournamentSummary } from "./TournamentSummary";
import type { TournamentTeam, TournamentTeamPlayer } from "./TournamentTeam";

export interface TournamentDetail extends TournamentSummary {
	publicUuid: string;
	minPlayersPerTeam: number;
	maxPlayersPerTeam: number;
	pointsForWin: number;
	pointsForDraw: number;
	drawsAllowed: boolean;
	numberOfLanes: number;
	excludedLaneNumbers: number[];
	stages: {
		id: number;
		position: number;
		system: string;
		status: string;
		settings: Record<string, number | string>;
		ranking: TournamentRanking;
		seeds?: { teamId: number; seed: number }[];
	}[];
	meleePlayers: TournamentTeamPlayer[];
	seedingLocked: boolean;
	rules: string | null;
	viewerIsAdmin: boolean;
	viewerTeamId: number | null;
	canFinish: boolean;
	teams: TournamentTeam[];
	members: TournamentMember[] | null;
	days: TournamentDay[];
	ranking: TournamentRanking;
	registration: TournamentRegistration;
	viewerParticipationCounted: boolean | null;
	country: Country | null;
}
