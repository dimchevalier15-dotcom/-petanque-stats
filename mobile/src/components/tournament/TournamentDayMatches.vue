<template>
  <div class="match-list">
    <article
      v-for="match in day.matches"
      :key="match.id"
      class="match"
      :class="{ 'match--mine': match.highlighted, 'match--fictional': match.fictional }"
    >
      <p v-if="match.playoffRound === 'third_place'" class="round-note">
        {{ t("tournaments.matches.rounds.third_place") }}
      </p>
      <div class="line">
        <TournamentTeamCompositionHint
          :label="sideLabel(match.team1)"
          :player-subtitle="sidePlayerName(match.team1)"
          :players="sidePlayers(match.team1)"
        />
        <div class="score-cell">
          <div v-if="showScoreRead(match)" class="score-read">
            <span class="score">{{ scoreText(match) }}</span>
            <Button
              type="button"
              icon="pi pi-pencil"
              text
              rounded
              size="small"
              class="score-edit-btn"
              :aria-label="t('tournaments.actions.editScore')"
              :disabled="isSaving(match.id, 'score')"
              @click="openScoreEdit(match.id)"
            />
            <Button
              type="button"
              icon="pi pi-eraser"
              text
              rounded
              size="small"
              severity="danger"
              class="score-edit-btn"
              :aria-label="t('tournaments.actions.clearScore')"
              :disabled="isSaving(match.id, 'score')"
              @click="clearScore(match.id)"
            />
          </div>
          <template v-else-if="match.viewerCanEditScore">
            <div class="score-inputs">
              <InputText
                v-model="drafts[match.id].score1"
                type="number"
                inputmode="numeric"
                min="0"
                max="13"
                class="score-input"
                :disabled="isSaving(match.id, 'score')"
              />
              <span class="score-sep" aria-hidden="true">–</span>
              <InputText
                v-model="drafts[match.id].score2"
                type="number"
                inputmode="numeric"
                min="0"
                max="13"
                class="score-input"
                :disabled="isSaving(match.id, 'score')"
              />
            </div>
            <div v-if="showSaveAction(match, 'score') || (scoreEditMode[match.id] && hasScore(match) && !scoreDirty(match))" class="score-actions">
              <Button
                v-if="showSaveAction(match, 'score')"
                type="button"
                size="small"
                class="match-validate-btn score-validate-btn"
                :class="{ 'match-validate-btn--saved': savePhase(match.id, 'score') === 'success' }"
                icon="pi pi-check"
                :loading="savePhase(match.id, 'score') === 'loading'"
                :disabled="savePhase(match.id, 'score') === 'success'"
                :label="validateLabel(match.id, 'score')"
                @click="submitScore(match.id)"
              />
              <template v-else-if="scoreEditMode[match.id] && hasScore(match) && !scoreDirty(match)">
                <Button
                  type="button"
                  size="small"
                  severity="danger"
                  outlined
                  :label="t('tournaments.actions.clearScore')"
                  :loading="savePhase(match.id, 'score') === 'loading'"
                  :disabled="isSaving(match.id, 'score')"
                  @click="clearScore(match.id)"
                />
                <button
                  type="button"
                  class="score-cancel"
                  @click="closeScoreEdit(match.id)"
                >
                  {{ t('tournaments.actions.cancel') }}
                </button>
              </template>
            </div>
          </template>
          <span v-else class="score">{{ scoreText(match) }}</span>
        </div>
        <TournamentTeamCompositionHint
          align="right"
          :label="sideLabel(match.team2)"
          :player-subtitle="sidePlayerName(match.team2)"
          :players="sidePlayers(match.team2)"
        />
      </div>
      <div class="meta">
        <span>{{ t('tournaments.matches.lane', { lane: match.laneNumber }) }}</span>
        <span v-if="(match.wave ?? 1) > 1">{{ t('tournaments.matches.wave', { wave: match.wave }) }}</span>
        <span>{{ t(`tournaments.matches.${match.status}`) }}</span>
        <span v-if="match.fictional">{{ t('tournaments.matches.fictional') }}</span>
      </div>
      <div v-if="canEditTeams(match)" class="edit-row">
        <select
          v-model.number="drafts[match.id].team1"
          class="lane-select team-select"
          :disabled="daySaving"
        >
          <option v-for="team in selectableTeams" :key="team.id" :value="team.id">{{ teamOptionLabel(team) }}</option>
        </select>
        <select
          v-model.number="drafts[match.id].team2"
          class="lane-select team-select"
          :disabled="daySaving"
        >
          <option v-for="team in selectableTeams" :key="team.id" :value="team.id">{{ teamOptionLabel(team) }}</option>
        </select>
      </div>
      <div v-if="admin" class="edit-row">
        <select
          v-model.number="drafts[match.id].lane"
          class="lane-select lane-select--solo"
          :disabled="daySaving"
        >
          <option v-for="lane in day.usableLaneNumbers" :key="lane" :value="lane">{{ lane }}</option>
        </select>
      </div>
      <div v-if="canDeleteCatchUp(match)" class="edit-row">
        <Button
          type="button"
          severity="danger"
          text
          :label="t('tournaments.actions.deleteCatchUpMatch')"
          :loading="deletingMatchId === match.id"
          :disabled="deletingMatchId !== null"
          @click="removeCatchUp(match.id)"
        />
      </div>
    </article>
    <article v-if="byeDraft.length" class="match match--bye">
      <div class="meta">
        <span>{{ t(roundDay ? "tournaments.matches.byes" : "tournaments.matches.resting") }}</span>
      </div>
      <div v-for="(teamId, index) in byeDraft" :key="index" class="bye-row">
        <select
          v-if="canEditByes"
          class="lane-select team-select bye-select"
          :value="teamId"
          :disabled="daySaving"
          @change="onByeChange(index, Number(($event.target as HTMLSelectElement).value))"
        >
          <option v-for="team in selectableTeams" :key="team.id" :value="team.id">{{ teamOptionLabel(team) }}</option>
        </select>
        <TournamentTeamCompositionHint
          v-else
          :label="teamLabel(teamId)"
          :player-subtitle="teamPlayerName(teamId)"
          :players="teamPlayers(teamId)"
        />
        <span v-if="roundDay" class="bye-win">{{ t("tournaments.matches.byeWin") }}</span>
      </div>
    </article>
    <div v-if="showDaySave" class="day-save">
      <Button
        type="button"
        class="match-validate-btn day-save-btn"
        :class="{ 'match-validate-btn--saved': dayPhase === 'success' }"
        :icon="dayPhase === 'success' ? 'pi pi-check' : 'pi pi-save'"
        :loading="dayPhase === 'loading'"
        :disabled="dayPhase !== 'idle'"
        :label="dayPhase === 'success' ? t('tournaments.actions.saved') : t('tournaments.actions.saveDayChanges')"
        @click="submitDay"
      />
    </div>
  </div>
