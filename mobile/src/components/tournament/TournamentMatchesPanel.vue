<template>
  <section class="matches">
    <p v-if="championshipTabDays.length === 0 && playoffDays.length === 0" class="empty">{{ t('tournaments.matches.empty') }}</p>

    <!-- Avant tirage des play-offs : championnat (et play-offs vides) comme aujourd’hui -->
    <template v-if="!splitByPhase">
      <template v-if="playoffDays.length">
        <p class="section-label playoff-label">{{ t('tournaments.matches.playoffs') }}</p>
        <nav class="coach-subsegments" role="tablist" :aria-label="t('tournaments.matches.playoffs')">
          <div ref="playoffTrack" class="coach-subsegments-track">
            <button
              v-for="day in visiblePlayoffDays"
              :key="day.id"
              type="button"
              role="tab"
              class="coach-subsegment"
              :class="{ 'coach-subsegment--active': day.id === selectedPlayoffDayId }"
              :aria-selected="day.id === selectedPlayoffDayId"
              @click="selectPlayoffDay(day.id)"
            >
              {{ playoffTitle(day) }}
            </button>
          </div>
        </nav>
        <TournamentMatchesDaySection
          v-if="selectedPlayoffDay"
          :day="selectedPlayoffDay"
          :teams="teams"
          :melee-players="meleePlayers"
          :stages="stages"
          :viewer-team-id="viewerTeamId"
          :admin="admin"
          :finished="finished"
          :deleting-day="deletingDay"
          :save-score="saveScore"
          :save-day="saveDay"
          :delete-match="deleteMatch"
          :show-pdf="true"
          @export-pdf="exportDayPdf"
        />
      </template>

      <template v-if="championshipTabDays.length">
        <p v-if="playoffDays.length" class="section-label championship-label">{{ t('tournaments.matches.championship') }}</p>
        <nav class="coach-subsegments" role="tablist" :aria-label="roundNavLabel">
          <div ref="championshipTrack" class="coach-subsegments-track">
            <button
              v-for="day in championshipTabDays"
              :key="day.id"
              type="button"
              role="tab"
              class="coach-subsegment"
              :class="{ 'coach-subsegment--active': day.id === selectedChampionshipDayId }"
              :aria-selected="day.id === selectedChampionshipDayId"
              @click="selectChampionshipDay(day.id)"
            >
              {{ dayTabTitle(day) }}
            </button>
          </div>
        </nav>
        <TournamentMatchesDaySection
          v-if="selectedChampionshipDay"
          :day="selectedChampionshipDay"
          :teams="teams"
          :melee-players="meleePlayers"
          :stages="stages"
          :viewer-team-id="viewerTeamId"
          :admin="admin"
          :finished="finished"
          :deleting-day="deletingDay"
          :save-score="saveScore"
          :save-day="saveDay"
          :show-pdf="true"
          :delete-match="deleteMatch"
          :show-admin-day-actions="true"
          @export-pdf="exportDayPdf"
          @close-day="emit('close', $event)"
          @reopen-day="emit('reopen', $event)"
          @delete-day="removeDay"
        />
      </template>
    </template>

    <!-- Après tirage : un seul bloc avec sous-menu Championnat / Play-offs -->
    <template v-else>
      <nav class="phase-nav" role="tablist" :aria-label="t('tournaments.matches.phaseNav')">
        <div class="coach-subsegments-track">
          <button
            type="button"
            role="tab"
            class="coach-subsegment phase-tab"
            :class="{ 'coach-subsegment--active': phaseView === 'playoff' }"
            :aria-selected="phaseView === 'playoff'"
            @click="phaseView = 'playoff'"
          >
            {{ t('tournaments.matches.playoffs') }}
          </button>
          <button
            type="button"
            role="tab"
            class="coach-subsegment phase-tab"
            :class="{ 'coach-subsegment--active': phaseView === 'championship' }"
            :aria-selected="phaseView === 'championship'"
            @click="phaseView = 'championship'"
          >
            {{ t('tournaments.matches.championship') }}
          </button>
        </div>
      </nav>

      <template v-if="phaseView === 'playoff'">
        <nav class="coach-subsegments" role="tablist" :aria-label="t('tournaments.matches.playoffs')">
          <div ref="playoffTrack" class="coach-subsegments-track">
            <button
              v-for="day in visiblePlayoffDays"
              :key="day.id"
              type="button"
              role="tab"
              class="coach-subsegment"
              :class="{ 'coach-subsegment--active': day.id === selectedPlayoffDayId }"
              :aria-selected="day.id === selectedPlayoffDayId"
              @click="selectPlayoffDay(day.id)"
            >
              {{ playoffTitle(day) }}
            </button>
          </div>
        </nav>
        <TournamentMatchesDaySection
          v-if="selectedPlayoffDay"
          :day="selectedPlayoffDay"
          :teams="teams"
          :melee-players="meleePlayers"
          :stages="stages"
          :viewer-team-id="viewerTeamId"
          :admin="admin"
          :finished="finished"
          :deleting-day="deletingDay"
          :save-score="saveScore"
          :save-day="saveDay"
          :delete-match="deleteMatch"
          :show-pdf="true"
          @export-pdf="exportDayPdf"
        />
      </template>

      <template v-else-if="championshipTabDays.length">
        <nav class="coach-subsegments" role="tablist" :aria-label="roundNavLabel">
          <div ref="championshipTrack" class="coach-subsegments-track">
            <button
              v-for="day in championshipTabDays"
              :key="day.id"
              type="button"
              role="tab"
              class="coach-subsegment"
              :class="{ 'coach-subsegment--active': day.id === selectedChampionshipDayId }"
              :aria-selected="day.id === selectedChampionshipDayId"
              @click="selectChampionshipDay(day.id)"
            >
              {{ dayTabTitle(day) }}
            </button>
          </div>
        </nav>
        <TournamentMatchesDaySection
          v-if="selectedChampionshipDay"
          :day="selectedChampionshipDay"
          :teams="teams"
          :melee-players="meleePlayers"
          :stages="stages"
          :viewer-team-id="viewerTeamId"
          :admin="admin"
          :finished="finished"
          :deleting-day="deletingDay"
          :save-score="saveScore"
          :save-day="saveDay"
          :show-pdf="true"
          :delete-match="deleteMatch"
          :show-admin-day-actions="true"
          @export-pdf="exportDayPdf"
          @close-day="emit('close', $event)"
          @reopen-day="emit('reopen', $event)"
          @delete-day="removeDay"
        />
      </template>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import type { TournamentDay } from "../../models/TournamentDay";
