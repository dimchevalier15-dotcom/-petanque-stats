const MIN_PLAYERS = 4;

export function meleePlayersMissing(
	playerCount: number,
	_playersPerTeam: number,
): number {
	if (playerCount >= MIN_PLAYERS) {
		return 0;
	}
	return MIN_PLAYERS - Math.max(0, playerCount);
}

export function meleeRoundScored(day: {
	matches: {
		status: string;
		score1: number | null;
		score2: number | null;
	}[];
}): boolean {
	if (day.matches.length === 0) {
		return false;
	}
	return day.matches.every((match) => {
		const home = match.score1;
		const away = match.score2;
		return (
			match.status === "finished" &&
			home !== null &&
			away !== null &&
			home !== away &&
			home >= 0 &&
			home <= 13 &&
			away >= 0 &&
			away <= 13
		);
	});
}

export function meleeSittingOut(
	_playerCount: number,
	_playersPerTeam: number,
): number {
	return 0;
}
