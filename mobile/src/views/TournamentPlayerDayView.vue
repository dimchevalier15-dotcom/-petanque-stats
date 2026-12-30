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
    <Message v-else-if="error && !day" severity="error">{{ error }}</Message>

    <template v-else-if="day">
      <Message v-if="error" severity="error">{{ error }}</Message>
      <PlayerDayHero :day="day" />
      <TournamentDayMatches
        v-if="day.currentDay"
        :day="day.currentDay"
        :teams="day.teams ?? []"
        :melee-players="day.meleePlayers ?? []"
        :team-groups="teamGroups"
        :viewer-team-id="day.viewerTeamId"
        :admin="false"
        :save-score="saveScore"
        :save-day="saveDay"
      />
      <PlayerDayStats
        :tournament-id="day.tournamentId"
        :standing="day.standing"
        :head-to-head="day.headToHead"
      />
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
import TournamentDayMatches from '../components/tournament/TournamentDayMatches.vue'
import { provideTournamentStatsLinks } from '../composables/useTournamentStatsLinks'
import { LIVE_REFRESH_MS } from '../composables/useTournamentPublicPolling'
import type { PlayerTournamentDay } from '../dto/tournament/PlayerTournamentDayResponse'
import type { TournamentMatch } from '../models/TournamentDay'
import { finishTournamentLiveForMatch } from '../services/tournamentLiveOverlay'
import { tournamentsService } from '../services/tournaments'
import { tournamentErrorMessage } from '../utils/tournamentError'

const { t, te } = useI18n()
const route = useRoute()
const router = useRouter()
const day = ref<PlayerTournamentDay | null>(null)
const loading = ref(true)
const notFound = ref(false)
const error = ref('')
const teamGroups = new Map<number, number>()
let timer: number | null = null
let scoreQueue: Promise<unknown> = Promise.resolve()
let pendingSaves = 0
let saveCount = 0

const tournamentId = computed(() => Number(route.params.id))
const statsLinks = provideTournamentStatsLinks(tournamentId.value, (caught) => {
  error.value = tournamentErrorMessage(caught, t, te)
})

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

async function refresh(): Promise<void> {
  if (pendingSaves > 0 || document.hidden) {
    return
  }
  const savesBefore = saveCount
  void statsLinks.reload()
  try {
    const next = await tournamentsService.getPlayerDay(tournamentId.value)
    if (savesBefore === saveCount) {
      day.value = next
      notFound.value = false
      error.value = ''
    }
  } catch {
    // The next tick retries.
  }
}

function saveScore(payload: Parameters<typeof sendScore>[0]): Promise<boolean> {
  pendingSaves += 1
  saveCount += 1
  const result = scoreQueue
    .then(() => sendScore(payload))
    .finally(() => {
      pendingSaves -= 1
    })
  scoreQueue = result
  return result
}

async function sendScore(
  payload:
    | {
        matchId: number
        score1: number | null
        score2: number | null
        live?: boolean
      }
    | { matchId: number; clear: true },
): Promise<boolean> {
  try {
    const body =
      'clear' in payload
        ? { clear: true as const }
        : {
            score1: payload.score1,
            score2: payload.score2,
            live: payload.live === true,
          }
    await tournamentsService.updateScore(tournamentId.value, payload.matchId, body)
    await load()
    if (!('clear' in payload) && payload.live !== true) {
      const saved = currentMatch(payload.matchId)
      if (saved?.status === 'finished') {
        void finishTournamentLiveForMatch(saved, t)
      }
    }
    return true
  } catch (caught) {
    error.value = tournamentErrorMessage(caught, t, te)
    return false
  }
}

function currentMatch(matchId: number): TournamentMatch | undefined {
  return day.value?.currentDay?.matches.find((match) => match.id === matchId)
}

async function saveDay(): Promise<boolean> {
  return false
}

function openTournament(): void {
  void router.push({ name: 'tournamentDetail', params: { id: tournamentId.value } })
}

onMounted(() => {
  void load()
  timer = window.setInterval(() => {
    void refresh()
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