import type { TournamentDetail } from "../../models/TournamentDetail";
import type { TournamentTeam, TournamentTeamPlayer } from "../../models/TournamentTeam";
import { downloadTournamentDayPdf } from "../../utils/exportTournamentDayPdf";
import {
	currentPlayoffDayId,
	defaultRoundDayId,
} from "../../utils/tournamentDays";
import { formatTournamentMatchSideName } from "../../utils/tournamentMatchSideName";
import {
	stageTeams,
	teamNameWithSeeding,
	tournamentTeamSeeding,
} from "../../utils/tournamentSeeding";

import TournamentMatchesDaySection from "./TournamentMatchesDaySection.vue";

type PhaseView = "championship" | "playoff";

const props = defineProps<{
	tournamentName: string;
	days: TournamentDay[];
	stages: TournamentDetail["stages"];
	viewerTeamId: number | null;
	teams: TournamentTeam[];
	meleePlayers?: TournamentTeamPlayer[];
	playoffsGenerated?: boolean;
	admin: boolean;
	finished?: boolean;
	saveScore: (
		payload:
			| {
					matchId: number;
					score1: number | null;
					score2: number | null;
					live?: boolean;
			  }
			| { matchId: number; clear: true },
	) => Promise<boolean>;
	saveDay: (payload: {
		dayId: number;
		byeTeamIds?: number[];
		matches: {
			matchId: number;
			team1Id?: number;
			team2Id?: number;
			laneNumber?: number;
		}[];
	}) => Promise<boolean>;
	deleteDay: (dayId: number) => Promise<void>;
	deleteMatch?: (matchId: number) => Promise<boolean>;
}>();

const emit = defineEmits<{
	close: [dayId: number];
	reopen: [dayId: number];
}>();

const deletingDay = ref(false);
const phaseView = ref<PhaseView>("playoff");

