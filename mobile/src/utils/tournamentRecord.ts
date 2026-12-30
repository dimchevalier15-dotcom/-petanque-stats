import type {
	PlayerTournamentEntry,
	PlayerTournamentMatch,
} from "../models/PlayerTournamentRecord";
import type { TournamentTeamPlayer } from "../models/TournamentTeam";

export interface RecordFilters {
	season: number | null;
	teamSize: number | null;
	registrations: readonly string[];
	showRefused: boolean;
}

export const DEFAULT_RECORD_REGISTRATIONS = ["official", "unofficial"] as const;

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
	/** Figures of the tournaments played together. */
	record: RecordSummary;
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
			filters.registrations.includes(entry.registration) &&
			(filters.showRefused || entry.participationCounted),
	);
}

export function matchBalance(matches: PlayerTournamentMatch[]): MatchBalance {
	const played = matches.filter((match) => !match.bye);
	return {
		won: played.filter((match) => match.scoreFor > match.scoreAgainst).length,
		lost: played.filter((match) => match.scoreFor < match.scoreAgainst).length,
	};
}

export type MatchOutcome = "won" | "lost" | "draw";

export function matchOutcome(match: PlayerTournamentMatch): MatchOutcome {
	if (match.scoreFor === match.scoreAgainst) {
		return "draw";
	}
	return match.scoreFor > match.scoreAgainst ? "won" : "lost";
}

export interface MatchPhase {
	key: string;
	/** Null for the final rounds, whatever system they come from. */
	system: string | null;
	matches: PlayerTournamentMatch[];
}

/** Keeps the playing order: a new phase starts whenever the system or the final rounds change. */
export function groupByPhase(matches: PlayerTournamentMatch[]): MatchPhase[] {
	const phases: MatchPhase[] = [];
	for (const match of matches) {
		const system = match.playoffRound ? null : match.system;
		const last = phases[phases.length - 1];
		if (last && last.system === system) {
			last.matches.push(match);
		} else {
			phases.push({ key: `${phases.length}-${system}`, system, matches: [match] });
		}
	}
	return phases;
}

export function winRate({ won, lost }: MatchBalance): number | null {
	const played = won + lost;
	return played === 0 ? null : Math.round((won / played) * 100);
}

/** Super mêlée stays in the history but never feeds a figure. Unrecorded ones count once the filter includes them. */
function counted(entries: PlayerTournamentEntry[]): PlayerTournamentEntry[] {
	return entries.filter(
		(entry) =>
			entry.participationCounted && !(entry.teamSize === null && entry.randomTeams),
	);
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
		{ player: TournamentTeamPlayer; entries: PlayerTournamentEntry[] }
	>();
	for (const entry of counted(entries).filter((item) => !item.randomTeams)) {
		for (const player of entry.teammates) {
			const partner = partners.get(player.id) ?? { player, entries: [] };
			partner.entries.push(entry);
			partners.set(player.id, partner);
		}
	}

	return [...partners.values()]
		.map(({ player, entries: shared }) => ({
			player,
			record: summarize(shared),
		}))
		.sort(
			(left, right) =>
				right.record.tournaments - left.record.tournaments ||
				right.record.won + right.record.lost - left.record.won - left.record.lost ||
				left.player.id - right.player.id,
		)
		.slice(0, PARTNER_LIMIT);
}
