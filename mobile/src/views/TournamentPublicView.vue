<template>
  <AppPage compact>
    <PageHeader
      :title="detail?.name ?? t('tournaments.public.title')"
      :subtitle="detail ? t(`tournaments.status.${detail.status}`) : ''"
    />

    <p v-if="loading" class="app-section-subtitle">{{ t('tournaments.public.loading') }}</p>
    <Message v-else-if="notFound" severity="warn">{{ t('tournaments.public.notFound') }}</Message>
    <Message v-else-if="error" severity="error">{{ error }}</Message>

    <template v-if="detail">
      <p class="spectator-hint">{{ t('tournaments.public.hint') }}</p>
      <TournamentAccountInvite />
      <TournamentOverview
        :format="detail.format"
        :description="detail.description"
        :rules="detail.rules"
        :stages="detail.stages"
        :country-name="detail.country?.name ?? null"
      />
      <div v-if="tabs.length > 1" class="type-picker" :style="{ '--tab-count': String(tabs.length) }">
        <SelectButton v-model="tab" :options="tabs" option-label="label" option-value="value" />
      </div>

      <TournamentMatchesPanel
        v-if="tab === 'matches'"
        :tournament-name="detail.name"
        :days="detail.days"
        :stages="detail.stages"
        :viewer-team-id="detail.viewerTeamId"
        :teams="detail.teams"
        :melee-players="detail.meleePlayers"
        :playoffs-generated="false"
        :admin="false"
        :save-score="noopSave"
        :save-day="noopSave"
        :delete-day="noopDeleteDay"
      />
      <TournamentRankingPanel
        v-else
        :tournament-name="detail.name"
        :ranking="detail.ranking"
        :format="detail.format"
        :stages="detail.stages"
        :teams="detail.teams"
        :days="detail.days"
        :viewer-team-id="detail.viewerTeamId"
        :melee-players="detail.meleePlayers"
      />
    </template>
  </AppPage>
</template>

<script setup lang="ts">
import Message from "primevue/message";
import SelectButton from "primevue/selectbutton";
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useRoute } from "vue-router";
import AppPage from "../components/layout/AppPage.vue";
import PageHeader from "../components/layout/PageHeader.vue";
import TournamentAccountInvite from "../components/tournament/TournamentAccountInvite.vue";
import TournamentMatchesPanel from "../components/tournament/TournamentMatchesPanel.vue";
import TournamentOverview from "../components/tournament/TournamentOverview.vue";
import TournamentRankingPanel from "../components/tournament/TournamentRankingPanel.vue";
import { useTournamentPublicPolling } from "../composables/useTournamentPublicPolling";
import { formatHasRanking } from "../models/TournamentFormat";

const { t } = useI18n();
const route = useRoute();
const publicUuid = String(route.params.uuid);
const tab = ref("matches");

const { detail, loading, notFound, error } =
	useTournamentPublicPolling(publicUuid);

const tabs = computed(() => {
	const items = [{ label: t("tournaments.tabs.matches"), value: "matches" }];
	if (
		detail.value &&
		(detail.value.stages.length > 0 || formatHasRanking(detail.value.format))
	) {
		items.push({ label: t("tournaments.tabs.ranking"), value: "ranking" });
	}
	return items;
});

watch(tabs, (items) => {
	if (!items.some((item) => item.value === tab.value)) {
		tab.value = "matches";
	}
});

async function noopSave(): Promise<boolean> {
	return false;
}

async function noopDeleteDay(): Promise<void> {}
</script>

<style scoped>
.spectator-hint {
  margin: 0 0 var(--app-space-sm);
  font-size: 0.8125rem;
  line-height: 1.45;
  color: var(--app-text-muted);
}

.type-picker {
  width: 100%;
}

.type-picker :deep(.p-selectbutton) {
  display: grid;
  grid-template-columns: repeat(var(--tab-count), minmax(0, 1fr));
  width: 100%;
}

.type-picker :deep(.p-togglebutton) {
  justify-content: center;
  min-height: var(--app-touch-min);
  padding: 0.5rem 0.375rem;
  font-size: 0.75rem;
  font-weight: 600;
  line-height: 1.2;
  white-space: normal;
}
</style>
