<template>
  <RouterLink class="interaction" :to="{ name: 'playerRecord', params: { id: player.id } }">
    <span class="identity">
      <span class="name">{{ formatTournamentPlayerName(player) }}</span>
      <span v-if="hint" class="hint">{{ hint }}</span>
    </span>
    <span class="figures">
      <strong v-if="winRate !== undefined" class="rate">{{ winRate }} %</strong>
      <RecordBalance :won="won" :lost="lost" />
    </span>
  </RouterLink>
</template>

<script setup lang="ts">
import { formatTournamentPlayerName } from "../../utils/tournamentMatchSideName";
import type { TournamentTeamPlayer } from "../../models/TournamentTeam";
import RecordBalance from "./RecordBalance.vue";

defineProps<{
	player: TournamentTeamPlayer;
	won: number;
	lost: number;
	winRate?: number;
	hint?: string;
}>();
</script>

<style scoped>
.interaction {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--app-space-sm);
  padding: 0.25rem 0;
  color: inherit;
  text-decoration: none;
}

.identity {
  display: grid;
  min-width: 0;
}

.name {
  font-size: 0.875rem;
  overflow-wrap: anywhere;
}

.hint {
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.figures {
  display: grid;
  justify-items: end;
  gap: 0.1rem;
}

.rate {
  font-size: 0.8125rem;
}
</style>
