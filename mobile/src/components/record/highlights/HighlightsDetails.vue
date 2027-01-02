<template>
  <section class="hl-card app-card">
    <div class="hl-head">
      <h3 class="hl-title">{{ t('playerRecord.highlights.scores') }}</h3>
      <span class="hl-pill">{{ t('playerRecord.highlights.pointDiff', { diff: signedDiff }) }}</span>
    </div>
    <div class="averages">
      <p><strong>{{ highlights.avgPointsFor ?? '–' }}</strong><span>{{ t('playerRecord.highlights.avgFor') }}</span></p>
      <p><strong>{{ highlights.avgPointsAgainst ?? '–' }}</strong><span>{{ t('playerRecord.highlights.avgAgainst') }}</span></p>
    </div>
    <template v-if="highlights.won > 0">
      <p class="hl-note">{{ t('playerRecord.highlights.winProfile', { count: highlights.won }) }}</p>
      <div class="hl-bar profile" aria-hidden="true">
        <span
          v-for="part in winProfile"
          :key="part.key"
          :class="`part--${part.key}`"
          :style="{ width: `${(part.value / highlights.won) * 100}%` }"
        />
      </div>
      <ul class="legend">
        <li v-for="part in winProfile" :key="part.key">
          <span class="dot" :class="`part--${part.key}`" aria-hidden="true" />
          {{ t(`playerRecord.highlights.${part.key}`) }} <strong>{{ part.value }}</strong>
        </li>
      </ul>
    </template>
  </section>

  <section class="hl-card app-card">
    <div class="hl-head">
      <h3 class="hl-title">{{ t('playerRecord.highlights.playoffs') }}</h3>
      <span v-if="highlights.playoffWinRate !== null" class="hl-pill">
        {{ t('playerRecord.highlights.playoffRate', { rate: highlights.playoffWinRate }) }}
      </span>
    </div>
    <p v-if="highlights.playoffWinRate === null" class="hl-note">{{ t('playerRecord.highlights.noPlayoff') }}</p>
    <ul v-else class="rounds">
      <li v-for="round in rounds" :key="round.key">
        <span>{{ t(`playerRecord.highlights.${round.key}`) }}</span>
        <span class="hl-bar" aria-hidden="true">
          <span class="part--won" :style="{ width: `${round.rate ?? 0}%` }" />
          <span v-if="round.rate !== null" class="part--lost" :style="{ width: `${100 - round.rate}%` }" />
        </span>
        <strong>
          {{ round.rate === null ? '–' : t('playerRecord.highlights.roundBalance', { won: round.won, lost: round.lost }) }}
        </strong>
      </li>
    </ul>
  </section>

  <section class="hl-card app-card">
    <h3 class="hl-title">{{ t('playerRecord.highlights.regularity') }}</h3>
    <ul class="hl-stats">
      <li>
        <strong>{{ highlights.unbeatenTournaments }}</strong>
        <span>{{ t('playerRecord.highlights.unbeaten') }}</span>
      </li>
      <li>
        <strong>{{ highlights.dominantTournaments }}</strong>
        <span>{{ t('playerRecord.highlights.dominant') }}</span>
      </li>
      <li>
        <strong>{{ highlights.wonAtThirteenRate === null ? '–' : `${highlights.wonAtThirteenRate}%` }}</strong>
        <span>{{ t('playerRecord.highlights.wonAtThirteen') }}</span>
      </li>
    </ul>
  </section>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import type { PlayerTournamentHighlights } from "../../../models/PlayerTournamentHighlights";
import "./highlights.css";

const props = defineProps<{ highlights: PlayerTournamentHighlights }>();

const { t } = useI18n();

const signedDiff = computed(() => {
	const diff = props.highlights.pointDiff;
	return diff > 0 ? `+${diff}` : String(diff);
});

const winProfile = computed(() => {
	const { won, wideWins, tightWins } = props.highlights;
	return [
		{ key: "wideWins", value: wideWins },
		{ key: "regularWins", value: won - wideWins - tightWins },
		{ key: "tightWins", value: tightWins },
	];
});

const rounds = computed(() => {
	const data = props.highlights;
	return [
		{
			key: "quarters",
			won: data.quarterWon,
			lost: data.quarterLost,
			rate: data.quarterWinRate,
		},
		{
			key: "semis",
			won: data.semiWon,
			lost: data.semiLost,
			rate: data.semiWinRate,
		},
		{
			key: "finals",
			won: data.finalWon,
			lost: data.finalLost,
			rate: data.finalWinRate,
		},
	];
});
</script>

<style scoped>
.averages {
  display: grid;
  grid-template-columns: 1fr 1fr;
  text-align: center;
}

.averages p {
  display: grid;
  margin: 0;
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.averages p + p {
  border-left: 1px solid var(--app-border);
}

.averages strong {
  font-size: 2rem;
  line-height: 1.1;
  color: var(--app-text);
  font-variant-numeric: tabular-nums;
}

.profile {
  gap: 2px;
}

.part--wideWins,
.part--won {
  background: var(--app-success-text);
}

.part--regularWins {
  background: var(--app-primary);
}

.part--tightWins {
  background: var(--app-accent);
}

.part--lost {
  background: var(--app-danger-text);
}

.legend,
.rounds {
  margin: 0;
  padding: 0;
  list-style: none;
}

.legend {
  display: flex;
  flex-wrap: wrap;
  gap: var(--app-space-xs) var(--app-space-md);
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.legend strong {
  color: var(--app-text);
}

.dot {
  display: inline-block;
  width: 0.5rem;
  height: 0.5rem;
  margin-right: 0.2rem;
  border-radius: 50%;
}

.rounds {
  display: grid;
  gap: var(--app-space-sm);
}

.rounds li {
  display: grid;
  grid-template-columns: 4.5rem minmax(0, 1fr) 4.5rem;
  align-items: center;
  gap: var(--app-space-sm);
  font-size: 0.8125rem;
}

.rounds strong {
  text-align: right;
  font-variant-numeric: tabular-nums;
}
</style>
