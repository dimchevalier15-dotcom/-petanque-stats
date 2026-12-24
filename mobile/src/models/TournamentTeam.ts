export interface TournamentTeamPlayer {
	id: number;
	firstName: string;
	lastName: string;
	nickname: string;
	userId: number | null;
	withdrawn?: boolean;
}

export interface TournamentTeam {
	id: number;
	name: string;
	customName?: string;
	players: TournamentTeamPlayer[];
	seeding?: number | null;
}