</template>

<script setup lang="ts">
import Button from "primevue/button";
import InputText from "primevue/inputtext";
import { computed, reactive, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import type {
	TournamentDay,
	TournamentMatch,
	TournamentMatchSide,
} from "../../models/TournamentDay";
import type {
	TournamentTeam,
	TournamentTeamPlayer,
} from "../../models/TournamentTeam";
import {
	formatTournamentMatchSideName,
	tournamentMatchSideFirstPlayerName,
	tournamentMatchSidePlayers,
	tournamentTeamFirstPlayerName,
	tournamentTeamPlayers,
} from "../../utils/tournamentMatchSideName";
import {
	teamNameWithSeeding,
	tournamentTeamSeeding,
} from "../../utils/tournamentSeeding";
import TournamentTeamCompositionHint from "./TournamentTeamCompositionHint.vue";

type EditKind = "score";
type SavePhase = "idle" | "loading" | "success";

const SAVE_FEEDBACK_MS = 1800;

const props = defineProps<{
	day: TournamentDay;
	teams: TournamentTeam[];
	meleePlayers?: TournamentTeamPlayer[];
	admin: boolean;
	saveScore: (
		payload:
			| { matchId: number; score1: number; score2: number }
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

const { t } = useI18n();
const deletingMatchId = ref<number | null>(null);
const drafts = reactive<
	Record<
		number,
		{
			score1: string;
			score2: string;
			lane: number;
			team1: number;
			team2: number;
		}
	>
>({});
const saveStates = reactive<Record<string, SavePhase>>({});
const byeDraft = ref<number[]>(baseByeIds());
const dayPhase = ref<SavePhase>("idle");
const daySaving = computed(() => dayPhase.value === "loading");
const scoreEditMode = reactive<Record<number, boolean>>({});

function stateKey(matchId: number, kind: EditKind): string {
	return `${matchId}:${kind}`;
}

function ensureDraft(match: TournamentMatch): void {
	drafts[match.id] ??= {
		score1: match.score1 === null ? "" : String(match.score1),
		score2: match.score2 === null ? "" : String(match.score2),
		lane: match.laneNumber,
		team1: match.team1.teamId ?? 0,
		team2: match.team2.teamId ?? 0,
	};
}

let syncedDayId = props.day.id;

function syncDraftsFromServer(matches: TournamentMatch[]): void {
	if (syncedDayId !== props.day.id || !byesDirty()) {
		byeDraft.value = baseByeIds();
		syncedDayId = props.day.id;
	}
	for (const match of matches) {
		ensureDraft(match);
		const draft = drafts[match.id];
		if (!scoreDirty(match)) {
			draft.score1 = match.score1 === null ? "" : String(match.score1);
			draft.score2 = match.score2 === null ? "" : String(match.score2);
		}
		if (!teamsDirty(match)) {
			draft.team1 = match.team1.teamId ?? 0;
			draft.team2 = match.team2.teamId ?? 0;
		}
		if (!laneDirty(match)) {
			draft.lane = match.laneNumber;
		}
	}
}

syncDraftsFromServer(props.day.matches);

watch(
	() => props.day.matches,
	(matches) => {
		syncDraftsFromServer(matches);
	},
	{ deep: true },
);

const roundDay = computed(() => props.day.phase !== "super_melee");

function canEditTeams(match: TournamentMatch): boolean {
	if (!props.admin || match.fictional) {
		return false;
	}
	return match.score1 === null && match.score2 === null;
}

const canEditByes = computed(() => props.admin && roundDay.value);

function baseByeIds(): number[] {
	return [...(props.day.byeTeamIds ?? [])];
}

// In swiss and knockout rounds the teams only move between matches and byes.
const selectableTeams = computed(() => {
	if (!roundDay.value) {
		return props.teams;
	}
	const ids = new Set<number>(props.day.byeTeamIds ?? []);
	for (const match of props.day.matches) {
		for (const side of [match.team1, match.team2]) {
			if (side.teamId !== null && side.teamId !== undefined) {
				ids.add(side.teamId);
			}
		}
	}
	return props.teams.filter((team) => ids.has(team.id));
});

function teamName(teamId: number): string {
	return props.teams.find((team) => team.id === teamId)?.name ?? String(teamId);
}

function teamLabel(teamId: number): string {
	return teamNameWithSeeding(
		teamName(teamId),
		tournamentTeamSeeding(props.teams, teamId),
	);
}

function teamOptionLabel(team: TournamentTeam): string {
	return teamNameWithSeeding(team.name, team.seeding);
}

function sideLabel(side: TournamentMatchSide): string {
	return teamNameWithSeeding(
		sideName(side),
		tournamentTeamSeeding(props.teams, side.teamId),
	);
}

function teamPlayerName(teamId: number): string {
	return tournamentTeamFirstPlayerName(props.teams, teamId);
}

function sidePlayerName(side: TournamentMatchSide): string {
	return tournamentMatchSideFirstPlayerName(side, props.teams);
}

function teamPlayers(teamId: number): TournamentTeamPlayer[] {
	return tournamentTeamPlayers(props.teams, teamId);
}

function sidePlayers(side: TournamentMatchSide): TournamentTeamPlayer[] {
	return tournamentMatchSidePlayers(
		side,
		props.teams,
		props.meleePlayers ?? [],
	);
}

function byesDirty(): boolean {
	const saved = baseByeIds();
	return (
		byeDraft.value.length !== saved.length ||
		byeDraft.value.some((teamId, index) => teamId !== saved[index])
	);
}

// The team picked as bye leaves its match (or other bye slot) and the former bye takes its place.
function onByeChange(index: number, teamId: number): void {
	const previous = byeDraft.value[index];
	if (teamId === previous) {
		return;
	}
	const otherIndex = byeDraft.value.findIndex(
		(id, i) => i !== index && id === teamId,
	);
	if (otherIndex >= 0) {
		byeDraft.value[otherIndex] = previous;
	}
	for (const match of props.day.matches) {
		const draft = drafts[match.id];
		if (draft?.team1 === teamId) {
			draft.team1 = previous;
		}
		if (draft?.team2 === teamId) {
			draft.team2 = previous;
		}
	}
	byeDraft.value[index] = teamId;
}

function canDeleteCatchUp(match: TournamentMatch): boolean {
	return (
		props.admin &&
		props.day.phase === "catch_up" &&
		props.deleteMatch !== undefined &&
		match.score1 === null &&
		match.score2 === null
	);
}

async function removeCatchUp(matchId: number): Promise<void> {
	if (!props.deleteMatch) {
		return;
	}
	deletingMatchId.value = matchId;
	try {
		await props.deleteMatch(matchId);
	} finally {
		deletingMatchId.value = null;
	}
}

function draftScore(value: string): number | null {
	const trimmed = value.trim();
	if (trimmed === "") {
		return null;
	}
	return Number(trimmed);
}

function scoreDirty(match: TournamentMatch): boolean {
	const draft = drafts[match.id];
	if (!draft) {
		return false;
	}
	return (
		draftScore(draft.score1) !== match.score1 ||
		draftScore(draft.score2) !== match.score2
	);
}

function teamsDirty(match: TournamentMatch): boolean {
	const draft = drafts[match.id];
	if (!draft) {
		return false;
	}
	return (
		draft.team1 !== (match.team1.teamId ?? 0) ||
		draft.team2 !== (match.team2.teamId ?? 0)
	);
}

function laneDirty(match: TournamentMatch): boolean {
	const draft = drafts[match.id];
	return draft ? draft.lane !== match.laneNumber : false;
}

function savePhase(matchId: number, kind: EditKind): SavePhase {
	return saveStates[stateKey(matchId, kind)] ?? "idle";
}

function isSaving(matchId: number, kind: EditKind): boolean {
	return savePhase(matchId, kind) === "loading";
}

function showSaveAction(match: TournamentMatch, kind: EditKind): boolean {
	const phase = savePhase(match.id, kind);
	if (phase === "loading" || phase === "success") {
		return true;
	}
	return scoreDirty(match);
}

function validateLabel(matchId: number, kind: EditKind): string {
	if (savePhase(matchId, kind) === "success") {
		return t("tournaments.actions.saved");
	}
	return t("tournaments.actions.validate");
}

async function runSave(
	matchId: number,
	kind: EditKind,
	save: () => Promise<boolean>,
): Promise<void> {
	const key = stateKey(matchId, kind);
	saveStates[key] = "loading";
	const ok = await save();
	if (!ok) {
		saveStates[key] = "idle";
		return;
	}
	saveStates[key] = "success";
	if (kind === "score") {
		closeScoreEdit(matchId);
	}
	window.setTimeout(() => {
		if (saveStates[key] === "success") {
			saveStates[key] = "idle";
		}
	}, SAVE_FEEDBACK_MS);
}

async function submitScore(matchId: number): Promise<void> {
	const draft = drafts[matchId];
	await runSave(matchId, "score", () =>
		props.saveScore({
			matchId,
			score1: Number(draft.score1),
			score2: Number(draft.score2),
		}),
	);
}

async function clearScore(matchId: number): Promise<void> {
	await runSave(matchId, "score", () =>
		props.saveScore({
			matchId,
			clear: true,
		}),
	);
}

const dirtyDayMatches = computed(() =>
	props.day.matches.filter(
		(match) =>
			(canEditTeams(match) && teamsDirty(match)) ||
			(props.admin && laneDirty(match)),
	),
);
const showDaySave = computed(
	() =>
		props.admin &&
		(dirtyDayMatches.value.length > 0 ||
			(canEditByes.value && byesDirty()) ||
			dayPhase.value !== "idle"),
);

async function submitDay(): Promise<void> {
	const matches = dirtyDayMatches.value.map((match) => {
		const draft = drafts[match.id];
		const item: {
			matchId: number;
			team1Id?: number;
			team2Id?: number;
			laneNumber?: number;
		} = { matchId: match.id };
		if (canEditTeams(match) && teamsDirty(match)) {
			item.team1Id = draft.team1;
			item.team2Id = draft.team2;
		}
		if (laneDirty(match)) {
			item.laneNumber = draft.lane;
		}
		return item;
	});
	dayPhase.value = "loading";
	const ok = await props.saveDay({
		dayId: props.day.id,
		matches,
		...(roundDay.value && byesDirty()
			? { byeTeamIds: [...byeDraft.value] }
			: {}),
	});
	if (!ok) {
		dayPhase.value = "idle";
		return;
	}
	dayPhase.value = "success";
	window.setTimeout(() => {
		dayPhase.value = "idle";
	}, SAVE_FEEDBACK_MS);
}

function sideName(side: TournamentMatchSide): string {
	return formatTournamentMatchSideName(side, t);
}

function hasScore(match: TournamentMatch): boolean {
	return match.score1 !== null && match.score2 !== null;
}

function showScoreInputs(match: TournamentMatch): boolean {
	if (!match.viewerCanEditScore) {
		return false;
	}
	if (!hasScore(match)) {
		return true;
	}
	if (scoreEditMode[match.id]) {
		return true;
	}
	const phase = savePhase(match.id, "score");
	return phase === "loading" || phase === "success" || scoreDirty(match);
}

function showScoreRead(match: TournamentMatch): boolean {
	return match.viewerCanEditScore && hasScore(match) && !showScoreInputs(match);
}

function openScoreEdit(matchId: number): void {
	scoreEditMode[matchId] = true;
}

function closeScoreEdit(matchId: number): void {
	scoreEditMode[matchId] = false;
}

function scoreText(match: TournamentMatch): string {
	if (!hasScore(match)) {
		return "–";
	}
	return `${match.score1} - ${match.score2}`;
}
</script>

<style scoped>
.match-list {
  display: grid;
  gap: var(--app-space-sm);
}

.round-note {
  margin: 0;
  color: var(--app-text-muted);
  font-size: 0.8125rem;
  font-weight: 700;
}

.match {
  display: grid;
  gap: 0.35rem;
  padding: 0.6rem 0.7rem;
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius-sm);
  background: var(--app-surface);
}

.match--mine {
  border-color: #2563eb;
  background: var(--app-primary-soft);
}

.line {
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  gap: 0.4rem;
  align-items: center;
}

.score-cell {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.35rem;
  justify-self: center;
}

.score-read {
  display: flex;
  align-items: center;
  gap: 0.1rem;
}

.score {
  font-variant-numeric: tabular-nums;
  font-weight: 800;
}

.score-inputs {
  display: flex;
  align-items: center;
  gap: 0.25rem;
}

.score-inputs :deep(input.p-inputtext) {
  width: 2.65rem;
  min-height: 2.25rem;
  text-align: center;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  padding-inline: 0.25rem;
  -moz-appearance: textfield;
  appearance: textfield;
}

.score-inputs :deep(input.p-inputtext::-webkit-outer-spin-button),
.score-inputs :deep(input.p-inputtext::-webkit-inner-spin-button) {
  -webkit-appearance: none;
  margin: 0;
}

.score-sep {
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  color: var(--app-text-muted);
}

.score-actions {
  display: flex;
  justify-content: center;
}

.score-validate-btn {
  margin-left: 0 !important;
}

.score-cancel {
  border: 0;
  padding: 0.15rem 0.35rem;
  background: transparent;
  color: var(--app-text-muted);
  font-size: 0.75rem;
  font-weight: 600;
  cursor: pointer;
}

.score-edit-btn {
  flex-shrink: 0;
  width: 1.85rem;
  height: 1.85rem;
  padding: 0;
  color: var(--app-text-muted);
}

.meta {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  align-items: center;
  color: var(--app-text-muted);
  font-size: 0.75rem;
}

.edit-row {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  align-items: center;
}

.edit-row :deep(input.p-inputtext) {
  width: 4.25rem;
  min-height: 2.5rem;
}

.lane-select {
  min-height: 2.5rem;
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius-sm);
  background: var(--app-surface);
  color: var(--app-text);
  color-scheme: light;
  font: inherit;
  padding-inline: 0.5rem;
}

.lane-select--solo {
  width: 4.25rem;
}

.team-select {
  width: 7.5rem;
}

.match--bye {
  border-style: dashed;
}

.bye-row {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  align-items: center;
}

.bye-select {
  width: auto;
  min-width: 7.5rem;
}

.bye-win {
  color: var(--app-text-muted);
  font-size: 0.75rem;
}

.day-save {
  display: flex;
  justify-content: flex-end;
}

.day-save :deep(.match-validate-btn.p-button) {
  font-weight: 600;
  background: var(--app-primary) !important;
  border-color: var(--app-primary) !important;
}

.day-save :deep(.match-validate-btn--saved.p-button) {
  background: #15803d !important;
  border-color: #15803d !important;
}

.edit-row .match-validate-btn {
  flex-shrink: 0;
  margin-left: auto;
  transition: background 0.2s ease, border-color 0.2s ease;
}

.edit-row :deep(.match-validate-btn.p-button) {
  font-weight: 600;
  font-size: 0.8125rem;
  padding-inline: 0.65rem;
  background: var(--app-primary) !important;
  border-color: var(--app-primary) !important;
}

.edit-row :deep(.match-validate-btn--saved.p-button) {
  background: #15803d !important;
  border-color: #15803d !important;
}
</style>
