import type { TournamentRegistration } from "../../models/TournamentRegistration";

export interface CreateTournamentStageRequest {
	system: string;
	settings: Record<string, number | string | boolean>;
}

export interface CreateTournamentRequest {
	name: string;
	description: string | null;
	administratorUserIds: number[];
	minPlayersPerTeam: number;
	maxPlayersPerTeam: number;
	pointsForWin: number;
	pointsForDraw: number;
	drawsAllowed: boolean;
	numberOfLanes: number;
	excludedLaneNumbers: number[];
	startsAt: string | null;
	endsAt: string | null;
	stages: CreateTournamentStageRequest[];
	rules: string | null;
	registration: TournamentRegistration;
	countryId: number;
}
