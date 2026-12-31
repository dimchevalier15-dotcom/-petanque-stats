<template>
  <section class="ranking">
    <nav
      v-if="stageTabs.length > 1"
      class="coach-subsegments"
      role="tablist"
      :aria-label="t('tournaments.ranking.stages')"
    >
      <div class="coach-subsegments-track">
        <button
          v-for="stage in stageTabs"
          :key="stage.id"
          type="button"
          role="tab"
          class="coach-subsegment"
          :class="{ 'coach-subsegment--active': stage.id === activeStageId }"
          :aria-selected="stage.id === activeStageId"
          @click="activeStageId = stage.id"
        >
          {{ stageLabel(stage) }}
        </button>
      </div>
    </nav>

    <TournamentBracket
      v-if="bracketStage"
      :system="bracketStage.system"
      :days="bracketDays"
      :teams="teams ?? []"
      :viewer-team-id="viewerTeamId ?? null"
    />

    <template v-if="!bracketStage && ranking.groups.length > 0">
      <nav class="group-tabs" role="tablist" :aria-label="t('tournaments.ranking.groups')">
        <button
          v-for="group in ranking.groups"
          :key="group.number"
          type="button"
          role="tab"
          class="group-tab"
          :class="{ 'group-tab--active': group.number === activeGroup }"
          :aria-selected="group.number === activeGroup"
          @click="activeGroup = group.number"
        >
          {{ t('tournaments.ranking.group', { number: group.number }) }}
        </button>
      </nav>
      <p class="hint">{{ groupHint }}</p>
    </template>

    <p v-if="swissHint" class="hint">{{ swissHint }}</p>

    <p v-if="!bracketStage && visibleRows.length === 0" class="empty">{{ melee ? t('tournaments.ranking.emptyPlayers') : t('tournaments.ranking.empty') }}</p>

    <div v-else-if="!bracketStage" class="table-wrap app-card">
      <table :style="{ '--stat-cols': String(numericColCount) }">
        <colgroup>
          <col class="c-rank" />
          <col class="c-team" />
          <col :span="numericColCount" class="c-num" />
        </colgroup>
        <thead>
          <tr>
            <th class="col-rank">{{ t('tournaments.ranking.position') }}</th>
            <th class="col-team">{{ melee ? t('tournaments.ranking.player') : t('tournaments.ranking.team') }}</th>
            <th>{{ t('tournaments.ranking.played') }}</th>
            <th v-if="showWinsColumn">{{ t('tournaments.ranking.wins') }}</th>
            <th v-if="!melee" class="col-pts">{{ t('tournaments.ranking.points') }}</th>
            <th v-if="buchholzAfterPoints">{{ t('tournaments.ranking.buchholz') }}</th>
            <th v-if="buchholzAfterPoints">{{ t('tournaments.ranking.fineBuchholz') }}</th>
            <th>{{ t('tournaments.ranking.for') }}</th>
            <th>{{ t('tournaments.ranking.against') }}</th>
            <th>{{ melee ? t('tournaments.ranking.average') : t('tournaments.ranking.diff') }}</th>
            <th v-if="buchholzAtEnd">{{ t('tournaments.ranking.buchholz') }}</th>
            <th v-if="buchholzAtEnd">{{ t('tournaments.ranking.fineBuchholz') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="row in visibleRows"
            :key="row.teamId"
            :class="{ 'row--qualified': row.qualifiedForPlayoffs }"
          >
            <td class="col-rank">
              <span class="rank" :class="rankTone(row.position)">{{ row.position }}</span>
            </td>
            <td class="col-team">
              <span class="team-cell">
                <TournamentTeamCompositionHint
                  compact
                  :label="row.teamName"
                  :seeding="melee ? null : rowSeeding(row)"
                  :players="rowPlayers(row)"
                />
                <span
                  v-if="row.qualifiedForPlayoffs"
                  class="qual-dot"
                  :title="t('tournaments.ranking.qualified')"
                />
              </span>
            </td>
            <td>{{ row.played }}</td>
            <td v-if="showWinsColumn">{{ row.wins }}</td>
            <td v-if="!melee" class="col-pts points">{{ row.points }}</td>
            <td v-if="buchholzAfterPoints">{{ row.buchholz }}</td>
            <td v-if="buchholzAfterPoints">{{ row.fineBuchholz }}</td>
            <td>{{ row.pointsFor }}</td>
            <td>{{ row.pointsAgainst }}</td>
            <td :class="diffClass(row.pointsDifference)">{{ formatDiff(row.pointsDifference) }}</td>
            <td v-if="buchholzAtEnd">{{ row.buchholz }}</td>
            <td v-if="buchholzAtEnd">{{ row.fineBuchholz }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="canExportPdf" class="pdf-actions">
      <Button
        type="button"
        outlined
        icon="pi pi-file-pdf"
        :label="t('tournaments.actions.exportDayPdf')"
        @click="exportPdf"
      />
    </div>
  </section>
</template>

<script setup lang="ts">
import Button from "primevue/button";
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import type { TournamentDay } from "../../models/TournamentDay";
import type { TournamentDetail } from "../../models/TournamentDetail";
import {
	type TournamentRanking,
	type TournamentStanding,
	emptyTournamentRanking,
} from "../../models/TournamentStanding";
import type {
	TournamentTeam,
	TournamentTeamPlayer,
} from "../../models/TournamentTeam";
import {
	buildTournamentBracketPdfSections,
	downloadTournamentBracketPdf,
} from "../../utils/exportTournamentBracketPdf";
import {
	downloadTournamentRankingPdf,
	tournamentRankingPdfRow,
} from "../../utils/exportTournamentRankingPdf";
import {
	type BracketSection,
	buildBrackets,
	isBracketSystem,
} from "../../utils/tournamentBracket";
import { tournamentTeamPlayers } from "../../utils/tournamentMatchSideName";
import {
	stageTeams,
	teamNameWithSeeding,
	tournamentTeamSeeding,
} from "../../utils/tournamentSeeding";
import TournamentBracket from "./TournamentBracket.vue";
import TournamentTeamCompositionHint from "./TournamentTeamCompositionHint.vue";

type RankingStage = TournamentDetail["stages"][number];

const props = defineProps<{
	tournamentName: string;
	ranking: TournamentRanking;
	format?: string;
	stages?: RankingStage[];
	teams?: TournamentTeam[];
	meleePlayers?: TournamentTeamPlayer[];
	days?: TournamentDay[];
	viewerTeamId?: number | null;
}>();

const { t, te } = useI18n();
const stageTabs = computed(() => props.stages ?? []);
const activeStageId = ref<number | null>(preferredStageId(stageTabs.value));
const activeStage = computed(
	() =>
		stageTabs.value.find((stage) => stage.id === activeStageId.value) ??
		stageTabs.value[stageTabs.value.length - 1] ??
		null,
);
const ranking = computed(
	() => activeStage.value?.ranking ?? props.ranking ?? emptyTournamentRanking(),
);
const format = computed(() => activeStage.value?.system ?? props.format ?? "");
const melee = computed(() => format.value === "super_melee");
// Elimination stages are read as a bracket rather than a table.
const bracketStage = computed(() =>
	activeStage.value && isBracketSystem(activeStage.value.system)
		? activeStage.value
		: null,
);
const seededTeams = computed(() =>
	stageTeams(props.teams ?? [], stageTabs.value, activeStage.value?.id),
);
const bracketDays = computed(() =>
	(props.days ?? []).filter((day) => day.stageId === bracketStage.value?.id),
);
const groupHint = computed(() =>
	format.value === "round_robin" || format.value === "double_elim_pools"
		? t("tournaments.ranking.slovakHint")
		: t("tournaments.ranking.mastersHint"),
);
const isSwiss = computed(() => format.value === "swiss");
const buchholzColumns = computed(() =>
	ranking.value.rows.some((row) => row.buchholz != null),
);
const showWinsColumn = computed(() => melee.value || !isSwiss.value);
const buchholzAfterPoints = computed(() => isSwiss.value && buchholzColumns.value);
const buchholzAtEnd = computed(() => !isSwiss.value && buchholzColumns.value);
const numericColCount = computed(() => {
	if (melee.value) {
		return 5;
	}
	let count = 5;
	if (!isSwiss.value) {
		count += 1;
	}
	if (buchholzColumns.value) {
		count += 2;
	}
	return count;
});
const swissHint = computed(() => {
	if (format.value !== "swiss") {
		return "";
	}
	return t(
		`tournaments.createFlow.tieBreakHints.${buchholzColumns.value ? "buchholz" : "point_average"}`,
	);
});
const activeGroup = ref(ranking.value.groups[0]?.number ?? 1);

watch(stageTabs, (stages) => {
	if (!stages.some((stage) => stage.id === activeStageId.value)) {
		activeStageId.value = preferredStageId(stages);
	}
});

watch(
	() => ranking.value.groups,
	(groups) => {
		if (!groups.some((group) => group.number === activeGroup.value)) {
			activeGroup.value = groups[0]?.number ?? 1;
		}
	},
);

const visibleRows = computed((): TournamentStanding[] => {
	if (ranking.value.groups.length === 0) {
		return ranking.value.rows;
	}
	return (
		ranking.value.groups.find((group) => group.number === activeGroup.value)
			?.rows ?? []
	);
});

function preferredStageId(stages: RankingStage[]): number | null {
	const current = [...stages]
		.reverse()
		.find(
			(stage) => stage.status === "in_progress" || stage.status === "completed",
		);
	return current?.id ?? stages[0]?.id ?? null;
}

function stageLabel(stage: RankingStage): string {
	const key = `tournaments.formats.${stage.system}.name`;
	const name = te(key) ? t(key) : stage.system;
	return `${t("tournaments.createFlow.stageChoice", { number: stage.position })} · ${name}`;
}

function rankTone(position: number): string {
	if (position === 1) {
		return "rank--gold";
	}
	if (position === 2) {
		return "rank--silver";
	}
	if (position === 3) {
		return "rank--bronze";
	}
	return "";
}

function formatDiff(value: number): string {
	if (value > 0) {
		return `+${value}`;
	}
	return String(value);
}

function diffClass(value: number): string {
	if (value > 0) {
		return "diff--pos";
	}
	if (value < 0) {
		return "diff--neg";
	}
	return "";
}

function rowSeeding(row: TournamentStanding): number | null {
	return tournamentTeamSeeding(seededTeams.value, row.teamId);
}

function rowPlayers(row: TournamentStanding): TournamentTeamPlayer[] {
	const teamPlayers = tournamentTeamPlayers(props.teams ?? [], row.teamId);
	if (teamPlayers.length > 0) {
		return teamPlayers;
	}
	const player = (props.meleePlayers ?? []).find(
		(item) => item.id === row.teamId,
	);
	return player ? [player] : [];
}

const canExportPdf = computed(() => {
	if (bracketStage.value) {
		return (
			buildBrackets(bracketStage.value.system, bracketDays.value).length > 0
		);
	}
	if (ranking.value.groups.length > 0) {
		return ranking.value.groups.some((group) => group.rows.length > 0);
	}
	return ranking.value.rows.length > 0;
});

const pdfSubtitle = computed(() => {
	const kind = bracketStage.value
		? t("tournaments.pdf.bracket")
		: t("tournaments.tabs.ranking");
	if (activeStage.value) {
		return `${stageLabel(activeStage.value)} · ${kind}`;
	}
	return kind;
});

function rankingPdfGroups() {
	const toRow = (row: TournamentStanding) =>
		tournamentRankingPdfRow(
			row,
			melee.value
				? row.teamName
				: teamNameWithSeeding(row.teamName, rowSeeding(row)),
		);
	if (ranking.value.groups.length > 0) {
		return ranking.value.groups.map((group) => ({
			title: t("tournaments.ranking.group", { number: group.number }),
			rows: group.rows.map(toRow),
		}));
	}
	return [{ title: null, rows: ranking.value.rows.map(toRow) }];
}

function bracketSectionTitle(section: BracketSection): string {
	const title = section.title;
	return title.kind === "places"
		? t("tournaments.ranking.places", { from: title.from, to: title.to })
		: t(`tournaments.ranking.${title.kind}Bracket`);
}

function bracketColumnTitle(section: BracketSection, index: number): string {
	const names: Record<number, string> = {
		1: "final",
		2: "semi",
		4: "quarter",
		8: "round_of_16",
		16: "round_of_32",
	};
	const name = names[section.columns[index]?.length ?? 0];
	if (section.title.kind === "main" && name) {
		return t(`tournaments.matches.rounds.${name}`);
	}
	return t("tournaments.matches.round", { number: index + 1 });
}

async function exportPdf(): Promise<void> {
	if (bracketStage.value) {
		await downloadTournamentBracketPdf(
			`${props.tournamentName}-${pdfSubtitle.value}`,
			props.tournamentName,
			pdfSubtitle.value,
			buildTournamentBracketPdfSections(
				bracketStage.value.system,
				bracketDays.value,
				props.teams ?? [],
				{
					exempt: t("tournaments.ranking.exempt"),
					pending: "—",
					thirdPlace: t("tournaments.matches.rounds.third_place"),
					sectionTitle: bracketSectionTitle,
					columnTitle: bracketColumnTitle,
				},
				(key, params) => t(key, params),
			),
			t("tournaments.matches.rounds.third_place"),
		);
		return;
	}
	await downloadTournamentRankingPdf(
		`${props.tournamentName}-${pdfSubtitle.value}`,
		props.tournamentName,
		pdfSubtitle.value,
		{
			position: t("tournaments.ranking.position"),
			name: melee.value
				? t("tournaments.ranking.player")
				: t("tournaments.ranking.team"),
			played: t("tournaments.ranking.played"),
			wins: t("tournaments.ranking.wins"),
			points: t("tournaments.ranking.points"),
			pointsFor: t("tournaments.ranking.for"),
			pointsAgainst: t("tournaments.ranking.against"),
			difference: melee.value
				? t("tournaments.ranking.average")
				: t("tournaments.ranking.diff"),
			...(buchholzColumns.value
				? {
						buchholz: t("tournaments.ranking.buchholz"),
						fineBuchholz: t("tournaments.ranking.fineBuchholz"),
					}
				: {}),
		},
		rankingPdfGroups(),
		melee.value,
		{ swiss: isSwiss.value },
	);
}
</script>

<style scoped>
.ranking {
  display: grid;
  gap: var(--app-space-sm);
  min-width: 0;
}

.coach-subsegments {
  min-width: 0;
}

.coach-subsegments-track {
  display: flex;
  gap: 0.375rem;
  overflow-x: auto;
  padding: 0.125rem 0.125rem 0.25rem;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: none;
}

.coach-subsegments-track::-webkit-scrollbar {
  display: none;
}

.coach-subsegment {
  flex: 0 0 auto;
  min-height: 2rem;
  padding: 0.375rem 0.75rem;
  border: 1px solid var(--app-border);
  border-radius: 999px;
  background: var(--app-surface);
  color: var(--app-text-muted);
  font-size: 0.75rem;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
}

.coach-subsegment--active {
  border-color: var(--app-primary);
  background: var(--app-primary-soft);
  color: var(--app-primary-dark);
}

.empty,
.hint {
  margin: 0;
  color: var(--app-text-muted);
  font-size: 0.875rem;
  line-height: 1.45;
}

.empty {
  padding: var(--app-space-md);
  text-align: center;
}

.group-tabs {
  display: flex;
  gap: 0.375rem;
  overflow-x: auto;
  scrollbar-width: none;
}

.group-tabs::-webkit-scrollbar {
  display: none;
}

.group-tab {
  flex: 0 0 auto;
  min-height: 2rem;
  padding: 0.375rem 0.75rem;
  border: 1px solid var(--app-border);
  border-radius: 999px;
  background: var(--app-surface);
  color: var(--app-text-muted);
  font: inherit;
  font-size: 0.75rem;
  font-weight: 600;
  cursor: pointer;
}

.group-tab--active {
  border-color: var(--app-primary);
  background: var(--app-primary-soft);
  color: var(--app-primary-dark);
}

.table-wrap {
  padding: 0;
  min-width: 0;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

table {
  --stat-col: 2.35rem;
  width: 100%;
  min-width: calc(2.15rem + 7.5rem + var(--stat-cols, 6) * var(--stat-col));
  table-layout: fixed;
  border-collapse: separate;
  border-spacing: 0;
  font-size: 0.625rem;
  background: var(--app-surface);
}

.c-rank {
  width: 2.15rem;
}

.c-num {
  width: var(--stat-col);
}

.c-team {
  width: auto;
}

thead th {
  padding: 0.35rem 0.2rem;
  font-size: 0.55rem;
  font-weight: 700;
  line-height: 1.1;
  text-transform: uppercase;
  letter-spacing: 0;
  color: var(--app-text-subtle);
  text-align: right;
  white-space: nowrap;
  background: var(--app-surface-muted);
  border-bottom: 1px solid var(--app-border);
}

thead th:first-child {
  border-top-left-radius: calc(var(--app-radius) - 1px);
}

thead th:last-child {
  border-top-right-radius: calc(var(--app-radius) - 1px);
}

tbody td {
  padding: 0.42rem 0.2rem;
  border-bottom: 1px solid var(--app-border);
  text-align: right;
  font-variant-numeric: tabular-nums;
  color: var(--app-text-muted);
  white-space: nowrap;
  vertical-align: middle;
  overflow: hidden;
  text-overflow: ellipsis;
}

tbody tr:last-child td {
  border-bottom: 0;
}

tbody tr:last-child td:first-child {
  border-bottom-left-radius: calc(var(--app-radius) - 1px);
}

tbody tr:last-child td:last-child {
  border-bottom-right-radius: calc(var(--app-radius) - 1px);
}

thead th:first-child,
tbody td:first-child {
  padding-left: var(--app-space-sm);
}

thead th:last-child,
tbody td:last-child {
  padding-right: var(--app-space-sm);
}

.col-rank,
.col-team,
thead .col-team {
  text-align: left;
}

.col-rank,
.col-team {
  position: sticky;
  z-index: 1;
  background: var(--app-surface);
}

.col-rank {
  left: 0;
}

.col-team {
  left: 2.15rem;
  box-shadow: 6px 0 8px -6px rgb(0 0 0 / 55%);
}

thead .col-rank,
thead .col-team {
  z-index: 2;
  background: var(--app-surface-muted);
}

thead th.col-rank,
tbody td.col-rank {
  width: 2.15rem;
  white-space: nowrap;
  overflow: visible;
  text-overflow: clip;
  padding-right: 0.25rem;
}

thead th:not(.col-rank):not(.col-team),
tbody td:not(.col-rank):not(.col-team) {
  overflow: visible;
  text-overflow: clip;
}

.col-team {
  overflow: hidden;
}

.team-cell {
  display: inline-flex;
  align-items: center;
  gap: 0.15rem;
  max-width: 100%;
}

.team-cell :deep(.team) {
  min-width: 0;
  max-width: 100%;
}

.team-cell :deep(.team-label) {
  color: var(--app-text);
}

.qual-dot {
  flex-shrink: 0;
  width: 0.3rem;
  height: 0.3rem;
  border-radius: 50%;
  background: var(--app-primary);
}

.rank {
  font-size: 0.625rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  color: var(--app-text-muted);
}

.rank--gold {
  color: #7a5c12;
}

.rank--silver {
  color: #5c6672;
}

.rank--bronze {
  color: #7a4d2a;
}

.points {
  font-weight: 800;
  color: var(--app-text);
}

.row--qualified .col-team :deep(.team-label) {
  color: var(--app-primary-dark);
}

.row--qualified td:first-child {
  box-shadow: inset 2px 0 0 var(--app-primary);
}

.diff--pos {
  font-weight: 700;
  color: var(--app-primary-dark);
}

.diff--neg {
  font-weight: 700;
  color: #9a3412;
}

.pdf-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
</style>
