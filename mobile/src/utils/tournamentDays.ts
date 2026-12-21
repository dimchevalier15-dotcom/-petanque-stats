import type { TournamentDay } from "../models/TournamentDay";

function newestDayId(days: TournamentDay[]): number | null {
	if (days.length === 0) {
		return null;
	}
	const latest = [...days].sort(
		(left, right) => left.number - right.number || left.id - right.id,
	);

	return latest[latest.length - 1].id;
}

export function latestRoundDayId(days: TournamentDay[]): number | null {
	return newestDayId(days);
}

export function currentPlayoffDayId(days: TournamentDay[]): number | null {
	const playoff = days.filter((day) => day.phase === "playoff");
	if (playoff.length === 0) {
		return null;
	}
	for (const day of playoff) {
		const pending = day.matches.some(
			(match) => !match.fictional && match.score1 === null,
		);
		if (pending) {
			return day.id;
		}
	}
	const openDay = playoff.find((day) => day.status !== "closed");
	if (openDay) {
		return openDay.id;
	}
	return playoff[playoff.length - 1].id;
}
