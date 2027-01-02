export interface PlayerTournamentHighlightBadge {
	id: string;
	unlocked: boolean;
	current: number;
	target: number;
}

export interface PlayerTournamentHighlights {
	matches: number;
	fannyFor: number;
	fannyAgainst: number;
	thirteenTwelveWon: number;
	thirteenTwelveLost: number;
	thirteenTwelveWinRate: number | null;
	closeWon: number;
	closeLost: number;
	closeWinRate: number | null;
	wideWins: number;
	tightWins: number;
	honorableLosses: number;
	avgPointsFor: number | null;
	avgPointsAgainst: number | null;
	pointDiff: number;
	currentStreak: number;
	currentStreakKind: "won" | "lost" | null;
	longestWinStreak: number;
	longestLossStreak: number;
	longestNoFannyAgainstStreak: number;
	playoffWon: number;
	playoffLost: number;
	playoffWinRate: number | null;
	quarterWon: number;
	quarterLost: number;
	quarterWinRate: number | null;
	semiWon: number;
	semiLost: number;
	semiWinRate: number | null;
	finalWon: number;
	finalLost: number;
	finalWinRate: number | null;
	finalsPlayed: number;
	finalsWon: number;
	unbeatenTournaments: number;
	dominantTournaments: number;
	wonAtThirteenRate: number | null;
	badges: PlayerTournamentHighlightBadge[];
	won: number;
	lost: number;
	/** Oldest first. */
	recentResults: { scoreFor: number; scoreAgainst: number }[];
}
