<template>
  <AppPage>
    <PageHeader
      :title="t('tournaments.title')"
      :subtitle="pageSubtitle"
      :show-back="false"
    >
      <template #actions>
        <Button
          v-if="hasHiddenTournaments || showExcludedOnly"
          icon="pi pi-ellipsis-v"
          rounded
          text
          class="list-menu-btn"
          :aria-label="t('tournaments.list.actions.menu')"
          data-cy="tournament-list-actions"
          @click="toggleListMenu"
        />
      </template>
    </PageHeader>
    <Menu ref="listMenu" :model="listMenuItems" popup />

    <Button
      class="w-full"
      icon="pi pi-plus"
      :label="t('tournaments.create')"
      data-cy="tournament-create-open"
      @click="router.push({ name: 'tournamentCreate' })"
    />

    <div v-if="loading" class="tournament-skeletons" role="status" :aria-label="t('tournaments.loading')">
      <Skeleton v-for="index in 4" :key="index" height="4.5rem" border-radius="var(--app-radius)" />
    </div>

    <template v-else-if="error">
      <Message severity="error">{{ error }}</Message>
      <Button icon="pi pi-refresh" :label="t('tournaments.retry')" outlined @click="load" />
    </template>

    <EmptyState
      v-else-if="visibleTournaments.length === 0"
      icon="pi pi-trophy"
      :title="emptyTitle"
      :hint="emptyHint"
    />

    <div v-else class="tournament-sections">
      <section
        v-for="section in sections"
        :key="section.status"
        class="tournament-section"
        :class="`tournament-section--${section.status}`"
        :data-cy="`tournament-section-${section.status}`"
      >
        <h2 class="tournament-section-header">
          <span class="section-dot" aria-hidden="true" />
          {{ t(sectionLabels[section.status]) }}
          <span class="section-count">{{ section.tournaments.length }}</span>
        </h2>
        <button
          v-for="tournament in section.tournaments"
          :key="tournament.id"
          type="button"
          class="tournament-card app-card"
          @click="router.push({ name: 'tournamentDetail', params: { id: tournament.id } })"
        >
          <span class="tournament-icon" aria-hidden="true">
            <i :class="sectionIcons[section.status]" />
          </span>
          <span class="tournament-body">
            <span class="tournament-name">{{ tournament.name }}</span>
            <span v-if="tournament.description" class="tournament-description">{{ tournament.description }}</span>
            <span class="tournament-meta">
              <span v-if="formatName(tournament)" class="tournament-format">{{ formatName(tournament) }}</span>
              <span>{{ dateLabel(tournament) }}</span>
            </span>
          </span>
          <i class="pi pi-chevron-right tournament-chevron" aria-hidden="true" />
        </button>
      </section>
    </div>
  </AppPage>
</template>

<script setup lang="ts">
import Button from "primevue/button";
import Menu from "primevue/menu";
import Message from "primevue/message";
import Skeleton from "primevue/skeleton";
import type { MenuItem } from "primevue/menuitem";
import { computed, onMounted, ref } from "vue";
import { useI18n } from "vue-i18n";
import { useRouter } from "vue-router";
import AppPage from "../components/layout/AppPage.vue";
import EmptyState from "../components/layout/EmptyState.vue";
import PageHeader from "../components/layout/PageHeader.vue";
import type { TournamentSummary } from "../models/TournamentSummary";
import { tournamentsService } from "../services/tournaments";
import { tournamentErrorMessage } from "../utils/tournamentError";
import {
	filterTournamentsForList,
	groupTournamentsForList,
	tournamentHiddenFromList,
} from "../utils/tournamentList";

const sectionLabels: Record<TournamentSummary["status"], string> = {
	in_progress: "tournaments.sections.inProgress",
	upcoming: "tournaments.sections.upcoming",
	finished: "tournaments.sections.finished",
};

const sectionIcons: Record<TournamentSummary["status"], string> = {
	in_progress: "pi pi-play",
	upcoming: "pi pi-calendar",
	finished: "pi pi-trophy",
};

const { t, te, locale } = useI18n();
const router = useRouter();
const tournaments = ref<TournamentSummary[]>([]);
const loading = ref(true);
const error = ref("");
const showExcludedOnly = ref(false);
const listMenu = ref<InstanceType<typeof Menu> | null>(null);
const hasHiddenTournaments = computed(() =>
	tournaments.value.some(tournamentHiddenFromList),
);
const visibleTournaments = computed(() =>
	filterTournamentsForList(
		tournaments.value,
		showExcludedOnly.value ? "excluded" : "default",
	),
);
const sections = computed(() => groupTournamentsForList(visibleTournaments.value));
const pageSubtitle = computed(() =>
	showExcludedOnly.value
		? t("tournaments.list.subtitleExcluded")
		: t("tournaments.subtitle"),
);
const emptyTitle = computed(() =>
	showExcludedOnly.value ? t("tournaments.list.emptyExcluded") : t("tournaments.empty"),
);
const emptyHint = computed(() =>
	showExcludedOnly.value ? t("tournaments.list.emptyExcludedHint") : t("tournaments.emptyHint"),
);
const listMenuItems = computed<MenuItem[]>(() => [
	{
		label: showExcludedOnly.value
			? t("tournaments.list.actions.showAll")
			: t("playerRecord.filters.showRefused"),
		icon: showExcludedOnly.value ? "pi pi-list" : "pi pi-eye-slash",
		command: () => {
			showExcludedOnly.value = !showExcludedOnly.value;
		},
	},
]);

