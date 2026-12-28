<template>
  <li class="row">
    <span class="outcome" :class="`outcome--${outcome}`">{{ t(`playerRecord.outcome.${outcome}`) }}</span>
    <span class="main">
      <small class="context">{{ context }}</small>
      <span class="opponents">{{ opponents }}</span>
    </span>
    <span class="score">{{ match.scoreFor }} – {{ match.scoreAgainst }}</span>
  </li>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import type { PlayerTournamentMatch } from "../../models/PlayerTournamentRecord";
import { formatTournamentPlayerName } from "../../utils/tournamentMatchSideName";
import { matchOutcome } from "../../utils/tournamentRecord";

const props = defineProps<{
	match: PlayerTournamentMatch;
	/** Set outside a tournament card, where the phase heading is missing. */
	tournamentName?: string;
}>();

const { t } = useI18n();

const context = computed(() => {
	const { playoffRound, system, round } = props.match;
	if (playoffRound) {
		const label = t(`tournaments.matches.rounds.${playoffRound}`);
		return props.tournamentName ? `${props.tournamentName} · ${label}` : label;
	}
	if (!props.tournamentName) {
		return t("playerRecord.round", { number: round });
	}
	return `${props.tournamentName} · ${t(`tournaments.formats.${system}.name`)} · ${t("playerRecord.round", { number: round })}`;
});

const opponents = computed(
	() =>
		props.match.opponents.map(formatTournamentPlayerName).join(" / ") ||
		t("playerRecord.noOpponent"),
);

const outcome = computed(() => matchOutcome(props.match));
</script>

<style scoped>
.row {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--app-space-sm);
}

.outcome {
  display: grid;
  place-items: center;
  width: 1.4rem;
  height: 1.4rem;
  border-radius: 50%;
  background: var(--app-surface-muted);
  font-size: 0.6875rem;
  font-weight: 800;
}

.outcome--won {
  background: var(--app-success-badge-bg);
  color: var(--app-success-text);
}

.outcome--lost {
  background: var(--app-danger-bg);
  color: var(--app-danger-text);
}

.main {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  column-gap: 0.5rem;
  min-width: 0;
}

.context {
  font-size: 0.6875rem;
  color: var(--app-text-muted);
}

.opponents {
  font-size: 0.8125rem;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.score {
  font-size: 0.875rem;
  font-weight: 800;
  white-space: nowrap;
}
</style>
