<template>
  <section v-if="standing || headToHead" class="stats">
    <div v-if="standing" class="tiles">
      <RouterLink
        class="tile app-card tile--link"
        data-cy="player-day-rank"
        :to="{
          name: 'tournamentDetail',
          params: { id: tournamentId },
          query: { tab: 'ranking', from: 'playerDay' },
        }"
        :aria-label="t('playerDay.openRanking')"
      >
        <span class="medal" :class="tone ? `medal--${tone}` : ''">{{ standing.played > 0 ? standing.position : '–' }}</span>
        <span class="tile-label">
          {{ t('playerDay.rank') }}
          <i class="pi pi-chevron-right" aria-hidden="true" />
        </span>
      </RouterLink>
      <div class="tile app-card" data-cy="player-day-wins">
        <strong>{{ standing.wins }}<small> / {{ standing.played }}</small></strong>
        <span>{{ t('playerDay.wins') }}</span>
        <span class="bar" aria-hidden="true">
          <span class="bar-fill" :style="{ width: `${winRate}%` }" />
        </span>
      </div>
    </div>
    <div v-if="headToHead" class="duel app-card" data-cy="player-day-head-to-head">
      <span>{{ t('playerDay.headToHead') }}</span>
      <RecordBalance :won="headToHead.won" :lost="headToHead.lost" />
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import type {
  PlayerTournamentDayHeadToHead,
  PlayerTournamentDayStanding,
} from '../../dto/tournament/PlayerTournamentDayResponse'
import RecordBalance from '../record/RecordBalance.vue'

const props = defineProps<{
  tournamentId: number
  standing: PlayerTournamentDayStanding | null
  headToHead: PlayerTournamentDayHeadToHead | null
}>()

const { t } = useI18n()

const PODIUM_TONES = ['gold', 'silver', 'bronze']

const tone = computed(() => {
  const standing = props.standing
  return standing && standing.played > 0 ? PODIUM_TONES[standing.position - 1] : undefined
})

const winRate = computed(() => {
  const standing = props.standing
  return standing && standing.played > 0 ? Math.round((standing.wins / standing.played) * 100) : 0
})
</script>

<style scoped>
.stats {
  display: grid;
  gap: var(--app-space-sm);
}

.tiles {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--app-space-sm);
}

.tile {
  display: grid;
  align-content: center;
  justify-items: center;
  gap: 0.35rem;
  padding: var(--app-space-md) var(--app-space-sm);
  text-align: center;
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.tile--link {
  color: inherit;
  text-decoration: none;
  cursor: pointer;
}

.tile--link:focus-visible {
  outline: 2px solid var(--app-primary);
  outline-offset: 2px;
}

.tile-label {
  display: inline-flex;
  align-items: center;
  gap: 0.2rem;
}

.tile-label .pi {
  font-size: 0.65rem;
}

.tile strong {
  font-size: 1.6rem;
  line-height: 2.75rem;
  color: var(--app-text);
}

.tile small {
  font-size: 0.875rem;
  color: var(--app-text-muted);
}

.medal {
  display: grid;
  place-items: center;
  width: 2.75rem;
  height: 2.75rem;
  border: 2px solid var(--app-border-strong);
  border-radius: 50%;
  font-size: 1.25rem;
  font-weight: 800;
  color: var(--app-text);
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

.bar {
  width: 100%;
  height: 0.3rem;
  overflow: hidden;
  border-radius: 999px;
  background: var(--app-border);
}

.bar-fill {
  display: block;
  height: 100%;
  background: var(--app-primary);
}

.duel {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--app-space-sm);
  padding: var(--app-space-md);
  font-size: 0.875rem;
}
</style>
