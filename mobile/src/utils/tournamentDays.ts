import type { TournamentDay, TournamentMatch } from "../models/TournamentDay";

function matchPlayed(match: TournamentMatch): boolean {
	return match.status === "finished";
}

function dayFullyPlayed(day: TournamentDay): boolean {
	return day.matches.length > 0 && day.matches.every(matchPlayed);
}

export function defaultRoundDayId(days: TournamentDay[]): number | null {
	if (days.length === 0) {
		return null;
	}

	let lastFullyPlayedIndex = -1;
	for (let index = 0; index < days.length; index += 1) {
		if (dayFullyPlayed(days[index])) {
			lastFullyPlayedIndex = index;
		}
	}

	if (lastFullyPlayedIndex === -1) {
		return days[0].id;
	}

	const nextDay = days[lastFullyPlayedIndex + 1];
	return nextDay?.id ?? days[lastFullyPlayedIndex].id;
}

export function currentPlayoffDayId(days: TournamentDay[]): number | null {
	const playoff = days.filter((day) => day.phase === "playoff");
	if (playoff.length === 0) {
		return null;
	}
	for (const day of playoff) {
		const pending = day.matches.some(
			(match) => !match.fictional && !matchPlayed(match),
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
