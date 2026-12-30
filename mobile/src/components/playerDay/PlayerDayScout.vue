<template>
  <section v-if="scout.length > 0" class="scout" data-cy="player-day-scout">
    <h3 class="block-title">{{ t('playerDay.scoutTitle') }}</h3>
    <div v-if="scout.length > 1" class="chips">
      <button
        v-for="(item, index) in scout"
        :key="item.name"
        type="button"
        class="chip"
        :class="{ 'chip--on': index === selected }"
        @click="selected = index"
      >
        {{ item.name }}
      </button>
    </div>
    <article v-if="current" class="card app-card">
      <header class="head">
        <span class="avatar" aria-hidden="true">{{ initials }}</span>
        <div class="who">
          <strong>{{ current.name }}</strong>
          <small>{{ t('playerDay.scoutForm', { won: form.won, lost: form.lost }) }}</small>
        </div>
        <RecordBalance v-if="against.won + against.lost > 0" :won="against.won" :lost="against.lost" />
      </header>

      <div class="tabs">
        <button type="button" class="tab" :class="{ 'tab--on': tab === 'results' }" @click="tab = 'results'">
          {{ t('playerDay.scoutResults') }}
        </button>
        <button type="button" class="tab" :class="{ 'tab--on': tab === 'against' }" @click="tab = 'against'">
          {{ t('playerDay.scoutAgainst') }}
        </button>
      </div>

      <p v-if="shown.length === 0" class="empty">
        {{ tab === 'results' ? t('playerDay.scoutNoResults') : t('playerDay.scoutNoAgainst') }}
      </p>
      <ul v-else class="matches">
        <RecordMatchRow v-for="match in shown" :key="`${tab}-${match.id}`" :match="match" />
      </ul>
    </article>
  </section>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PlayerTournamentDayScout } from '../../dto/tournament/PlayerTournamentDayResponse'
import { matchBalance } from '../../utils/tournamentRecord'
import RecordBalance from '../record/RecordBalance.vue'
import RecordMatchRow from '../record/RecordMatchRow.vue'

const props = defineProps<{ scout: PlayerTournamentDayScout[] }>()

const { t } = useI18n()
const selected = ref(0)
const tab = ref<'results' | 'against'>('results')

watch(
  () => props.scout.map((item) => item.name).join('|'),
  () => {
    selected.value = 0
    tab.value = 'results'
  },
)

const current = computed(() => props.scout[selected.value] ?? null)
const form = computed(() => matchBalance(current.value?.results ?? []))
const against = computed(() => matchBalance(current.value?.againstMe ?? []))
const shown = computed(() => (tab.value === 'results' ? current.value?.results ?? [] : current.value?.againstMe ?? []))

const initials = computed(() => {
  const parts = (current.value?.name ?? '').split(/[\s/]+/).filter((part) => part !== '')
  return parts.slice(0, 2).map((part) => part[0]?.toUpperCase() ?? '').join('') || '?'
})
</script>

<style scoped>
.scout {
  display: grid;
  gap: var(--app-space-sm);
}

.block-title {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--app-text-subtle);
}

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}

.chip {
  padding: 0.3rem 0.7rem;
  border: 1px solid var(--app-border);
  border-radius: 999px;
  background: var(--app-surface);
  color: var(--app-text-muted);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

.chip--on {
  border-color: var(--app-primary);
  background: var(--app-primary-soft);
  color: var(--app-primary-dark);
}

.card {
  display: grid;
  gap: var(--app-space-md);
  padding: var(--app-space-md);
}

.head {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--app-space-sm);
}

.avatar {
  display: grid;
  place-items: center;
  width: 2.5rem;
  height: 2.5rem;
  border-radius: 50%;
  background: var(--app-primary-soft);
  color: var(--app-primary-dark);
  font-size: 0.75rem;
  font-weight: 800;
}

.who {
  display: grid;
  min-width: 0;
}

.who strong {
  overflow-wrap: anywhere;
}

.who small {
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.tabs {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.35rem;
  padding: 0.2rem;
  border-radius: var(--app-radius);
  background: var(--app-surface-muted);
}

.tab {
  min-height: 2.25rem;
  border: 0;
  border-radius: calc(var(--app-radius) - 2px);
  background: transparent;
  color: var(--app-text-muted);
  font: inherit;
  font-size: 0.75rem;
  font-weight: 700;
  cursor: pointer;
}

.tab--on {
  background: var(--app-surface);
  color: var(--app-text);
  box-shadow: var(--app-shadow-sm);
}

.matches {
  display: grid;
  gap: 0.35rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.empty {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--app-text-muted);
}
</style>
