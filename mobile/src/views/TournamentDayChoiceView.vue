<template>
  <AppPage>
    <PageHeader :title="t('playerDay.chooseTitle')" :subtitle="t('playerDay.chooseHint')" :back-to="{ name: 'home' }" />

    <div v-if="loading" class="day-skeletons" role="status" :aria-label="t('tournaments.loading')">
      <Skeleton v-for="index in 3" :key="index" height="4.5rem" border-radius="var(--app-radius)" />
    </div>
    <Message v-else-if="error" severity="error">{{ error }}</Message>
    <EmptyState
      v-else-if="tournaments.length === 0"
      :title="t('playerDay.none')"
      icon="pi pi-calendar"
    />
    <button
      v-for="tournament in tournaments"
      :key="tournament.id"
      type="button"
      class="day-choice app-card"
      :data-cy="`player-day-choice-${tournament.id}`"
      @click="openDay(tournament.id)"
    >
      <span>
        <strong>{{ tournament.name }}</strong>
        <small>{{ t(`tournaments.status.${tournament.status}`) }}</small>
      </span>
      <i class="pi pi-chevron-right" aria-hidden="true" />
    </button>
  </AppPage>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import Message from 'primevue/message'
import Skeleton from 'primevue/skeleton'
import AppPage from '../components/layout/AppPage.vue'
import EmptyState from '../components/layout/EmptyState.vue'
import PageHeader from '../components/layout/PageHeader.vue'
import type { PlayerTournamentDaySummary } from '../dto/tournament/PlayerTournamentDayResponse'
import { tournamentsService } from '../services/tournaments'
import { tournamentErrorMessage } from '../utils/tournamentError'

const { t, te } = useI18n()
const router = useRouter()
const tournaments = ref<PlayerTournamentDaySummary[]>([])
const loading = ref(true)
const error = ref('')

function openDay(id: number): void {
  void router.push({ name: 'tournamentPlayerDay', params: { id } })
}

onMounted(async () => {
  try {
    tournaments.value = await tournamentsService.listToday()
    if (tournaments.value.length === 1) {
      await router.replace({ name: 'tournamentPlayerDay', params: { id: tournaments.value[0].id } })
      return
    }
    if (tournaments.value.length === 0) {
      await router.replace({ name: 'home' })
    }
  } catch (caught) {
    error.value = tournamentErrorMessage(caught, t, te)
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
.day-skeletons {
  display: grid;
  gap: var(--app-space-sm);
}

.day-choice {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--app-space-md);
  padding: var(--app-space-md);
  border: none;
  cursor: pointer;
  font: inherit;
  color: var(--app-text);
  text-align: left;
}

.day-choice span {
  display: grid;
  gap: 0.2rem;
}

.day-choice small {
  color: var(--app-text-muted);
}
</style>
