<template>
  <section class="hl-card app-card">
    <h3 class="hl-title">{{ t('playerRecord.highlights.fannyTitle') }}</h3>
    <div class="versus">
      <p class="camp camp--for" data-cy="record-fanny-for">
        <strong>{{ highlights.fannyFor }}</strong>
        <span>{{ t('playerRecord.highlights.fannyFor') }}</span>
      </p>
      <span class="score" aria-hidden="true">13-0</span>
      <p class="camp camp--against" data-cy="record-fanny-against">
        <strong>{{ highlights.fannyAgainst }}</strong>
        <span>{{ t('playerRecord.highlights.fannyAgainst') }}</span>
      </p>
    </div>
    <div class="hl-bar" aria-hidden="true">
      <span class="won" :style="{ width: share(highlights.fannyFor, highlights.fannyAgainst) }" />
      <span class="lost" :style="{ width: share(highlights.fannyAgainst, highlights.fannyFor) }" />
    </div>
    <p class="hl-note center">
      {{ t('playerRecord.highlights.noFannyStreak', { count: highlights.longestNoFannyAgainstStreak }) }}
    </p>
  </section>

  <section class="hl-card app-card" data-cy="record-close-rate">
    <h3 class="hl-title">{{ t('playerRecord.highlights.clutch') }}</h3>
    <div class="clutch">
      <div class="gauge" :style="{ '--rate': `${highlights.closeWinRate ?? 0}%` }">
        <strong>{{ highlights.closeWinRate === null ? '–' : `${highlights.closeWinRate}%` }}</strong>
      </div>
      <div class="verdict">
        <strong>{{ t(`playerRecord.highlights.verdict.${verdict}`) }}</strong>
        <span class="hl-note">
          {{ t('playerRecord.highlights.closeDetail', { won: highlights.closeWon, lost: highlights.closeLost }) }}
        </span>
      </div>
    </div>
    <ul class="hl-stats">
      <li>
        <strong>{{ highlights.thirteenTwelveWon }}</strong>
        <span>{{ t('playerRecord.highlights.thirteenTwelveWon') }}</span>
      </li>
      <li>
        <strong>{{ highlights.thirteenTwelveLost }}</strong>
        <span>{{ t('playerRecord.highlights.thirteenTwelveLost') }}</span>
      </li>
      <li>
        <strong>{{ highlights.honorableLosses }}</strong>
        <span>{{ t('playerRecord.highlights.honorableLosses') }}</span>
      </li>
    </ul>
  </section>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import type { PlayerTournamentHighlights } from "../../../models/PlayerTournamentHighlights";
import "./highlights.css";

// Below this, a percentage says nothing about someone's nerves.
const VERDICT_MIN_MATCHES = 3;

const props = defineProps<{ highlights: PlayerTournamentHighlights }>();

const { t } = useI18n();

const verdict = computed(() => {
	const { closeWon, closeLost, closeWinRate } = props.highlights;
	if (closeWon + closeLost < VERDICT_MIN_MATCHES || closeWinRate === null) {
		return "unknown";
	}
	if (closeWinRate >= 60) {
		return "ice";
	}
	return closeWinRate >= 40 ? "edge" : "shaky";
});

function share(part: number, other: number): string {
	return part + other === 0 ? "0%" : `${(part / (part + other)) * 100}%`;
}
</script>

<style scoped>
.versus {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  align-items: center;
  gap: var(--app-space-sm);
}

.camp {
  display: grid;
  justify-items: center;
  margin: 0;
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.camp strong {
  font-size: 3rem;
  line-height: 1.05;
  font-variant-numeric: tabular-nums;
}

.camp--for strong {
  color: var(--app-success-text);
}

.camp--against strong {
  color: var(--app-danger-text);
}

.score {
  padding: 0.3rem 0.6rem;
  border: 2px solid var(--app-border-strong);
  border-radius: var(--app-radius-sm);
  font-size: 0.875rem;
  font-weight: 800;
}

.won {
  background: var(--app-success-text);
}

.lost {
  background: var(--app-danger-text);
}

.center {
  text-align: center;
}

.clutch {
  display: flex;
  align-items: center;
  gap: var(--app-space-lg);
}

.gauge {
  display: grid;
  flex-shrink: 0;
  place-items: center;
  width: 5.5rem;
  height: 5.5rem;
  border-radius: 50%;
  background:
    radial-gradient(closest-side, var(--app-surface) 76%, transparent 78%),
    conic-gradient(var(--app-primary) var(--rate), var(--app-border) 0);
  font-size: 1.15rem;
}

.verdict {
  display: grid;
  gap: 0.25rem;
}

.verdict strong {
  font-size: 1.1rem;
}
</style>
