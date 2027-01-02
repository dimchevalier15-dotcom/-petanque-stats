import api from './http'
import type { CreatePlayerRequest } from '../dto/player/CreatePlayerRequest'
import type { CreatePlayerResponseDto } from '../dto/player/CreatePlayerResponse'
import type { PlayerItemDto } from '../dto/player/PlayerItem'
import type { PlayerTournamentRecordResponseDto } from '../dto/player/PlayerTournamentRecordResponse'
import type { Player } from '../models/Player'
import type { PlayerTournamentRecord } from '../models/PlayerTournamentRecord'
import type {
  PlayerTournamentInteractions,
  PlayerTournamentInteractionsQuery,
} from '../models/PlayerTournamentInteractions'
import type { PlayerTournamentHighlights } from '../models/PlayerTournamentHighlights'

function toModel(dto: PlayerItemDto): Player {
  return {
    id: dto.id,
    firstName: dto.firstName,
    lastName: dto.lastName,
    nickname: dto.nickname,
    clubId: dto.clubId ?? null,
    clubName: dto.clubName ?? null,
  }
}

export const playersService = {
  async create(payload: CreatePlayerRequest): Promise<Player> {
    const { data } = await api.post<CreatePlayerResponseDto>('/players', payload)
    return toModel(data)
  },
  async search(q: string, options?: { unlinkedOnly?: boolean }): Promise<Player[]> {
    const { data } = await api.get<PlayerItemDto[]>('/players', {
      params: { q, unlinkedOnly: options?.unlinkedOnly ? true : undefined },
    })
    return data.map(toModel)
  },
  async getById(id: number): Promise<Player> {
    const { data } = await api.get<PlayerItemDto>(`/players/${id}`)
    return toModel(data)
  },
  async getTournamentRecord(id: number): Promise<PlayerTournamentRecord> {
    const { data } = await api.get<PlayerTournamentRecordResponseDto>(`/players/${id}/tournament-record`)
    return { player: toModel(data.player), tournaments: data.tournaments }
  },
  async getTournamentInteractions(
    id: number,
    query: PlayerTournamentInteractionsQuery,
  ): Promise<PlayerTournamentInteractions> {
    const { data } = await api.get<PlayerTournamentInteractions>(`/players/${id}/tournament-record/players`, {
      params: {
        season: query.season ?? undefined,
        teamSize: query.teamSize ?? undefined,
        registrations: query.registrations.join(','),
        showRefused: query.showRefused ? true : undefined,
      },
    })
    return data
  },
  async getTournamentHighlights(
    id: number,
    query: PlayerTournamentInteractionsQuery,
  ): Promise<PlayerTournamentHighlights> {
    const { data } = await api.get<PlayerTournamentHighlights>(`/players/${id}/tournament-record/highlights`, {
      params: {
        season: query.season ?? undefined,
        teamSize: query.teamSize ?? undefined,
        registrations: query.registrations.join(','),
        showRefused: query.showRefused ? true : undefined,
      },
    })
    return data
  },
  async placeholderPlayerIds(): Promise<number[]> {
    const { data } = await api.get<{ playerIds: number[] }>('/players/placeholders')
    return data.playerIds
  },
}
