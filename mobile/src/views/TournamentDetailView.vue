<template>
  <AppPage compact>
    <PageHeader :title="detail?.name ?? t('tournaments.loading')" :subtitle="detail ? t(`tournaments.status.${detail.status}`) : ''" :back-to="detailBackTo" />

    <p v-if="loading" class="app-section-subtitle">{{ t('tournaments.loading') }}</p>
    <Message v-if="error" severity="error">{{ error }}</Message>

    <template v-if="detail">
      <div v-if="tabs.length > 1" class="type-picker" :style="{ '--tab-count': String(tabs.length) }">
        <SelectButton
          v-model="tab"
          :options="tabs"
          option-label="label"
          option-value="value"
          :allow-empty="false"
        >
          <template #option="{ option }">
            <span :data-cy="`tournament-tab-${option.value}`">{{ option.label }}</span>
          </template>
        </SelectButton>
      </div>

      <TournamentMatchesPanel
        v-if="tab === 'matches'"
        :key="revision"
        :tournament-name="detail.name"
        :days="detail.days"
        :stages="detail.stages"
        :viewer-team-id="detail.viewerTeamId"
        :teams="detail.teams"
        :melee-players="detail.meleePlayers"
        :playoffs-generated="false"
        :admin="detail.viewerIsAdmin"
        :finished="detail.status === 'finished'"
        :save-score="saveScore"
        :save-day="saveDay"
        :delete-day="deleteDay"
        :delete-match="deleteMatch"
        @close="closeDay"
        @reopen="reopenDay"
      />
      <TournamentRankingPanel
        v-else-if="tab === 'ranking'"
        :tournament-name="detail.name"
        :ranking="detail.ranking"
        :format="detail.format"
        :stages="detail.stages"
        :teams="detail.teams"
        :days="detail.days"
        :viewer-team-id="detail.viewerTeamId"
        :melee-players="detail.meleePlayers"
      />
      <TournamentAdminPanel
        v-else-if="tab === 'admin' && detail.viewerIsAdmin"
        :detail="detail"
        @updated="apply"
        @show-matches="tab = 'matches'"
        @failed="error = $event"
      />
      <template v-else-if="tab === 'details'">
        <TournamentOverview
          :format="detail.format"
          :description="detail.description"
          :rules="detail.rules"
          :stages="detail.stages"
          :country-name="detail.country?.name ?? null"
        />
        <p v-if="detail.viewerParticipationCounted !== null" class="participation">
          <template v-if="detail.viewerParticipationCounted">
            <button type="button" class="participation-link" :disabled="participationBusy" data-cy="tournament-not-played" @click="setParticipation(false)">
              {{ t('tournaments.participation.notPlayed') }}
            </button>
          </template>
          <template v-else>
            <span>{{ t('tournaments.participation.excluded') }}</span>
            <button type="button" class="participation-link" :disabled="participationBusy" data-cy="tournament-played" @click="setParticipation(true)">
              {{ t('tournaments.participation.played') }}
            </button>
          </template>
        </p>
      </template>
    </template>
  </AppPage>
</template>

<script setup lang="ts">
import Message from "primevue/message";
import SelectButton from "primevue/selectbutton";
import { computed, onMounted, onUnmounted, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useRoute } from "vue-router";
import { provideTournamentStatsLinks } from "../composables/useTournamentStatsLinks";
import AppPage from "../components/layout/AppPage.vue";
import PageHeader from "../components/layout/PageHeader.vue";
import TournamentAdminPanel from "../components/tournament/TournamentAdminPanel.vue";
import TournamentMatchesPanel from "../components/tournament/TournamentMatchesPanel.vue";
import TournamentOverview from "../components/tournament/TournamentOverview.vue";
import TournamentRankingPanel from "../components/tournament/TournamentRankingPanel.vue";
import type { TournamentDetail } from "../models/TournamentDetail";
import type { TournamentMatch } from "../models/TournamentDay";
import { finishTournamentLiveForMatch } from "../services/tournamentLiveOverlay";
import { formatHasRanking } from "../models/TournamentFormat";
import { tournamentsService } from "../services/tournaments";
import { tournamentErrorMessage } from "../utils/tournamentError";
import { LIVE_REFRESH_MS } from "../composables/useTournamentPublicPolling";

const { t, te } = useI18n();
const route = useRoute();
const detail = ref<TournamentDetail | null>(null);
const loading = ref(true);
const error = ref("");
const tab = ref(requestedTab());
const detailBackTo = computed(() => {
	if (route.query.from === "record") {
		return undefined;
	}
	if (route.query.from === "playerDay") {
		return { name: "tournamentPlayerDay", params: { id: route.params.id } };
	}
	return { name: "tournaments" };
});
const revision = ref(0);
const participationBusy = ref(false);
const statsLinks = provideTournamentStatsLinks(Number(route.params.id), (caught) => {
	error.value = tournamentErrorMessage(caught, t, te);
});

