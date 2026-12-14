export function meleePlayersMissing(playerCount: number, playersPerTeam: number): number {
	const groupSize = playersPerTeam * 2;
	if (groupSize < 1) {
		return 0;
	}
	if (playerCount > 0 && playerCount % groupSize === 0) {
		return 0;
	}
	if (playerCount < groupSize) {
		return groupSize - playerCount;
	}
	return groupSize - (playerCount % groupSize);
}
