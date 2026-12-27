import type { TournamentRegistration } from "../../models/TournamentRegistration";

export interface UpdateTournamentRequest {
	name: string;
	description: string | null;
	minPlayersPerTeam: number;
	maxPlayersPerTeam: number;
	pointsForWin: number;
	pointsForDraw: number;
	drawsAllowed: boolean;
	numberOfLanes: number;
	excludedLaneNumbers: number[];
	startsAt: string | null;
	endsAt: string | null;
	rules: string | null;
	registration: TournamentRegistration;
	slovakGroupCount?: number | null;
	slovakTeamsPerGroup?: number | null;
	slovakQualifiersPerGroup?: number | null;
	slovakDistribution?: string | null;
}
