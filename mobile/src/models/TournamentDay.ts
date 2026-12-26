export interface TournamentMatchSide {
	teamId: number | null;
	fakeTeamId: number | null;
	name: string | null;
	fictional: boolean;
	pendingWinnerOfRound: string | null;
	pendingWinnerOfSlot: number | null;
}

export interface TournamentMatch {
	id: number;
	team1: TournamentMatchSide;
	team2: TournamentMatchSide;
	score1: number | null;
	score2: number | null;
	laneNumber: number;
	status: "scheduled" | "in_progress" | "finished";
	fictional: boolean;
	phase: string;
	playoffRound: string | null;
	playoffSlot: number | null;
	highlighted: boolean;
	viewerCanEditScore: boolean;
	wave?: number;
}

export interface TournamentDay {
	id: number;
	number: number;
	phase: string;
	status: "generated" | "in_progress" | "closed";
	playoffRound: string | null;
	closedAt: string | null;
	excludedLaneNumbers: number[];
	usableLaneNumbers: number[];
	readyToClose: boolean;
	deletable: boolean;
	matches: TournamentMatch[];
	byeTeamIds?: number[];
	exemptTeamIds?: number[];
	bracketKey?: string | null;
	stageId?: number;
	drawOrder?: number[];
}
