<template>
  <section class="block app-card" data-cy="player-day-history">
    <h3 class="block-title">{{ t('playerDay.history') }}</h3>
    <p v-if="matches.length === 0" class="empty">{{ t('playerDay.historyEmpty') }}</p>
    <RecordMatchList v-else :matches="matches" />
  </section>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { PlayerTournamentMatch } from '../../models/PlayerTournamentRecord'
import RecordMatchList from '../record/RecordMatchList.vue'

defineProps<{ matches: PlayerTournamentMatch[] }>()

const { t } = useI18n()
</script>

<style scoped>
.block {
  display: grid;
  gap: var(--app-space-sm);
  padding: var(--app-space-md);
}

.block-title {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--app-text-subtle);
}

.empty {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--app-text-muted);
}
</style>