async function setParticipation(counted: boolean): Promise<void> {
	if (!detail.value) {
		return;
	}
	participationBusy.value = true;
	try {
		apply(
			await tournamentsService.updateParticipation(detail.value.id, counted),
			{ remount: false },
		);
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
	} finally {
		participationBusy.value = false;
	}
}

const tabs = computed(() => {
	const items = [{ label: t("tournaments.tabs.matches"), value: "matches" }];
	if (
		detail.value &&
		(detail.value.stages.length > 0 || formatHasRanking(detail.value.format))
	) {
		items.push({ label: t("tournaments.tabs.ranking"), value: "ranking" });
	}
	if (detail.value?.viewerIsAdmin) {
		items.push({ label: t("tournaments.tabs.admin"), value: "admin" });
	}
	items.push({ label: t("tournaments.tabs.details"), value: "details" });
	return items;
});

watch([tabs, tab, detail], ([items, current, loaded]) => {
	if (!loaded) {
		return;
	}
	if (!items.some((item) => item.value === current)) {
		tab.value = "matches";
	}
});

watch(
	() => route.query.tab,
	() => {
		applyRequestedTab();
	},
);

onMounted(load);

async function load(): Promise<void> {
	loading.value = true;
	error.value = "";
	try {
		const loaded = await tournamentsService.get(Number(route.params.id));
		detail.value = loaded;
		applyRequestedTab();
		closeStaleTournamentLives(loaded);
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
	} finally {
		loading.value = false;
	}
}

function requestedTab(): string {
	const value = route.query.tab;
	return value === "ranking" || value === "admin" || value === "details"
		? value
		: "matches";
}

function applyRequestedTab(): void {
	const wanted = requestedTab();
	if (tabs.value.some((item) => item.value === wanted)) {
		tab.value = wanted;
	}
}

function apply(next: TournamentDetail, options?: { remount?: boolean }): void {
	detail.value = next;
	if (options?.remount !== false) {
		revision.value += 1;
	}
	error.value = "";
}

// Saves run one after the other: a blur save must land before "match finished".
let scoreQueue: Promise<unknown> = Promise.resolve();
let pendingSaves = 0;
let saveCount = 0;

function saveScore(payload: Parameters<typeof sendScore>[0]): Promise<boolean> {
	pendingSaves += 1;
	saveCount += 1;
	const result = scoreQueue
		.then(() => sendScore(payload))
		.finally(() => {
			pendingSaves -= 1;
		});
	scoreQueue = result;
	return result;
}

// Shows the scores typed by others, without overwriting a save in progress.
async function refresh(): Promise<void> {
	const current = detail.value;
	if (
		!current ||
		current.status === "finished" ||
		pendingSaves > 0 ||
		document.hidden ||
		tab.value === "admin"
	) {
		return;
	}
	const savesBefore = saveCount;
	void statsLinks.reload();
	try {
		const next = await tournamentsService.get(current.id);
		if (savesBefore === saveCount && detail.value?.id === next.id) {
			detail.value = next;
		}
	} catch {
		// The next tick retries.
	}
}

let refreshTimer: number | undefined;
onMounted(() => {
	refreshTimer = window.setInterval(() => void refresh(), LIVE_REFRESH_MS);
});
onUnmounted(() => window.clearInterval(refreshTimer));

function closeStaleTournamentLives(source: TournamentDetail): void {
	for (const day of source.days) {
		for (const match of day.matches) {
			if (match.status === "finished") {
				void finishTournamentLiveForMatch(match, t);
			}
		}
	}
}

function tournamentMatchById(source: TournamentDetail, matchId: number): TournamentMatch | undefined {
	for (const day of source.days) {
		const found = day.matches.find((match) => match.id === matchId);
		if (found) {
			return found;
		}
	}
	return undefined;
}

async function sendScore(
	payload:
		| {
				matchId: number;
				score1: number | null;
				score2: number | null;
				live?: boolean;
		  }
		| { matchId: number; clear: true },
): Promise<boolean> {
	if (!detail.value) {
		return false;
	}
	try {
		const body =
			"clear" in payload
				? { clear: true as const }
				: {
						score1: payload.score1,
						score2: payload.score2,
						live: payload.live === true,
					};
		const next = await tournamentsService.updateScore(
			detail.value.id,
			payload.matchId,
			body,
		);
		apply(next, { remount: false });
		if (!("clear" in payload) && payload.live !== true) {
			const saved = tournamentMatchById(next, payload.matchId);
			if (saved?.status === "finished") {
				void finishTournamentLiveForMatch(saved, t);
			}
		}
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

async function reopenDay(dayId: number): Promise<void> {
	if (!detail.value) {
		return;
	}
	try {
		apply(await tournamentsService.reopenDay(detail.value.id, dayId));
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
.participation {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin: 0.75rem 0 0;
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.participation-link {
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--app-text-muted);
  font: inherit;
  text-decoration: underline;
  cursor: pointer;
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
