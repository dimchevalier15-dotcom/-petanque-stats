import type { PlayerTournamentEntry } from "../../models/PlayerTournamentRecord";
import type { PlayerItemDto } from "./PlayerItem";

export interface PlayerTournamentRecordResponseDto {
	player: PlayerItemDto;
	tournaments: PlayerTournamentEntry[];
}
