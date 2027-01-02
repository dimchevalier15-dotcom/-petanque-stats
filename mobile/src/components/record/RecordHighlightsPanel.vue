<template>
  <div v-if="loading" class="skeletons" role="status" :aria-label="t('playerRecord.highlights.loading')">
    <Skeleton height="11rem" border-radius="var(--app-radius)" />
    <Skeleton v-for="index in 3" :key="index" height="7rem" border-radius="var(--app-radius)" />
  </div>
  <Message v-else-if="failed" severity="error">{{ t('playerRecord.highlights.error') }}</Message>
  <EmptyState
    v-else-if="highlights && highlights.matches === 0"
    :title="t('playerRecord.highlights.empty')"
    icon="pi pi-trophy"
  />
  <template v-else-if="highlights">
    <HighlightsForm :highlights="highlights" />
    <HighlightsTrophies :badges="highlights.badges" />
    <HighlightsDuels :highlights="highlights" />
    <HighlightsDetails :highlights="highlights" />
  </template>
</template>

<script setup lang="ts">
import Message from "primevue/message";
import Skeleton from "primevue/skeleton";
import { useI18n } from "vue-i18n";
import type { PlayerTournamentHighlights } from "../../models/PlayerTournamentHighlights";
import EmptyState from "../layout/EmptyState.vue";
import HighlightsDetails from "./highlights/HighlightsDetails.vue";
import HighlightsDuels from "./highlights/HighlightsDuels.vue";
import HighlightsForm from "./highlights/HighlightsForm.vue";
import HighlightsTrophies from "./highlights/HighlightsTrophies.vue";

defineProps<{
	loading: boolean;
	failed: boolean;
	highlights: PlayerTournamentHighlights | null;
}>();

const { t } = useI18n();
</script>

<style scoped>
.skeletons {
  display: grid;
  gap: var(--app-space-sm);
}
</style>
