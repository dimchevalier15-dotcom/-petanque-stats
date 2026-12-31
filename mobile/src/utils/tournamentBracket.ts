import type { TournamentDay, TournamentMatch } from "../models/TournamentDay";

export interface BracketNode {
	match: TournamentMatch | null;
	teamIds: (number | null)[];
	// A team going through without playing.
	bye: boolean;
	// Indexes of the nodes of the previous column leading to this one.
	feeders: number[];
}

export type BracketTitle =
	| { kind: "main" | "winners" | "losers" | "grandFinal" }
	| { kind: "places"; from: number; to: number };

export interface BracketSection {
	key: string;
	title: BracketTitle;
	columns: BracketNode[][];
	thirdPlace: TournamentMatch | null;
}

const BRACKET_SYSTEMS = ["knockout", "double_elimination", "abcd"];

export function isBracketSystem(system: string): boolean {
	return BRACKET_SYSTEMS.includes(system);
}

export function winnerTeamId(node: BracketNode): number | null {
	if (node.bye) {
		return node.teamIds[0];
	}
	const match = node.match;
	if (!match || match.status !== "finished" || match.score1 === match.score2) {
		return null;
	}
	return (match.score1 ?? 0) > (match.score2 ?? 0)
		? match.team1.teamId
		: match.team2.teamId;
}

export function buildBrackets(
	system: string,
	days: TournamentDay[],
): BracketSection[] {
	if (days.length === 0) {
		return [];
	}
	const ordered = [...days].sort((left, right) => left.number - right.number);
	if (system === "abcd") {
		return abcdSections(ordered);
	}
	if (system === "knockout") {
		const treeDays = eliminationDays(ordered);
		return [
			eliminationSection("main", { kind: "main" }, treeDays, ordered),
		];
	}
	const prefixed = (prefix: string) =>
		ordered.filter((day) => day.bracketKey?.startsWith(prefix));
	const sections = [
		eliminationSection("wb", { kind: "winners" }, prefixed("wb-")),
	];
	// The losers bracket is redrawn each round, so its matches are not linked.
	for (const [key, kind, rounds] of [
		["lb", "losers", prefixed("lb-")],
		["gf", "grandFinal", prefixed("gf")],
	] as const) {
		if (rounds.length > 0) {
			sections.push({
				key,
				title: { kind },
				columns: rounds.map((day) => [
					...mainMatches(day).map((match) => matchNode(match, [])),
					...(day.byeTeamIds ?? []).map((teamId) => byeNode(teamId, [])),
				]),
				thirdPlace: null,
			});
		}
	}
	return sections;
}

function mainMatches(day: TournamentDay | undefined): TournamentMatch[] {
	return (day?.matches ?? [])
		.filter((match) => match.playoffRound !== "third_place")
		.sort((left, right) => (left.playoffSlot ?? 0) - (right.playoffSlot ?? 0));
}

function matchNode(match: TournamentMatch, feeders: number[]): BracketNode {
	return {
		match,
		teamIds: [match.team1.teamId, match.team2.teamId],
		bye: false,
		feeders,
	};
}

function byeNode(teamId: number | null, feeders: number[]): BracketNode {
	return { match: null, teamIds: [teamId], bye: true, feeders };
}

// A match not generated yet already shows the teams known to reach it.
function pendingNode(previous: BracketNode[], feeders: number[]): BracketNode {
	return {
		match: null,
		teamIds: feeders.map((index) => winnerTeamId(previous[index])),
		bye: false,
		feeders,
	};
}

// Seed numbers in bracket order, as the server draws them.
function seedOrder(size: number): number[] {
	if (size === 1) {
		return [1];
	}
	return seedOrder(size / 2).flatMap((seed) => [seed, size + 1 - seed]);
}

