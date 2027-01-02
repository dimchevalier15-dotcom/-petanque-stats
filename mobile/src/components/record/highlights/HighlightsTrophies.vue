<template>
  <section class="hl-card app-card" data-cy="record-trophies">
    <div class="hl-head">
      <h3 class="hl-title">{{ t('playerRecord.highlights.badges') }}</h3>
      <span class="hl-pill">{{ unlocked }} / {{ badges.length }}</span>
    </div>
    <ul class="trophies">
      <li v-for="badge in badges" :key="badge.id" class="trophy" :class="{ 'trophy--on': badge.unlocked }">
        <span class="medal" aria-hidden="true">
          <i class="pi" :class="badge.unlocked ? ICONS[badge.id] : 'pi-lock'" />
        </span>
        <span class="text">
          <strong>{{ t(`playerRecord.highlights.badge.${badge.id}`) }}</strong>
          <span>{{ t(`playerRecord.highlights.badgeHint.${badge.id}`) }}</span>
          <span v-if="!badge.unlocked && badge.target > 1" class="hl-bar" aria-hidden="true">
            <span class="fill" :style="{ width: `${(badge.current / badge.target) * 100}%` }" />
          </span>
        </span>
        <i v-if="badge.unlocked" class="pi pi-check state" :aria-label="t('playerRecord.highlights.unlocked')" />
        <span v-else class="state">{{ badge.current }}/{{ badge.target }}</span>
      </li>
    </ul>
  </section>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import type { PlayerTournamentHighlightBadge } from "../../../models/PlayerTournamentHighlights";
import "./highlights.css";

const ICONS: Record<string, string> = {
	first_fanny: "pi-star-fill",
	ten_fannies: "pi-crown",
	ten_close_wins: "pi-heart-fill",
	five_win_streak: "pi-bolt",
	unbeaten_tournament: "pi-shield",
};

const props = defineProps<{ badges: PlayerTournamentHighlightBadge[] }>();

const { t } = useI18n();

const unlocked = computed(
	() => props.badges.filter((badge) => badge.unlocked).length,
);
</script>

<style scoped>
.trophies {
  display: grid;
  gap: var(--app-space-sm);
  margin: 0;
  padding: 0;
  list-style: none;
}

.trophy {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--app-space-md);
  padding: var(--app-space-sm) var(--app-space-md);
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius);
}

.trophy--on {
  border-color: var(--app-accent);
}

.medal {
  display: grid;
  place-items: center;
  width: 2.5rem;
  height: 2.5rem;
  border: 2px dashed var(--app-border-strong);
  border-radius: 50%;
  color: var(--app-text-subtle);
}

.trophy--on .medal {
  border-style: solid;
  border-color: var(--app-accent);
  background: var(--app-accent);
  color: #fff;
}

.text {
  display: grid;
  gap: 0.15rem;
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.text strong {
  font-size: 0.875rem;
  color: var(--app-text);
}

.text .hl-bar {
  height: 0.3rem;
  margin-top: 0.15rem;
}

.fill {
  background: var(--app-primary);
}

.state {
  font-size: 0.75rem;
  font-weight: 700;
  color: var(--app-text-muted);
  font-variant-numeric: tabular-nums;
}

.trophy--on .state {
  color: var(--app-accent);
}
</style>
