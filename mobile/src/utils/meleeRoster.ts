const MIN_PLAYERS = 4;

export function meleePlayersMissing(playerCount: number, _playersPerTeam: number): number {
	if (playerCount >= MIN_PLAYERS) {
		return 0;
	}
	return MIN_PLAYERS - Math.max(0, playerCount);
}

export function meleeSittingOut(_playerCount: number, _playersPerTeam: number): number {
	return 0;
}