const { t } = useI18n();
const championshipTrack = ref<HTMLElement | null>(null);
const playoffTrack = ref<HTMLElement | null>(null);
const selectedChampionshipDayId = ref<number | null>(null);
const selectedPlayoffDayId = ref<number | null>(null);

const championshipDays = computed(() => props.days);
const playoffDays = computed(() => [] as TournamentDay[]);
const catchUpDay = computed(() =>
	props.days.find((day) => day.phase === "catch_up") ?? null,
);
const hasCatchUpMatches = computed(
	() => (catchUpDay.value?.matches.length ?? 0) > 0,
);
const championshipTabDays = computed(() => {
	const days = [...championshipDays.value];
	if (hasCatchUpMatches.value && catchUpDay.value) {
		days.push(catchUpDay.value);
	}
	return days;
});
const roundNavLabel = computed(() => t("tournaments.matches.meleeRounds"));
const visiblePlayoffDays = computed(() =>
	playoffDays.value.filter((day) => day.matches.length > 0),
);
const splitByPhase = computed(
	() => props.playoffsGenerated && visiblePlayoffDays.value.length > 0,
);

const currentChampionshipId = computed(() =>
	defaultRoundDayId(championshipTabDays.value),
);
const currentPlayoffId = computed(() =>
	currentPlayoffDayId(props.days),
);

async function removeDay(dayId: number): Promise<void> {
	deletingDay.value = true;
	try {
		await props.deleteDay(dayId);
	} finally {
		deletingDay.value = false;
	}
}

const selectedChampionshipDay = computed(() =>
	championshipTabDays.value.find(
		(day) => day.id === selectedChampionshipDayId.value,
	),
);
const selectedPlayoffDay = computed(() =>
	visiblePlayoffDays.value.find(
		(day) => day.id === selectedPlayoffDayId.value,
	),
);

watch(
	() => props.playoffsGenerated,
	(generated) => {
		if (generated) {
			phaseView.value = "playoff";
		}
	},
);

watch(
	[championshipTabDays, currentChampionshipId],
	() => {
		const ids = championshipTabDays.value.map((day) => day.id);
		if (ids.length === 0) {
			selectedChampionshipDayId.value = null;
			return;
		}
		if (
			selectedChampionshipDayId.value === null ||
			!ids.includes(selectedChampionshipDayId.value)
		) {
			const preferred = currentChampionshipId.value;
			selectedChampionshipDayId.value =
				preferred !== null && ids.includes(preferred) ? preferred : ids[0];
		}
	},
	{ immediate: true },
);

watch(
	[visiblePlayoffDays, currentPlayoffId],
	() => {
		const ids = visiblePlayoffDays.value.map((day) => day.id);
		if (ids.length === 0) {
			selectedPlayoffDayId.value = null;
			return;
		}
		if (
			selectedPlayoffDayId.value === null ||
			!ids.includes(selectedPlayoffDayId.value)
		) {
			const preferred = currentPlayoffId.value;
			selectedPlayoffDayId.value =
				preferred !== null && ids.includes(preferred)
					? preferred
					: ids[ids.length - 1];
		}
	},
	{ immediate: true },
);

watch(phaseView, () => {
	void scrollActiveTab(
		phaseView.value === "playoff" ? playoffTrack : championshipTrack,
	);
});

watch(selectedChampionshipDayId, () => {
	if (!splitByPhase.value || phaseView.value === "championship") {
		void scrollActiveTab(championshipTrack);
	}
});

watch(selectedPlayoffDayId, () => {
	if (!splitByPhase.value || phaseView.value === "playoff") {
		void scrollActiveTab(playoffTrack);
	}
});

onMounted(() => {
	if (splitByPhase.value) {
		void scrollActiveTab(playoffTrack);
		return;
	}
	if (playoffDays.value.length > 0) {
		void scrollActiveTab(playoffTrack);
		return;
	}
	void scrollActiveTab(championshipTrack);
});

function selectChampionshipDay(id: number): void {
	selectedChampionshipDayId.value = id;
}

function selectPlayoffDay(id: number): void {
	selectedPlayoffDayId.value = id;
}

