const MIN_PLAYERS = 2;

export function meleePlayersMissing(playerCount: number, _playersPerTeam: number): number {
	if (playerCount >= MIN_PLAYERS) {
		return 0;
	}
	return MIN_PLAYERS - Math.max(0, playerCount);
}

export function meleeSittingOut(playerCount: number, _playersPerTeam: number): number {
	if (playerCount >= MIN_PLAYERS) {
		return 0;
	}
	return Math.max(0, playerCount);
}
