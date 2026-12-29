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
  </div>
</template>

<script setup lang="ts">
import Button from 'primevue/button'
import Menu from 'primevue/menu'
import type { MenuItem } from 'primevue/menuitem'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useTournamentStatsLinks } from '../../composables/useTournamentStatsLinks'
import type { TournamentMatch } from '../../models/TournamentDay'
import { loadMatchDraft } from '../../services/matchDraftStorage'
import { useAuthStore } from '../../stores/auth'
import { type TournamentMatchAction, tournamentMatchActions } from '../../utils/tournamentMatchActions'

const props = defineProps<{ match: TournamentMatch }>()

const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const stats = useTournamentStatsLinks()
const menu = ref<InstanceType<typeof Menu> | null>(null)

const draft = computed(() => (stats ? loadMatchDraft(auth.user?.id ?? null) : null))
const draftId = computed(() =>
  draft.value?.tournamentMatch?.matchId === props.match.id ? draft.value.id : null,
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
