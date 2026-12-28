export function countryIdFromClub(
	clubId: number | null | undefined,
	clubs: { id: number; country: { id: number } }[],
): number | null {
	if (clubId == null) {
		return null;
	}
	return clubs.find((club) => club.id === clubId)?.country.id ?? null;
}