async function scrollActiveTab(track: {
	value: HTMLElement | null;
}): Promise<void> {
	await nextTick();
	const active = track.value?.querySelector<HTMLElement>(
		".coach-subsegment--active",
	);
	active?.scrollIntoView({
		inline: "center",
		block: "nearest",
		behavior: "smooth",
	});
}

function playoffTitle(day: TournamentDay): string {
	if (!day.playoffRound) {
		return t("tournaments.matches.playoffs");
	}
	return t(`tournaments.matches.rounds.${day.playoffRound}`);
}

function dayTabTitle(day: TournamentDay): string {
	if (day.phase === "catch_up") {
		return t("tournaments.matches.catchUpDay");
	}
	if (day.phase === "group") {
		if (day.bracketKey === "slovak-rr") {
			return t("tournaments.matches.day", { number: day.number });
		}
		if (day.bracketKey === "masters-cross") {
			return t("tournaments.matches.mastersCross");
		}
		if (day.bracketKey === "masters-barrage") {
			return t("tournaments.matches.mastersBarrage");
		}
		return t("tournaments.matches.mastersOpen");
	}
	if (day.phase === "double_elim_pools") {
		if (day.bracketKey === "pools-cross") {
			return t("tournaments.matches.mastersCross");
		}
		if (day.bracketKey === "pools-barrage") {
			return t("tournaments.matches.mastersBarrage");
		}
		return t("tournaments.matches.mastersOpen");
	}
	if (day.phase === "knockout" || day.phase === "double_elimination") {
		const preliminary =
			(day.byeTeamIds?.length ?? 0) > 0 || (day.exemptTeamIds?.length ?? 0) > 0;
		if (preliminary) {
			return t("tournaments.matches.cadrage");
		}
		if (day.playoffRound === "final") {
			return t("tournaments.matches.rounds.final");
		}
		if (day.playoffRound) {
			return t(`tournaments.matches.rounds.${day.playoffRound}`);
		}
		return t("tournaments.matches.round", { number: day.number });
	}
	if (day.playoffRound === "tiebreak") {
		return t("tournaments.matches.rounds.tiebreak");
	}
	if (
		day.phase === "swiss" ||
		day.phase === "melee" ||
		day.phase === "super_melee" ||
		day.phase === "abcd" ||
		day.phase === "round_robin"
	) {
		return t("tournaments.matches.round", { number: day.number });
	}
	return t("tournaments.matches.day", { number: day.number });
}

function dayPdfTitle(day: TournamentDay): string {
	if (day.phase === "playoff") {
		return playoffTitle(day);
	}
	return dayTabTitle(day);
}

async function exportDayPdf(day: TournamentDay): Promise<void> {
	const teams = stageTeams(props.teams, props.stages, day.stageId);
	await downloadTournamentDayPdf(
		`${props.tournamentName}-${dayPdfTitle(day)}`,
		props.tournamentName,
		dayPdfTitle(day),
		{
			lane: t("tournaments.pdf.lane"),
			team1: t("tournaments.pdf.team1"),
			team2: t("tournaments.pdf.team2"),
			score: t("tournaments.pdf.score"),
			wave: (wave) => t("tournaments.matches.wave", { wave }),
		},
		day.matches.map((match) => ({
			lane: match.laneNumber,
			wave: match.wave ?? 1,
			team1: teamNameWithSeeding(
				formatTournamentMatchSideName(match.team1, t),
				tournamentTeamSeeding(teams, match.team1.teamId),
			),
			team2: teamNameWithSeeding(
				formatTournamentMatchSideName(match.team2, t),
				tournamentTeamSeeding(teams, match.team2.teamId),
			),
			score1: match.score1,
			score2: match.score2,
		})),
	);
}
</script>

<style scoped>
.matches {
  display: grid;
  gap: var(--app-space-sm);
  min-width: 0;
}

.coach-subsegments {
  min-width: 0;
}

.phase-nav .coach-subsegments-track {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.375rem;
}

.phase-tab {
  width: 100%;
  justify-content: center;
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

.section-label {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--app-text-muted);
}

.championship-label {
  margin-top: var(--app-space-md);
  padding-top: var(--app-space-sm);
  border-top: 1px solid var(--app-border);
}

.empty {
  margin: 0;
}
</style>
