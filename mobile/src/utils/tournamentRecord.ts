import type {
	PlayerTournamentEntry,
	PlayerTournamentMatch,
} from "../models/PlayerTournamentRecord";
import type { TournamentTeamPlayer } from "../models/TournamentTeam";

export interface RecordFilters {
	season: number | null;
	teamSize: number | null;
	showUnrecorded: boolean;
}

export interface MatchBalance {
	won: number;
	lost: number;
}

export interface RecordSummary extends MatchBalance {
	tournaments: number;
	wins: number;
	podiums: number;
	quarters: number;
	roundsOf16: number;
	winRate: number | null;
	pointsFor: number;
	pointsAgainst: number;
}

export interface SharedMatch {
	tournamentName: string;
	match: PlayerTournamentMatch;
}

export interface HeadToHead {
	against: MatchBalance & { matches: SharedMatch[] };
	together: MatchBalance & { matches: SharedMatch[] };
}

export interface FrequentPartner {
	player: TournamentTeamPlayer;
	tournaments: number;
	winRate: number | null;
}

const PARTNER_LIMIT = 3;

export function seasonOf(entry: PlayerTournamentEntry): number {
	return Number(entry.date.slice(0, 4));
}

export function filterEntries(
	entries: PlayerTournamentEntry[],
	filters: RecordFilters,
): PlayerTournamentEntry[] {
	return entries.filter(
		(entry) =>
			(filters.season === null || seasonOf(entry) === filters.season) &&
			(filters.teamSize === null || entry.teamSize === filters.teamSize) &&
			(filters.showUnrecorded || entry.registration !== "unrecorded"),
	);
}

export function matchBalance(matches: PlayerTournamentMatch[]): MatchBalance {
	return {
		won: matches.filter((match) => match.scoreFor > match.scoreAgainst).length,
		lost: matches.filter((match) => match.scoreFor < match.scoreAgainst).length,
	};
}

export function winRate({ won, lost }: MatchBalance): number | null {
	const played = won + lost;
	return played === 0 ? null : Math.round((won / played) * 100);
}

/** Super mêlée stays in the history but never feeds a figure. */
function counted(entries: PlayerTournamentEntry[]): PlayerTournamentEntry[] {
	return entries.filter((entry) => entry.countsInStats);
}

export function summarize(entries: PlayerTournamentEntry[]): RecordSummary {
	const stats = counted(entries);
	const matches = stats.flatMap((entry) => entry.matches);
	const balance = matchBalance(matches);
	const reached = (...levels: string[]): number =>
		stats.filter((entry) => levels.includes(entry.result?.level ?? "")).length;

	return {
		...balance,
		tournaments: stats.length,
		wins: reached("winner"),
		podiums: reached("winner", "runner_up", "third"),
		quarters: reached("quarter"),
		roundsOf16: reached("round_of_16"),
		winRate: winRate(balance),
		pointsFor: matches.reduce((total, match) => total + match.scoreFor, 0),
		pointsAgainst: matches.reduce(
			(total, match) => total + match.scoreAgainst,
			0,
		),
	};
}

export function headToHead(
	entries: PlayerTournamentEntry[],
	viewerPlayerId: number,
): HeadToHead {
	const against: SharedMatch[] = [];
	const together: SharedMatch[] = [];
	const isViewer = (player: TournamentTeamPlayer): boolean =>
		player.id === viewerPlayerId;

	for (const entry of counted(entries)) {
		for (const match of entry.matches) {
			if (match.opponents.some(isViewer)) {
				against.push({ tournamentName: entry.name, match });
			} else if (match.partners.some(isViewer)) {
				together.push({ tournamentName: entry.name, match });
			}
		}
	}

	return {
		against: {
			...matchBalance(against.map((shared) => shared.match)),
			matches: against,
		},
		together: {
			...matchBalance(together.map((shared) => shared.match)),
			matches: together,
		},
	};
}

/** Drawn teams say nothing about who someone chooses to play with. */
export function frequentPartners(
	entries: PlayerTournamentEntry[],
): FrequentPartner[] {
	const partners = new Map<
		number,
		{ player: TournamentTeamPlayer; matches: PlayerTournamentMatch[]; tournaments: number }
	>();
	for (const entry of counted(entries).filter((item) => !item.randomTeams)) {
		for (const player of entry.teammates) {
			const partner = partners.get(player.id) ?? {
				player,
				matches: [],
				tournaments: 0,
			};
			partner.tournaments += 1;
			partner.matches.push(...entry.matches);
			partners.set(player.id, partner);
		}
	}

	return [...partners.values()]
		.sort(
			(left, right) =>
				right.tournaments - left.tournaments ||
				right.matches.length - left.matches.length ||
				left.player.id - right.player.id,
		)
		.slice(0, PARTNER_LIMIT)
		.map((partner) => ({
			player: partner.player,
			tournaments: partner.tournaments,
			winRate: winRate(matchBalance(partner.matches)),
		}));
}
