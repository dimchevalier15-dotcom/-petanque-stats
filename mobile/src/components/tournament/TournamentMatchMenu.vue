<template>
  <div v-if="items.length > 0" class="match-menu">
    <Button
      type="button"
      icon="pi pi-ellipsis-h"
      text
      rounded
      size="small"
      class="match-menu-btn"
      :aria-label="t('tournaments.matchActions.menu')"
      aria-haspopup="true"
      data-cy="tournament-match-actions"
      @click="menu?.toggle($event)"
    />
    <Menu ref="menu" :model="items" popup />
    <TournamentLiveSpectatorShareDialog v-model:visible="spectatorShareOpen" :url="spectatorShareUrl" />
  </div>
</template>

<script setup lang="ts">
import Button from 'primevue/button'
import Menu from 'primevue/menu'
import { useToast } from 'primevue/usetoast'
import type { MenuItem } from 'primevue/menuitem'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useTournamentStatsLinks } from '../../composables/useTournamentStatsLinks'
import type { TournamentMatch } from '../../models/TournamentDay'
import {
  copyTournamentLiveOverlayUrl,
  copyTournamentLiveSpectatorUrl,
} from '../../services/tournamentLiveOverlay'
import { loadMatchDraft } from '../../services/matchDraftStorage'
import { useAuthStore } from '../../stores/auth'
import { type TournamentMatchAction, tournamentMatchActions } from '../../utils/tournamentMatchActions'
import TournamentLiveSpectatorShareDialog from './TournamentLiveSpectatorShareDialog.vue'

const props = defineProps<{ match: TournamentMatch }>()

const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const stats = useTournamentStatsLinks()
const toast = useToast()
const menu = ref<InstanceType<typeof Menu> | null>(null)
const spectatorShareOpen = ref(false)
const spectatorShareUrl = ref('')

const draft = computed(() => (stats ? loadMatchDraft(auth.user?.id ?? null) : null))
const draftId = computed(() =>
  draft.value?.tournamentMatch?.matchId === props.match.id ? draft.value.id : null,
)
const draftForMatch = computed(() =>
  draft.value?.tournamentMatch?.matchId === props.match.id ? draft.value : null,
)

const definitions: Record<TournamentMatchAction, { icon: string; run: () => void }> = {
  track: {
    icon: 'pi pi-chart-bar',
    run: () => {
      void router.push({
        name: 'newMatch',
        query: { tournament: stats?.tournamentId, tournamentMatch: props.match.id },
      })
    },
  },
  resume: {
    icon: 'pi pi-play',
    run: () => {
      void router.push({ name: 'matchScore', params: { id: draftId.value ?? 0 } })
    },
  },
  viewStats: {
    icon: 'pi pi-chart-line',
    run: () => {
      const gameId = stats?.linkFor(props.match.id)?.gameId
      if (gameId) void router.push({ name: 'matchSummary', params: { id: gameId } })
    },
  },
  unlinkStats: {
    icon: 'pi pi-times',
    run: () => {
      if (window.confirm(t('tournaments.matchActions.unlinkConfirm'))) {
        void stats?.unlink(props.match.id)
      }
    },
  },
  followLive: {
    icon: 'pi pi-link',
    run: () => {
      const tournamentId = stats?.tournamentId
      if (tournamentId === undefined) return
      void copyTournamentLiveSpectatorUrl(tournamentId, props.match, draftForMatch.value, t)
        .then((url) => {
          spectatorShareUrl.value = url
          spectatorShareOpen.value = true
          toast.add({
            severity: 'success',
            summary: t('tournaments.matchActions.followLiveCopied'),
            life: 3500,
          })
        })
        .catch(() => {
          toast.add({
            severity: 'error',
            summary: t('tournaments.matchActions.followLiveError'),
            life: 4000,
          })
        })
    },
  },
  liveOverlay: {
    icon: 'pi pi-video',
    run: () => {
      const tournamentId = stats?.tournamentId
      if (tournamentId === undefined) return
      void copyTournamentLiveOverlayUrl(tournamentId, props.match, draftForMatch.value, t)
        .then(() => {
          toast.add({
            severity: 'success',
            summary: t('tournaments.matchActions.liveOverlayCopied'),
            life: 3500,
          })
        })
        .catch(() => {
          toast.add({
            severity: 'error',
            summary: t('tournaments.matchActions.liveOverlayError'),
            life: 4000,
          })
        })
    },
  },
}

const items = computed<MenuItem[]>(() => {
  if (!stats) return []
  return tournamentMatchActions(props.match, stats.linkFor(props.match.id), draftId.value !== null).map(
    (action) => ({
      label: t(`tournaments.matchActions.${action}`),
      icon: definitions[action].icon,
      command: definitions[action].run,
    }),
  )
})
</script>

<style scoped>
.match-menu {
  margin-left: auto;
}

.match-menu-btn {
  width: 1.85rem;
  height: 1.85rem;
  padding: 0;
  color: var(--app-text-muted);
}
</style>
