<template>
  <span class="medal" :class="tone ? `medal--${tone}` : ''" aria-hidden="true">
    <i v-if="icon" class="pi" :class="icon" />
    <strong v-else>{{ entry.result?.place ?? entry.result?.poolPlace ?? "–" }}</strong>
  </span>
</template>

<script setup lang="ts">
import { computed } from "vue";
import type { PlayerTournamentEntry } from "../../models/PlayerTournamentRecord";

const props = defineProps<{ entry: PlayerTournamentEntry }>();

const PODIUM_TONES: Partial<Record<string, string>> = {
	winner: "gold",
	runner_up: "silver",
	third: "bronze",
};

const podium = computed(() => PODIUM_TONES[props.entry.result?.level ?? ""]);

// A tournament left out of the stats keeps its icon but not its colour.
const tone = computed(() =>
	props.entry.countsInStats ? podium.value : undefined,
);

const icon = computed(() => {
	if (podium.value) {
		return "pi-trophy";
	}
	return !props.entry.result && props.entry.status !== "finished"
		? "pi-hourglass"
		: "";
});
</script>

<style scoped>
.medal {
  display: grid;
  place-items: center;
  width: 2.5rem;
  height: 2.5rem;
  border: 2px solid var(--app-border-strong);
  border-radius: 50%;
  color: var(--app-text-muted);
  font-size: 0.875rem;
}

.medal .pi {
  font-size: 1.1rem;
}

.medal--gold {
  border-color: var(--app-accent);
  color: var(--app-accent);
}

.medal--silver {
  border-color: #94a3b8;
  color: #94a3b8;
}

.medal--bronze {
  border-color: #c2794a;
  color: #c2794a;
}
</style>
