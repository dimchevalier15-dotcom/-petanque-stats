import type { CreateTournamentRequest } from "../dto/tournament/CreateTournamentRequest";
import type { UpdateTournamentRequest } from "../dto/tournament/UpdateTournamentRequest";
import type { TournamentDetailResponse } from "../dto/tournament/TournamentDetailResponse";
import type {
	PlayerTournamentDay,
	PlayerTournamentDaySummary,
} from "../dto/tournament/PlayerTournamentDayResponse";
import type { TournamentSummaryResponse } from "../dto/tournament/TournamentSummaryResponse";
import type { TournamentUserSearchResponse } from "../dto/tournament/TournamentUserSearchResponse";
import type { TournamentDetail } from "../models/TournamentDetail";
import { DEFAULT_TOURNAMENT_REGISTRATION } from "../models/TournamentRegistration";
import { mapTournamentRanking } from "../models/TournamentStanding";
import type { TournamentSummary } from "../models/TournamentSummary";
import axios from "axios";
import api from "./http";
import { getApiBaseUrl } from "../utils/apiBaseUrl";

const publicApi = axios.create({
	baseURL: getApiBaseUrl(),
});

function toSummary(dto: TournamentSummaryResponse): TournamentSummary {
	return {
		id: dto.id,
		name: dto.name,
		description: dto.description,
		status: dto.status,
		format: dto.format,
		startsAt: dto.startsAt,
		endsAt: dto.endsAt,
		createdAt: dto.createdAt ?? "",
		viewerIsAdmin: dto.viewerIsAdmin === true,
		viewerParticipationCounted: dto.viewerParticipationCounted ?? null,
	};
}

function toDetail(dto: TournamentDetailResponse): TournamentDetail {
	return {
		...toSummary(dto),
		publicUuid: dto.publicUuid,
		minPlayersPerTeam: dto.minPlayersPerTeam,
		maxPlayersPerTeam: dto.maxPlayersPerTeam,
		pointsForWin: dto.pointsForWin,
		pointsForDraw: dto.pointsForDraw,
		drawsAllowed: dto.drawsAllowed,
		numberOfLanes: dto.numberOfLanes,
		excludedLaneNumbers: [...dto.excludedLaneNumbers],
		stages: (dto.stages ?? []).map((stage) => ({
			...stage,
			settings: { ...stage.settings },
			ranking: mapTournamentRanking(stage.ranking),
			seeds: [...(stage.seeds ?? [])],
		})),
		meleePlayers: (dto.meleePlayers ?? []).map((player) => ({ ...player })),
		seedingLocked: dto.seedingLocked === true,
		rules: dto.rules ?? null,
		registration: dto.registration ?? DEFAULT_TOURNAMENT_REGISTRATION,
		viewerParticipationCounted: dto.viewerParticipationCounted ?? null,
		country: dto.country ?? null,
		viewerIsAdmin: dto.viewerIsAdmin,
		viewerTeamId: dto.viewerTeamId,
		canFinish: dto.canFinish === true,
		teams: dto.teams.map((team) => ({
			id: team.id,
			name: team.name,
			customName: team.customName ?? "",
			seeding: team.seeding ?? null,
			players: team.players.map((player) => ({ ...player })),
		})),
		members: dto.members?.map((member) => ({ ...member })) ?? null,
		days: dto.days.map((day) => ({
			...day,
			excludedLaneNumbers: [...day.excludedLaneNumbers],
			usableLaneNumbers: [...day.usableLaneNumbers],
			byeTeamIds: [...(day.byeTeamIds ?? [])],
			exemptTeamIds: [...(day.exemptTeamIds ?? [])],
			bracketKey: day.bracketKey ?? null,
			matches: day.matches.map((match) => ({
				...match,
				wave: match.wave ?? 1,
				team1: { ...match.team1 },
				team2: { ...match.team2 },
			})),
		})),
		ranking: mapTournamentRanking(dto.ranking),
	};
}

