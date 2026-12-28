<template>
  <section class="summary" data-cy="record-summary">
    <div class="tiles">
      <div class="tile tile--gold app-card" data-cy="record-wins">
        <i class="pi pi-trophy" aria-hidden="true" />
        <strong>{{ summary.wins }}</strong>
        <span>{{ t("playerRecord.summary.wins") }}</span>
      </div>
      <div class="tile app-card" data-cy="record-podiums">
        <i class="pi pi-star-fill" aria-hidden="true" />
        <strong>{{ summary.podiums }}</strong>
        <span>{{ t("playerRecord.summary.podiums") }}</span>
      </div>
      <div class="tile app-card" data-cy="record-winRate">
        <i class="pi pi-percentage" aria-hidden="true" />
        <strong>{{ summary.winRate === null ? "–" : `${summary.winRate} %` }}</strong>
        <span>{{ t("playerRecord.summary.winRate") }}</span>
        <span class="bar" aria-hidden="true">
          <span class="bar-fill" :style="{ width: `${summary.winRate ?? 0}%` }" />
        </span>
      </div>
    </div>
    <ul class="details">
      <li v-for="detail in details" :key="detail.key" :data-cy="`record-${detail.key}`">
        <i class="pi" :class="detail.icon" aria-hidden="true" />
        <strong>{{ detail.value }}</strong>
        <span>{{ t(`playerRecord.summary.${detail.key}`) }}</span>
      </li>
    </ul>
  </section>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import type { RecordSummary } from "../../utils/tournamentRecord";

const props = defineProps<{ summary: RecordSummary }>();

const { t } = useI18n();

const details = computed(() => [
	{ key: "tournaments", icon: "pi-calendar", value: props.summary.tournaments },
	{ key: "quarters", icon: "pi-sitemap", value: props.summary.quarters },
	{ key: "roundsOf16", icon: "pi-sitemap", value: props.summary.roundsOf16 },
]);
</script>

<style scoped>
.summary {
  display: grid;
  gap: var(--app-space-sm);
}

.tiles {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--app-space-sm);
}

.tile {
  display: grid;
  align-content: start;
  justify-items: center;
  gap: 0.2rem;
  padding: var(--app-space-md) var(--app-space-sm);
  text-align: center;
}

.tile .pi {
  font-size: 1.1rem;
  color: var(--app-primary);
}

.tile--gold .pi {
  color: var(--app-accent);
}

.tile strong {
  font-size: 1.6rem;
  line-height: 1.1;
}

.tile span {
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.tile .bar {
  width: 100%;
  height: 0.3rem;
  margin-top: 0.2rem;
  overflow: hidden;
  border-radius: 999px;
  background: var(--app-border);
}

.bar-fill {
  display: block;
  height: 100%;
  background: var(--app-primary);
}

.details {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 0.25rem var(--app-space-md);
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.details li {
  display: flex;
  align-items: center;
  gap: 0.3rem;
}

.details strong {
  color: var(--app-text);
}
</style>
