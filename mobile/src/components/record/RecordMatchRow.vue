<template>
  <li class="row" :class="outcome">
    <span class="context">{{ context }}</span>
    <span class="opponents">{{ opponents }}</span>
    <span class="score">{{ match.scoreFor }} – {{ match.scoreAgainst }}</span>
  </li>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import type { PlayerTournamentMatch } from "../../models/PlayerTournamentRecord";
import { formatTournamentPlayerName } from "../../utils/tournamentMatchSideName";

const props = defineProps<{
	match: PlayerTournamentMatch;
	tournamentName?: string;
}>();

const { t } = useI18n();

const context = computed(() => {
	const round = props.match.playoffRound
		? t(`tournaments.matches.rounds.${props.match.playoffRound}`)
		: `${t(`tournaments.formats.${props.match.system}.name`)} · ${t("playerRecord.round", { number: props.match.round })}`;
	return props.tournamentName ? `${props.tournamentName} · ${round}` : round;
});

const opponents = computed(() =>
	props.match.opponents.map(formatTournamentPlayerName).join(" / "),
);

const outcome = computed(() => {
	if (props.match.scoreFor === props.match.scoreAgainst) {
		return "";
	}
	return props.match.scoreFor > props.match.scoreAgainst ? "row--won" : "row--lost";
});
</script>

<style scoped>
.row {
  display: grid;
  grid-template-columns: 1fr auto;
  column-gap: var(--app-space-sm);
  padding: 0.4rem 0 0.4rem 0.6rem;
  border-left: 3px solid var(--app-border);
}

.row--won {
  border-left-color: var(--app-primary);
}

.row--lost {
  border-left-color: #c24141;
}

.context {
  grid-column: 1 / -1;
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
