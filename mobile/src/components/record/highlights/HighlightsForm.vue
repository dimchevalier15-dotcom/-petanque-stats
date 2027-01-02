<template>
  <section class="hl-card app-card form" :class="`form--${highlights.currentStreakKind ?? 'none'}`" data-cy="record-form">
    <div class="streak">
      <span class="flame" aria-hidden="true"><i class="pi" :class="icon" /></span>
      <strong>{{ highlights.currentStreakKind ? highlights.currentStreak : "–" }}</strong>
      <span>{{ t(`playerRecord.highlights.streak.${highlights.currentStreakKind ?? 'none'}`, highlights.currentStreak) }}</span>
    </div>

    <div class="recent">
      <h3 class="hl-title">{{ t('playerRecord.highlights.recent') }}</h3>
      <ol class="results">
        <li
          v-for="(result, index) in highlights.recentResults"
          :key="index"
          class="result"
          :class="`result--${outcome(result)}`"
          :aria-label="`${t(`playerRecord.outcome.${outcome(result)}`)} ${result.scoreFor}-${result.scoreAgainst}`"
        >
          {{ result.scoreFor }}-{{ result.scoreAgainst }}
        </li>
      </ol>
    </div>

    <p class="hl-note records">
      <span>{{ t('playerRecord.highlights.longestWinStreak') }} <strong>{{ highlights.longestWinStreak }}</strong></span>
      <span>{{ t('playerRecord.highlights.longestLossStreak') }} <strong>{{ highlights.longestLossStreak }}</strong></span>
    </p>
  </section>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import type { PlayerTournamentHighlights } from "../../../models/PlayerTournamentHighlights";
import "./highlights.css";

const props = defineProps<{ highlights: PlayerTournamentHighlights }>();

const { t } = useI18n();

const icon = computed(() => {
	const kind = props.highlights.currentStreakKind;
	if (kind === "won") {
		return "pi-bolt";
	}
	return kind === "lost" ? "pi-replay" : "pi-minus";
});

function outcome(result: { scoreFor: number; scoreAgainst: number }):
	| "won"
	| "lost"
	| "draw" {
	if (result.scoreFor === result.scoreAgainst) {
		return "draw";
	}
	return result.scoreFor > result.scoreAgainst ? "won" : "lost";
}
</script>

<style scoped>
.streak {
  display: grid;
  grid-template-columns: auto auto minmax(0, 1fr);
  align-items: center;
  gap: var(--app-space-md);
}

.streak strong {
  font-size: 2.5rem;
  line-height: 1;
  font-variant-numeric: tabular-nums;
}

.streak > span:last-child {
  font-weight: 700;
  line-height: 1.25;
}

.flame {
  display: grid;
  place-items: center;
  width: 3rem;
  height: 3rem;
  border-radius: 50%;
  background: var(--app-surface-muted);
  color: var(--app-text-muted);
}

.flame .pi {
  font-size: 1.35rem;
}

.form--won .flame {
  background: var(--app-success-badge-bg);
  color: var(--app-success-text);
}

.form--lost .flame {
  background: var(--app-danger-bg);
  color: var(--app-danger-text);
}

.recent {
  display: grid;
  gap: var(--app-space-sm);
}

.results {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 0.35rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.result {
  padding: 0.4rem 0;
  border-radius: var(--app-radius-sm);
  background: var(--app-surface-muted);
  text-align: center;
  font-size: 0.8125rem;
  font-weight: 700;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

.result--won {
  background: var(--app-success-badge-bg);
  color: var(--app-success-text);
}

.result--lost {
  background: var(--app-danger-bg);
  color: var(--app-danger-text);
}

.result:last-child {
  box-shadow: inset 0 0 0 2px currentColor;
}

.records {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: var(--app-space-xs) var(--app-space-md);
}

.records strong {
  color: var(--app-text);
}
</style>
