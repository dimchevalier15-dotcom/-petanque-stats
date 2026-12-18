<template>
  <AppPage compact>
    <PageHeader :title="detail?.name ?? t('tournaments.loading')" :subtitle="detail ? t(`tournaments.status.${detail.status}`) : ''" :back-to="{ name: 'tournaments' }" />

    <p v-if="loading" class="app-section-subtitle">{{ t('tournaments.loading') }}</p>
    <Message v-if="error" severity="error">{{ error }}</Message>

    <template v-if="detail">
      <TournamentOverview
        :format="detail.format"
        :description="detail.description"
        :rules="detail.rules"
        :slovak-group-count="detail.slovakGroupCount"
        :slovak-teams-per-group="detail.slovakTeamsPerGroup"
        :slovak-qualifiers-per-group="detail.slovakQualifiersPerGroup"
        :slovak-distribution="detail.slovakDistribution"
        :melee-rounds="detail.meleeRounds"
        :players-per-team="detail.maxPlayersPerTeam"
      />
      <div v-if="tabs.length > 1" class="type-picker" :style="{ '--tab-count': String(tabs.length) }">
        <SelectButton v-model="tab" :options="tabs" option-label="label" option-value="value" />
      </div>

      <TournamentMatchesPanel
        v-if="tab === 'matches'"
        :key="revision"
        :tournament-name="detail.name"
        :days="detail.days"
        :teams="detail.teams"
        :melee-players="detail.meleePlayers"
        :playoffs-generated="detail.playoffsGenerated"
        :admin="detail.viewerIsAdmin"
        :save-score="saveScore"
        :save-day="saveDay"
        :delete-day="deleteDay"
        :delete-match="deleteMatch"
        @close="closeDay"
      />
      <TournamentRankingPanel v-else-if="tab === 'ranking'" :ranking="detail.ranking" :format="detail.format" />
      <TournamentAdminPanel
        v-else
        :detail="detail"
        @updated="apply"
        @show-matches="tab = 'matches'"
        @failed="error = $event"
      />
    </template>
  </AppPage>
</template>

<script setup lang="ts">
import Message from "primevue/message";
import SelectButton from "primevue/selectbutton";
import { computed, onMounted, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useRoute } from "vue-router";
import AppPage from "../components/layout/AppPage.vue";
import PageHeader from "../components/layout/PageHeader.vue";
import TournamentAdminPanel from "../components/tournament/TournamentAdminPanel.vue";
import TournamentOverview from "../components/tournament/TournamentOverview.vue";
import TournamentMatchesPanel from "../components/tournament/TournamentMatchesPanel.vue";
import TournamentRankingPanel from "../components/tournament/TournamentRankingPanel.vue";
import type { TournamentDetail } from "../models/TournamentDetail";
import { formatHasRanking } from "../models/TournamentFormat";
import { tournamentsService } from "../services/tournaments";
import { tournamentErrorMessage } from "../utils/tournamentError";

const { t, te } = useI18n();
const route = useRoute();
const detail = ref<TournamentDetail | null>(null);
const loading = ref(true);
const error = ref("");
const tab = ref("matches");
const revision = ref(0);

const tabs = computed(() => {
	const items = [{ label: t("tournaments.tabs.matches"), value: "matches" }];
	if (detail.value && formatHasRanking(detail.value.format)) {
		items.push({ label: t("tournaments.tabs.ranking"), value: "ranking" });
	}
	if (detail.value?.viewerIsAdmin) {
		items.push({ label: t("tournaments.tabs.admin"), value: "admin" });
	}
	return items;
});

watch(tabs, (items) => {
	if (!items.some((item) => item.value === tab.value)) {
		tab.value = "matches";
	}
});

onMounted(load);

async function load(): Promise<void> {
	loading.value = true;
	error.value = "";
	try {
		detail.value = await tournamentsService.get(Number(route.params.id));
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
	} finally {
		loading.value = false;
	}
}

function apply(next: TournamentDetail, options?: { remount?: boolean }): void {
	detail.value = next;
	if (options?.remount !== false) {
		revision.value += 1;
	}
	error.value = "";
}

async function saveScore(
	payload:
		| { matchId: number; score1: number; score2: number }
		| { matchId: number; clear: true },
): Promise<boolean> {
	if (!detail.value) {
		return false;
	}
	try {
		const body =
			"clear" in payload
				? { clear: true as const }
				: { score1: payload.score1, score2: payload.score2 };
		apply(
			await tournamentsService.updateScore(
				detail.value.id,
				payload.matchId,
				body,
			),
			{ remount: false },
		);
		return true;
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
		return false;
	}
}

async function saveDay(payload: {
	dayId: number;
	byeTeamIds?: number[];
	matches: {
		matchId: number;
		team1Id?: number;
		team2Id?: number;
		laneNumber?: number;
	}[];
}): Promise<boolean> {
	if (!detail.value) {
		return false;
	}
	try {
		apply(
			await tournamentsService.updateDayMatches(
				detail.value.id,
				payload.dayId,
				payload.matches,
				payload.byeTeamIds,
			),
			{ remount: false },
		);
		return true;
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
		return false;
	}
}

async function closeDay(dayId: number): Promise<void> {
	if (!detail.value) {
		return;
	}
	try {
		apply(await tournamentsService.closeDay(detail.value.id, dayId));
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
	}
}

async function deleteDay(dayId: number): Promise<void> {
	if (!detail.value) {
		return;
	}
	try {
		apply(await tournamentsService.deleteDay(detail.value.id, dayId));
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
	}
}

async function deleteMatch(matchId: number): Promise<boolean> {
	if (!detail.value) {
		return false;
	}
	try {
		apply(await tournamentsService.deleteMatch(detail.value.id, matchId));
		return true;
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
		return false;
	}
}
</script>

<style scoped>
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
