<template>
  <li class="row">
    <component
      :is="match.statsGameId ? RouterLink : 'div'"
      class="line"
      :class="{ 'line--link': Boolean(match.statsGameId) }"
      v-bind="match.statsGameId ? { to: { name: 'matchSummary', params: { id: match.statsGameId } } } : {}"
    >
      <span class="outcome" :class="`outcome--${outcome}`">{{ outcomeLabel }}</span>
      <span class="main">
        <small class="context">{{ context }}</small>
        <span class="opponents">{{ opponents }}</span>
        <small v-if="rates" class="rates">{{ rates }}</small>
      </span>
      <span class="score">{{ match.bye ? '—' : `${match.scoreFor} – ${match.scoreAgainst}` }}</span>
    </component>
  </li>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { RouterLink } from "vue-router";
import type { PlayerTournamentMatch } from "../../models/PlayerTournamentRecord";
import { formatTournamentPlayerName } from "../../utils/tournamentMatchSideName";
import { matchOutcome } from "../../utils/tournamentRecord";

const props = defineProps<{
	match: PlayerTournamentMatch;
	/** Set outside a tournament card, where the phase heading is missing. */
	tournamentName?: string;
}>();

const shownTournament = computed(() => props.tournamentName ?? props.match.tournamentName ?? undefined);

const { t } = useI18n();

const context = computed(() => {
	const { playoffRound, system, round } = props.match;
	if (playoffRound) {
		const label = t(`tournaments.matches.rounds.${playoffRound}`);
		return shownTournament.value ? `${shownTournament.value} · ${label}` : label;
	}
	if (!shownTournament.value) {
		return t("playerRecord.round", { number: round });
	}
	return `${shownTournament.value} · ${t(`tournaments.formats.${system}.name`)} · ${t("playerRecord.round", { number: round })}`;
});

const opponents = computed(() => {
	if (props.match.bye) {
		return t("playerDay.bye");
	}
	const names = props.match.opponents.map(formatTournamentPlayerName).filter((name) => name !== "");
	if (names.length > 0) {
		return names.join(" / ");
	}
	return props.match.opponentName?.trim() || t("playerRecord.noOpponent");
});

const outcome = computed(() => (props.match.bye ? "bye" : matchOutcome(props.match)));

const outcomeLabel = computed(() =>
	props.match.bye ? t("playerDay.byeShort") : t(`playerRecord.outcome.${outcome.value}`),
);

const rates = computed(() => {
	const parts = [];
	if (props.match.shootingRate != null) {
		parts.push(t("playerRecord.matchStats.shooting", { rate: props.match.shootingRate }));
	}
	if (props.match.pointingRate != null) {
		parts.push(t("playerRecord.matchStats.pointing", { rate: props.match.pointingRate }));
	}
	if (parts.length === 0 && props.match.statsGameId) {
		return t("playerRecord.matchStats.open");
	}
	return parts.join(" · ");
});
</script>

<style scoped>
.row {
  min-width: 0;
}

.line {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--app-space-sm);
  color: inherit;
  text-decoration: none;
}

.line--link {
  cursor: pointer;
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

.outcome--bye {
  background: var(--app-surface-muted);
  color: var(--app-text-muted);
}

.main {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  column-gap: 0.5rem;
  min-width: 0;
}

.context,
.rates {
  font-size: 0.6875rem;
  color: var(--app-text-muted);
}

.rates {
  flex-basis: 100%;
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
