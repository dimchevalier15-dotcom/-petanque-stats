import type { TournamentSearchResponse } from "../dto/tournament/TournamentSearchResponse";
import api from "./http";

export const adminTournamentsService = {
	async search(query: string): Promise<TournamentSearchResponse[]> {
		const { data } = await api.get<TournamentSearchResponse[]>(
			"/admin/tournaments/search",
			{ params: { q: query } },
		);
		return data;
	},
};