onMounted(load);

function toggleListMenu(event: Event): void {
	listMenu.value?.toggle(event);
}

async function load(): Promise<void> {
	loading.value = true;
	error.value = "";
	try {
		tournaments.value = await tournamentsService.list();
		if (showExcludedOnly.value && !tournaments.value.some(tournamentHiddenFromList)) {
			showExcludedOnly.value = false;
		}
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
	} finally {
		loading.value = false;
	}
}

function formatName(tournament: TournamentSummary): string {
	const key = `tournaments.formats.${tournament.format}.name`;
	return te(key) ? t(key) : "";
}

function formatDate(value: string): string {
	// A date without time would otherwise be read as UTC and could show the day before.
	const date = new Date(value.includes("T") ? value : `${value}T00:00:00`);
	if (Number.isNaN(date.getTime())) {
		return "";
	}
	return new Intl.DateTimeFormat(locale.value, { dateStyle: "medium" }).format(
		date,
	);
}

function dateLabel(tournament: TournamentSummary): string {
	const { startsAt, endsAt, createdAt } = tournament;
	if (startsAt && endsAt && startsAt !== endsAt) {
		return `${formatDate(startsAt)} – ${formatDate(endsAt)}`;
	}
	const day = startsAt ?? endsAt;
	if (day) {
		return formatDate(day);
	}
	const created = formatDate(createdAt);
	return created ? t("tournaments.createdOn", { date: created }) : "";
}
</script>

<style scoped>
/* Flex, not grid: a sticky item cannot leave its own grid cell. */
.tournament-skeletons,
.tournament-sections,
.tournament-section {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.tournament-sections {
  gap: var(--app-space-lg);
}

.tournament-skeletons,
.tournament-section {
  gap: var(--app-space-sm);
}

.tournament-section {
  --section-color: var(--app-primary);
  --section-soft: var(--app-primary-soft);
}

.tournament-section--in_progress {
  --section-color: var(--app-success-text);
  --section-soft: var(--app-success-badge-bg);
}

.tournament-section--finished {
  --section-color: var(--app-text-muted);
  --section-soft: var(--app-surface-muted);
}

.tournament-section-header {
  position: sticky;
  top: var(--app-page-header-offset, 0px);
  z-index: 10;
  display: flex;
  align-items: center;
  gap: var(--app-space-sm);
  margin: 0;
  padding: 0.625rem 0.25rem;
  border-bottom: 1px solid var(--app-border);
  background: var(--app-bg);
  font-size: 0.8125rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.section-dot {
  width: 0.5rem;
  height: 0.5rem;
  border-radius: 50%;
  background: var(--section-color);
}

.section-count {
  margin-left: auto;
  min-width: 1.5rem;
  padding: 0.125rem 0.5rem;
  border-radius: 999px;
  background: var(--section-soft);
  color: var(--section-color);
  text-align: center;
  letter-spacing: 0;
}

.tournament-card {
  display: flex;
  align-items: center;
  gap: var(--app-space-md);
  width: 100%;
  min-height: var(--app-touch-min);
  padding: var(--app-space-md);
  font: inherit;
  text-align: left;
  color: inherit;
  cursor: pointer;
  transition: border-color 0.15s, transform 0.1s;
}

.tournament-card:hover,
.tournament-card:focus-visible {
  border-color: var(--app-border-strong);
}

.tournament-card:active {
  transform: scale(0.99);
}

.tournament-icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 2.5rem;
  height: 2.5rem;
  border-radius: var(--app-radius-sm);
  background: var(--section-soft);
  color: var(--section-color);
}

.tournament-body {
  display: grid;
  flex: 1;
  gap: 0.25rem;
  min-width: 0;
}

.tournament-name {
  font-weight: 700;
  overflow-wrap: anywhere;
}

.tournament-description {
  overflow: hidden;
  color: var(--app-text-muted);
  font-size: 0.8125rem;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.tournament-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem var(--app-space-sm);
  color: var(--app-text-muted);
  font-size: 0.75rem;
}

.tournament-format {
  padding: 0.0625rem 0.5rem;
  border: 1px solid var(--app-border-strong);
  border-radius: 999px;
  font-weight: 700;
}

.tournament-chevron {
  flex: none;
  color: var(--app-text-subtle);
}

.list-menu-btn {
  color: var(--app-header-text);
}
</style>