function openingColumn(day: TournamentDay): BracketNode[] {
	const drawOrder = day.drawOrder ?? [];
	const matches = mainMatches(day);
	const byes = [...(day.byeTeamIds ?? [])];
	// Imported or legacy days may have results but no draw order; still show the tree.
	if (drawOrder.length === 0) {
		return [
			...matches.map((match) => matchNode(match, [])),
			...byes.map((teamId) => byeNode(teamId, [])),
		];
	}
	let size = 2;
	while (size < drawOrder.length) {
		size *= 2;
	}
	const slots = seedOrder(size);
	const pending = [...matches];
	const column: BracketNode[] = [];
	for (let index = 0; index < size; index += 2) {
		const home = slots[index];
		const away = slots[index + 1];
		if (home <= drawOrder.length && away <= drawOrder.length) {
			const match = pending.shift();
			if (match) {
				column.push(matchNode(match, []));
			}
		} else {
			const seeded = drawOrder[Math.min(home, away) - 1];
			column.push(byeNode(byes.shift() ?? seeded, []));
		}
	}
	return column;
}

function thirdPlaceMatch(days: TournamentDay[]): TournamentMatch | null {
	let best: TournamentMatch | null = null;
	let bestDayNumber = -1;
	for (const day of days) {
		for (const match of day.matches) {
			if (match.playoffRound !== "third_place") {
				continue;
			}
			if (day.number >= bestDayNumber) {
				best = match;
				bestDayNumber = day.number;
			}
		}
	}
	return best;
}

/** Days that participate in the main bracket tree (exclude third-place-only rounds). */
function eliminationDays(days: TournamentDay[]): TournamentDay[] {
	return days.filter(
		(day) =>
			mainMatches(day).length > 0 || (day.byeTeamIds?.length ?? 0) > 0,
	);
}

function eliminationSection(
	key: string,
	title: BracketTitle,
	days: TournamentDay[],
	thirdPlaceSource: TournamentDay[] = days,
): BracketSection {
	const columns = days.length > 0 ? [openingColumn(days[0])] : [];
	let previous = columns[0] ?? [];
	for (let round = 1; previous.length > 1; round += 1) {
		const matches = mainMatches(days[round]);
		const before = previous;
		previous = Array.from({ length: before.length / 2 }, (_, index) => {
			const feeders = [index * 2, index * 2 + 1];
			return matches[index]
				? matchNode(matches[index], feeders)
				: pendingNode(before, feeders);
		});
		columns.push(previous);
	}
	return {
		key,
		title,
		columns,
		thirdPlace: thirdPlaceMatch(thirdPlaceSource),
	};
}

// How many teams of a ranking branch play, as the server decides it.
function playingCount(teamCount: number): number {
	if (teamCount === 2 || teamCount % 4 === 0) {
		return teamCount;
	}
	return teamCount % 2 === 0 ? 4 : 2;
}

// One tree per branch: winners stay in it, each set of losers opens another one.
function abcdSections(days: TournamentDay[]): BracketSection[] {
	const byKey = new Map(days.map((day) => [day.bracketKey ?? "", day]));
	const sections: BracketSection[] = [];
	const addSection = (rootKey: string, from: number) => {
		const root = byKey.get(rootKey);
		if (!root) {
			return;
		}
		const teamCount = root.drawOrder?.length ?? 0;
		const columns: BracketNode[][] = [
			[
				...mainMatches(root).map((match) => matchNode(match, [])),
				...(root.exemptTeamIds ?? []).map((teamId) => byeNode(teamId, [])),
			],
		];
		const losers: [string, number][] = [[`${rootKey}/L`, columns[0].length]];
		let previous = columns[0];
		let key = rootKey;
		while (previous.length > 1) {
			key = `${key}/W`;
			const day = byKey.get(key);
			const matches = mainMatches(day);
			const before = previous;
			const playing = playingCount(before.length);
			previous = [
				...Array.from({ length: playing / 2 }, (_, index) => {
					const feeders = [index * 2, index * 2 + 1];
					return matches[index]
						? matchNode(matches[index], feeders)
						: pendingNode(before, feeders);
				}),
				...Array.from({ length: before.length - playing }, (_, index) => {
					const feeder = playing + index;
					return byeNode(winnerTeamId(before[feeder]), [feeder]);
				}),
			];
			columns.push(previous);
			losers.push([`${key}/L`, previous.length]);
		}
		sections.push({
			key: rootKey,
			title: { kind: "places", from, to: from + teamCount - 1 },
			columns,
			thirdPlace: null,
		});
		for (const [loserKey, upperCount] of losers.reverse()) {
			addSection(loserKey, from + upperCount);
		}
	};
	addSection("R", 1);
	return sections;
}
