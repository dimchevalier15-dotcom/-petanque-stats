<template>
  <RouterLink class="partner" :to="{ name: 'playerRecord', params: { id: partner.player.id } }">
    <span class="identity">
      <span class="name">{{ formatTournamentPlayerName(partner.player) }}</span>
      <RecordBalance :won="partner.record.won" :lost="partner.record.lost" />
    </span>
    <span class="pills">
      <span
        v-for="pill in pills"
        :key="pill.key"
        class="pill"
        :class="`pill--${pill.key}`"
        :title="t(`playerRecord.summary.${pill.key}`)"
      >
        <i v-if="pill.icon" class="pi" :class="pill.icon" aria-hidden="true" />
        <span v-else aria-hidden="true">{{ pill.symbol }}</span>
        <span class="visually-hidden">{{ t(`playerRecord.summary.${pill.key}`) }}</span>
        <strong>{{ pill.value }}</strong>
      </span>
    </span>
  </RouterLink>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { formatTournamentPlayerName } from "../../utils/tournamentMatchSideName";
import type { FrequentPartner } from "../../utils/tournamentRecord";
import RecordBalance from "./RecordBalance.vue";

const props = defineProps<{ partner: FrequentPartner }>();

const { t } = useI18n();

const pills = computed(() => {
	const { wins, podiums, quarters, roundsOf16 } = props.partner.record;
	return [
		{ key: "wins", icon: "pi-trophy", symbol: "", value: wins },
		{ key: "podiums", icon: "pi-star-fill", symbol: "", value: podiums },
		{ key: "quarters", icon: "", symbol: "¼", value: quarters },
		{ key: "roundsOf16", icon: "", symbol: "⅛", value: roundsOf16 },
	].filter((pill) => pill.value > 0);
});
</script>

<style scoped>
.partner {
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

.pills {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.3rem;
}

.pill {
  display: flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.15rem 0.45rem;
  border-radius: 999px;
  background: var(--app-surface-muted);
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.pill .pi {
  font-size: 0.7rem;
}

.pill strong {
  color: var(--app-text);
}

.pill--wins .pi {
  color: var(--app-accent);
}

.pill--podiums .pi {
  color: var(--app-primary);
}

.visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
}
</style>
