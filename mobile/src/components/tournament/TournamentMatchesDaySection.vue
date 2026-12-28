<template>
  <div class="day-body">
    <p class="round-note">{{ t(`tournaments.matches.${day.status}`) }}</p>
    <p v-if="branchLabel" class="round-note">{{ branchLabel }}</p>
    <p v-if="exemptNames.length" class="round-note">
      {{ t("tournaments.matches.exempts") }} {{ exemptNames.join(", ") }}
    </p>
    <p v-if="restingNames.length" class="round-note">
      {{ t("tournaments.matches.resting") }} {{ restingNames.join(", ") }}
    </p>
    <DayMatches
      :day="day"
      :teams="dayTeams"
      :melee-players="meleePlayers"
      :team-groups="teamGroups"
      :viewer-team-id="viewerTeamId"
      :admin="admin"
      :save-score="saveScore"
      :save-day="saveDay"
      :delete-match="day.phase === 'catch_up' ? deleteMatch : undefined"
    />
    <div v-if="showPdf || showAdminDayActions" class="day-actions">
      <Button
        v-if="showPdf"
        type="button"
        outlined
        icon="pi pi-file-pdf"
        :label="t('tournaments.actions.exportDayPdf')"
        @click="emit('exportPdf', day)"
      />
      <Button
        v-if="showAdminDayActions && admin && day.deletable"
        class="delete-day"
        severity="danger"
        outlined
        :label="t('tournaments.actions.deleteDay')"
        :loading="deletingDay"
        @click="confirmDelete = true"
      />
      <Button
        v-if="showAdminDayActions && admin && day.readyToClose"
        class="close"
        :label="t('tournaments.actions.closeDay')"
        @click="emit('closeDay', day.id)"
      />
      <Button
        v-if="showAdminDayActions && admin && !finished && day.status === 'closed'"
        class="close"
        outlined
        :label="t('tournaments.actions.reopenDay')"
        @click="emit('reopenDay', day.id)"
      />
      <Button
        v-if="showAdminDayActions && admin"
        type="button"
        text
        rounded
        icon="pi pi-info-circle"
        :aria-label="t('tournaments.matches.closeInfoTitle')"
        @click="closeInfo = true"
      />
    </div>
    <Dialog
      v-model:visible="closeInfo"
      modal
      :header="t('tournaments.matches.closeInfoTitle')"
      :style="{ width: 'min(28rem, 92vw)' }"
    >
      <p class="info-text">{{ t('tournaments.matches.closeInfoClose') }}</p>
      <p class="info-text">{{ t('tournaments.matches.closeInfoReopen') }}</p>
    </Dialog>
    <Dialog
      v-model:visible="confirmDelete"
      modal
      :header="t('tournaments.matches.deleteDayTitle')"
      :style="{ width: 'min(28rem, 92vw)' }"
    >
      <p class="info-text">{{ t('tournaments.matches.deleteDayBody') }}</p>
      <template #footer>
        <Button
          type="button"
          :label="t('tournaments.actions.cancel')"
          text
          @click="confirmDelete = false"
        />
        <Button
          type="button"
          severity="danger"
          :label="t('tournaments.actions.deleteDay')"
          :loading="deletingDay"
          @click="confirmRemoveDay"
        />
      </template>
    </Dialog>
  </div>
</template>

<script setup lang="ts">
import Button from "primevue/button";
import Dialog from "primevue/dialog";
import { computed, ref } from "vue";
import { useI18n } from "vue-i18n";
import type { TournamentDay } from "../../models/TournamentDay";
import type { TournamentDetail } from "../../models/TournamentDetail";
import type {
	TournamentTeam,
	TournamentTeamPlayer,
} from "../../models/TournamentTeam";
import { stageTeamGroups } from "../../utils/tournamentGroups";
import { stageTeams, teamNameWithSeeding } from "../../utils/tournamentSeeding";
import DayMatches from "./TournamentDayMatches.vue";

const props = defineProps<{
	day: TournamentDay;
	teams: TournamentTeam[];
	meleePlayers?: TournamentTeamPlayer[];
	stages: TournamentDetail["stages"];
	viewerTeamId: number | null;
	admin: boolean;
	finished?: boolean;
	deletingDay: boolean;
	showPdf?: boolean;
	showAdminDayActions?: boolean;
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
	deleteMatch?: (matchId: number) => Promise<boolean>;
}>();

const emit = defineEmits<{
	exportPdf: [day: TournamentDay];
	closeDay: [dayId: number];
	reopenDay: [dayId: number];
	deleteDay: [dayId: number];
}>();

const { t } = useI18n();
const closeInfo = ref(false);
const confirmDelete = ref(false);

function confirmRemoveDay(): void {
	confirmDelete.value = false;
	emit("deleteDay", props.day.id);
}

const dayTeams = computed(() =>
	stageTeams(props.teams, props.stages, props.day.stageId),
);

function teamName(teamId: number): string {
	const team = dayTeams.value.find((item) => item.id === teamId);
	if (!team) {
		return String(teamId);
	}
	return teamNameWithSeeding(team.name, team.seeding);
}

function playerName(playerId: number): string {
	const player = (props.meleePlayers ?? []).find(
		(item) => item.id === playerId,
	);
	if (!player) {
		return String(playerId);
	}
	const name = `${player.firstName} ${player.lastName}`.trim();
	return name !== "" ? name : player.nickname || String(playerId);
}

const teamGroups = computed(() =>
	stageTeamGroups(props.stages, props.day.stageId),
);
const exemptNames = computed(() =>
	(props.day.exemptTeamIds ?? []).map(teamName),
);
const restingNames = computed(() => {
	if (props.day.phase === "melee") {
		return (props.day.byeTeamIds ?? []).map(playerName);
	}
	return props.day.bracketKey === "slovak-rr"
		? (props.day.byeTeamIds ?? []).map(teamName)
		: [];
});
const branchLabel = computed(() => {
	const key = props.day.bracketKey;
	if (
		!key ||
		key === "R" ||
		key.startsWith("ko-") ||
		key.startsWith("playoff-") ||
		key.startsWith("slovak")
	) {
		return "";
	}
	return key
		.split("/")
		.slice(1)
		.map((part) =>
			part === "W"
				? t("tournaments.matches.winnersBranch")
				: t("tournaments.matches.losersBranch"),
		)
		.join(" · ");
});
</script>

<style scoped>
.day-body {
  display: grid;
  gap: var(--app-space-sm);
  min-width: 0;
}

.round-note {
  margin: 0;
  font-size: 0.92rem;
}

.day-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.delete-day,
.close {
  justify-self: start;
}

.info-text {
  margin: 0 0 var(--app-space-sm);
  line-height: 1.45;
}
</style>