export const tournamentsService = {
	async list(): Promise<TournamentSummary[]> {
		const { data } = await api.get<TournamentSummaryResponse[]>("/tournaments");
		return data.map(toSummary);
	},
	async get(id: number): Promise<TournamentDetail> {
		const { data } = await api.get<TournamentDetailResponse>(
			`/tournaments/${id}`,
		);
		return toDetail(data);
	},
	async getPublic(publicUuid: string): Promise<TournamentDetail> {
		const { data } = await publicApi.get<TournamentDetailResponse>(
			`/public/tournaments/${publicUuid}`,
		);
		return toDetail(data);
	},
	async create(payload: CreateTournamentRequest): Promise<TournamentDetail> {
		const { data } = await api.post<TournamentDetailResponse>(
			"/tournaments",
			payload,
		);
		return toDetail(data);
	},
	async updateParticipation(
		id: number,
		counted: boolean,
	): Promise<TournamentDetail> {
		const { data } = await api.put<TournamentDetailResponse>(
			`/tournaments/${id}/participation`,
			{ counted },
		);
		return toDetail(data);
	},
	async update(
		id: number,
		payload: UpdateTournamentRequest,
	): Promise<TournamentDetail> {
		const { data } = await api.put<TournamentDetailResponse>(
			`/tournaments/${id}`,
			payload,
		);
		return toDetail(data);
	},
	async searchUsers(query: string): Promise<TournamentUserSearchResponse[]> {
		const { data } = await api.get<TournamentUserSearchResponse[]>(
			"/tournaments/user-search",
			{ params: { q: query } },
		);
		return data;
	},
	async addMember(
		tournamentId: number,
		userId: number,
		admin = false,
	): Promise<TournamentDetail> {
		const { data } = await api.post<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/members`,
			{ userId, admin },
		);
		return toDetail(data);
	},
	async updateMember(
		tournamentId: number,
		userId: number,
		admin: boolean,
	): Promise<TournamentDetail> {
		const { data } = await api.patch<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/members/${userId}`,
			{ admin },
		);
		return toDetail(data);
	},
	async removeMember(
		tournamentId: number,
		userId: number,
	): Promise<TournamentDetail> {
		const { data } = await api.delete<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/members/${userId}`,
		);
		return toDetail(data);
	},
	async createTeam(
		tournamentId: number,
		name: string,
		playerIds: number[],
		seeding?: number | null,
	): Promise<TournamentDetail> {
		const { data } = await api.post<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/teams`,
			{ name, playerIds, ...(seeding === undefined || seeding === null ? {} : { seeding }) },
		);
		return toDetail(data);
	},
	async updateSeeding(
		tournamentId: number,
		teamId: number,
		seeding: number,
	): Promise<TournamentDetail> {
		const { data } = await api.put<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/teams/${teamId}/seeding`,
			{ seeding },
		);
		return toDetail(data);
	},
	async renameTeam(
		tournamentId: number,
		teamId: number,
		name: string,
	): Promise<TournamentDetail> {
		const { data } = await api.patch<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/teams/${teamId}`,
			{ name },
		);
		return toDetail(data);
	},
	async delete(tournamentId: number): Promise<void> {
		await api.delete(`/tournaments/${tournamentId}`);
	},
	async deleteTeam(
		tournamentId: number,
		teamId: number,
	): Promise<TournamentDetail> {
		const { data } = await api.delete<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/teams/${teamId}`,
		);
		return toDetail(data);
	},
	async addMeleePlayer(tournamentId: number, playerId: number): Promise<TournamentDetail> {
		const { data } = await api.post<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/melee-players`,
			{ playerId },
		);
		return toDetail(data);
	},
	async removeMeleePlayer(tournamentId: number, playerId: number): Promise<TournamentDetail> {
		const { data } = await api.delete<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/melee-players/${playerId}`,
		);
		return toDetail(data);
	},
	async addPlayer(
		tournamentId: number,
		teamId: number,
		playerId: number,
	): Promise<TournamentDetail> {
		const { data } = await api.post<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/teams/${teamId}/players`,
			{ playerId },
		);
		return toDetail(data);
	},
	async removePlayer(
		tournamentId: number,
		teamId: number,
		playerId: number,
	): Promise<TournamentDetail> {
		const { data } = await api.delete<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/teams/${teamId}/players/${playerId}`,
		);
		return toDetail(data);
	},
	async finish(tournamentId: number): Promise<TournamentDetail> {
		const { data } = await api.post<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/finish`,
		);
		return toDetail(data);
	},
	async generateRound(tournamentId: number): Promise<TournamentDetail> {
		const { data } = await api.post<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/rounds`,
		);
		return toDetail(data);
	},
	async generateDay(
		tournamentId: number,
		payload: {
			absentTeamIds: number[];
			fakeTeamNames: string[];
			excludedLaneNumbers: number[];
		},
	): Promise<TournamentDetail> {
		await api.post(`/tournaments/${tournamentId}/days`, payload);
		return this.get(tournamentId);
	},
	async createCatchUpMatch(
		tournamentId: number,
		payload: { team1Id: number; team2Id: number; laneNumber: number },
	): Promise<TournamentDetail> {
		const { data } = await api.post<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/catch-up-matches`,
			payload,
		);
		return toDetail(data);
	},
	async closeDay(
		tournamentId: number,
		dayId: number,
	): Promise<TournamentDetail> {
		await api.post(`/tournaments/${tournamentId}/days/${dayId}/close`);
		return this.get(tournamentId);
	},
	async reopenDay(
		tournamentId: number,
		dayId: number,
	): Promise<TournamentDetail> {
		await api.post(`/tournaments/${tournamentId}/days/${dayId}/reopen`);
		return this.get(tournamentId);
	},
	async deleteMatch(tournamentId: number, matchId: number): Promise<TournamentDetail> {
		const { data } = await api.delete<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/matches/${matchId}`,
		);
		return toDetail(data);
	},
	async deleteDay(tournamentId: number, dayId: number): Promise<TournamentDetail> {
		const { data } = await api.delete<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/days/${dayId}`,
		);
		return toDetail(data);
	},
	async updateDayMatches(
		tournamentId: number,
		dayId: number,
		matches: {
			matchId: number;
			team1Id?: number;
			team2Id?: number;
			laneNumber?: number;
		}[],
		byeTeamIds?: number[],
	): Promise<TournamentDetail> {
		const { data } = await api.put<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/days/${dayId}/matches`,
			{ matches, ...(byeTeamIds ? { byeTeamIds } : {}) },
		);
		return toDetail(data);
	},
	async updateScore(
		tournamentId: number,
		matchId: number,
		payload:
			| { score1: number | null; score2: number | null; live?: boolean }
			| { clear: true },
	): Promise<TournamentDetail> {
		await api.patch(
			`/tournaments/${tournamentId}/matches/${matchId}/score`,
			payload,
		);
		return this.get(tournamentId);
	},
	async generatePlayoffs(tournamentId: number): Promise<TournamentDetail> {
		const { data } = await api.post<TournamentDetailResponse>(
			`/tournaments/${tournamentId}/playoffs`,
		);
		return toDetail(data);
	},
	async listToday(): Promise<PlayerTournamentDaySummary[]> {
		const { data } = await api.get<PlayerTournamentDaySummary[]>(
			"/me/tournament-days",
		);
		return data;
	},
	async getPlayerDay(tournamentId: number): Promise<PlayerTournamentDay> {
		const { data } = await api.get<PlayerTournamentDay>(
			`/tournaments/${tournamentId}/player-day`,
		);
		return {
			...data,
			currentDay: data.currentDay
				? {
						...data.currentDay,
						excludedLaneNumbers: [...data.currentDay.excludedLaneNumbers],
						usableLaneNumbers: [...data.currentDay.usableLaneNumbers],
						byeTeamIds: [...(data.currentDay.byeTeamIds ?? [])],
						exemptTeamIds: [...(data.currentDay.exemptTeamIds ?? [])],
						bracketKey: data.currentDay.bracketKey ?? null,
						matches: data.currentDay.matches.map((match) => ({
							...match,
							wave: match.wave ?? 1,
							team1: { ...match.team1 },
							team2: { ...match.team2 },
						})),
					}
				: null,
			teams: (data.teams ?? []).map((team) => ({
				...team,
				players: team.players.map((player) => ({ ...player })),
			})),
			meleePlayers: (data.meleePlayers ?? []).map((player) => ({ ...player })),
		};
	},
};
