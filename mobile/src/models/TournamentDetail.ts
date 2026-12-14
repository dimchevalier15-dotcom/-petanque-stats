import type { TournamentDay } from "./TournamentDay";
import type { TournamentMember } from "./TournamentMember";
import type { TournamentStanding } from "./TournamentStanding";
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
	swissRounds: number | null;
	playoffQualifiers: number | null;
	slovakGroupCount: number | null;
	slovakTeamsPerGroup: number | null;
	slovakQualifiersPerGroup: number | null;
	slovakDistribution: string | null;
	meleeRounds: number | null;
	meleePlayers: TournamentTeamPlayer[];
	seedingLocked: boolean;
	rules: string | null;
	viewerIsAdmin: boolean;
	viewerTeamId: number | null;
	playoffsGenerated: boolean;
	canFinish: boolean;
	teams: TournamentTeam[];
	members: TournamentMember[] | null;
	days: TournamentDay[];
	ranking: {
		rows: TournamentStanding[];
		tieUnresolved: boolean;
		groups: { number: number; rows: TournamentStanding[]; tieUnresolved: boolean }[];
	};
}
