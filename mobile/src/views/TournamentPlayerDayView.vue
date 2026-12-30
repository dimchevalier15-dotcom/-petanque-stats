<template>
  <AppPage>
    <PageHeader
      :title="day?.name ?? t('playerDay.title')"
      :subtitle="t('playerDay.title')"
      :back-to="{ name: 'home' }"
    />

    <div v-if="loading" class="day-skeletons" role="status" :aria-label="t('tournaments.loading')">
      <Skeleton height="12rem" border-radius="var(--app-radius)" />
      <Skeleton height="5rem" border-radius="var(--app-radius)" />
    </div>
    <template v-else-if="notFound">
      <EmptyState :title="t('playerDay.none')" icon="pi pi-calendar" />
    </template>
    <Message v-else-if="error" severity="error">{{ error }}</Message>

    <template v-else-if="day">
      <PlayerDayHero :day="day" />
      <PlayerDayStats :standing="day.standing" :head-to-head="day.headToHead" />
      <PlayerDayScout :scout="day.scout ?? []" />
      <PlayerDayHistory :matches="day.matches ?? []" />

      <Button
        class="w-full"
        :label="t('playerDay.viewTournament')"
        icon="pi pi-flag"
        data-cy="player-day-open-tournament"
        @click="openTournament"
      />
    </template>
  </AppPage>
</template>

<script setup lang="ts">
import axios from 'axios'
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import Message from 'primevue/message'
import Skeleton from 'primevue/skeleton'
import AppPage from '../components/layout/AppPage.vue'
import EmptyState from '../components/layout/EmptyState.vue'
import PageHeader from '../components/layout/PageHeader.vue'
import PlayerDayHero from '../components/playerDay/PlayerDayHero.vue'
import PlayerDayHistory from '../components/playerDay/PlayerDayHistory.vue'
import PlayerDayScout from '../components/playerDay/PlayerDayScout.vue'
import PlayerDayStats from '../components/playerDay/PlayerDayStats.vue'
import { LIVE_REFRESH_MS } from '../composables/useTournamentPublicPolling'
import type { PlayerTournamentDay } from '../dto/tournament/PlayerTournamentDayResponse'
import { tournamentsService } from '../services/tournaments'
import { tournamentErrorMessage } from '../utils/tournamentError'

const { t, te } = useI18n()
const route = useRoute()
const router = useRouter()
const day = ref<PlayerTournamentDay | null>(null)
const loading = ref(true)
const notFound = ref(false)
const error = ref('')
let timer: number | null = null

const tournamentId = computed(() => Number(route.params.id))

async function load(): Promise<void> {
  try {
    day.value = await tournamentsService.getPlayerDay(tournamentId.value)
    notFound.value = false
    error.value = ''
  } catch (caught) {
    if (axios.isAxiosError(caught) && caught.response?.status === 404) {
      notFound.value = true
      day.value = null
      error.value = ''
      return
    }
    error.value = tournamentErrorMessage(caught, t, te)
  } finally {
    loading.value = false
  }
}

function openTournament(): void {
  void router.push({ name: 'tournamentDetail', params: { id: tournamentId.value } })
}

onMounted(() => {
  void load()
  timer = window.setInterval(() => {
    void load()
  }, LIVE_REFRESH_MS)
})

onUnmounted(() => {
  if (timer !== null) window.clearInterval(timer)
})
</script>

<style scoped>
.day-skeletons {
  display: grid;
  gap: var(--app-space-sm);
}
</style>
