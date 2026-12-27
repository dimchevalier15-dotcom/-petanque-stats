/** How much a tournament counts: an unrecorded one stays out of the player records. */
export const TOURNAMENT_REGISTRATIONS = [
	"unrecorded",
	"unofficial",
	"official",
] as const;

export type TournamentRegistration = (typeof TOURNAMENT_REGISTRATIONS)[number];

export const DEFAULT_TOURNAMENT_REGISTRATION: TournamentRegistration =
	"unofficial";
