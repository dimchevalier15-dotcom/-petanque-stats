export interface TournamentStanding {
	position: number;
	teamId: number;
	teamName: string;
	played: number;
	wins: number;
	draws: number;
	losses: number;
	points: number;
	pointsFor: number;
	pointsAgainst: number;
	pointsDifference: number;
	tieUnresolved: boolean;
	qualifiedForPlayoffs: boolean;
	buchholz?: number | null;
	fineBuchholz?: number | null;
}

export interface TournamentRankingGroup {
	number: number;
	rows: TournamentStanding[];
	tieUnresolved: boolean;
}

export interface TournamentRanking {
	rows: TournamentStanding[];
	tieUnresolved: boolean;
	groups: TournamentRankingGroup[];
}

export function emptyTournamentRanking(): TournamentRanking {
	return { rows: [], tieUnresolved: false, groups: [] };
}

export function mapTournamentRanking(
	ranking:
		| {
				rows?: TournamentStanding[];
				tieUnresolved?: boolean;
				groups?: TournamentRankingGroup[];
		  }
		| null
		| undefined,
): TournamentRanking {
	return {
		tieUnresolved: ranking?.tieUnresolved === true,
		rows: (ranking?.rows ?? []).map((row) => ({ ...row })),
		groups: (ranking?.groups ?? []).map((group) => ({
			number: group.number,
			tieUnresolved: group.tieUnresolved,
			rows: group.rows.map((row) => ({ ...row })),
		})),
	};
}
