<template>
  <AppPage>
    <PageHeader :title="t('tournaments.create')" :back-to="{ name: 'tournaments' }" />

    <form v-if="canCreate" class="app-form app-card form-card" @submit.prevent="onSubmit">
      <p class="progress">{{ t('tournaments.createFlow.progress', { current: stepIndex + 1, total: steps.length }) }}</p>
      <ol class="stepper" :style="{ '--step-count': String(steps.length) }">
        <li v-for="(item, index) in steps" :key="item">
          <button
            type="button"
            class="stepper-item"
            :class="{ current: index === stepIndex, done: index !== stepIndex && index <= furthest }"
            :disabled="index > furthest"
            :aria-current="index === stepIndex ? 'step' : undefined"
            @click="go(index)"
          >
            <span class="dot">{{ index + 1 }}</span>
            <span class="stepper-label">{{ stepLabel(item) }}</span>
          </button>
        </li>
      </ol>

      <div v-if="step === 'general'" class="step">
        <label class="app-field">
          <span>{{ t('tournaments.fields.name') }}</span>
          <InputText v-model="draft.name" fluid />
        </label>
        <label class="app-field">
          <span>{{ t('tournaments.fields.description') }}</span>
          <InputText v-model="draft.description" fluid />
        </label>
        <div class="app-field">
          <span>{{ t('tournaments.fields.admins') }}</span>
          <TournamentUserAutocomplete
            :placeholder="t('tournaments.fields.adminSearch')"
            :empty-label="t('tournaments.createFlow.adminEmpty')"
            :exclude-ids="draft.admins.map((admin) => admin.id)"
            @select="addAdmin"
          />
          <p class="hint">{{ t('tournaments.createFlow.adminHint') }}</p>
          <ul v-if="draft.admins.length" class="admins">
            <li v-for="admin in draft.admins" :key="admin.id">
              <span>{{ admin.email }}</span>
              <Button
                type="button"
                icon="pi pi-times"
                text
                rounded
                :aria-label="t('tournaments.actions.remove')"
                @click="removeAdmin(admin.id)"
              />
            </li>
          </ul>
        </div>
        <div class="pair">
          <label class="app-field">
            <span>{{ t('tournaments.fields.startsAt') }}</span>
            <input v-model="draft.startsAt" type="date" class="field-input" />
          </label>
          <label class="app-field">
            <span>{{ t('tournaments.fields.endsAt') }}</span>
            <input v-model="draft.endsAt" type="date" class="field-input" />
          </label>
        </div>
      </div>

      <div v-else-if="step === 'format'" class="step">
        <label class="app-field">
          <span>{{ t('tournaments.createFlow.formatChoice') }}</span>
          <select class="field-input" :value="draft.format" @change="onFormatInput">
            <option v-for="format in formats" :key="format" :value="format">
              {{ t(`tournaments.formats.${format}.name`) }}
            </option>
          </select>
        </label>
        <p class="hint">{{ t(`tournaments.formats.${draft.format}.summary`) }} {{ t(`tournaments.formats.${draft.format}.detail`) }}</p>
        <template v-if="draft.format !== 'super_melee'">
          <div class="pair">
            <label class="app-field">
              <span>{{ t('tournaments.fields.minPlayers') }}</span>
              <InputText v-model.number="draft.minPlayers" type="number" min="1" max="10" fluid />
            </label>
            <label class="app-field">
              <span>{{ t('tournaments.fields.maxPlayers') }}</span>
              <InputText v-model.number="draft.maxPlayers" type="number" min="1" max="10" fluid />
            </label>
          </div>
          <p class="hint">{{ t('tournaments.createFlow.minPlayersHint') }}</p>
        </template>
        <div v-if="hasFormatSettings" class="settings">
          <label v-if="fields.includes('pointsForWin')" class="app-field">
            <span>{{ t('tournaments.fields.pointsWin') }}</span>
            <InputText v-model.number="draft.pointsForWin" type="number" min="0" max="20" fluid />
          </label>
          <label v-if="fields.includes('swissRounds')" class="app-field">
            <span>{{ t('tournaments.createFlow.swissRounds') }}</span>
            <InputText v-model.number="draft.swissRounds" type="number" :min="swissRoundsMin" :max="swissRoundsMax" fluid />
          </label>
          <label v-if="fields.includes('playoffQualifiers')" class="app-field">
            <span>{{ t('tournaments.createFlow.qualifiers') }}</span>
            <select v-model.number="draft.playoffQualifiers" class="field-input">
              <option v-for="count in qualifierOptions" :key="count" :value="count">{{ count }}</option>
            </select>
          </label>
          <p v-if="fields.includes('noDraws')" class="hint">{{ t('tournaments.createFlow.drawsForbidden') }}</p>
          <p v-if="fields.includes('fixedQualifiers')" class="hint">{{ t('tournaments.createFlow.championshipQualifiers') }}</p>
          <p v-if="fields.includes('byes')" class="hint">{{ t('tournaments.createFlow.byesHint') }}</p>
          <p v-if="fields.includes('fullRanking')" class="hint">{{ t('tournaments.createFlow.fullRankingHint') }}</p>
          <p v-if="fields.includes('masters')" class="hint">{{ t('tournaments.createFlow.mastersHint') }}</p>
          <template v-if="fields.includes('slovak')">
            <label class="app-field">
              <span>{{ t('tournaments.fields.groupCount') }}</span>
              <InputText v-model.number="draft.slovakGroupCount" type="number" min="1" max="16" fluid />
            </label>
            <label class="app-field">
              <span>{{ t('tournaments.fields.teamsPerGroup') }}</span>
              <InputText v-model.number="draft.slovakTeamsPerGroup" type="number" min="2" max="16" fluid />
            </label>
            <label class="app-field">
              <span>{{ t('tournaments.fields.qualifiersPerGroup') }}</span>
              <InputText v-model.number="draft.slovakQualifiersPerGroup" type="number" min="1" max="15" fluid />
            </label>
            <label class="app-field">
              <span>{{ t('tournaments.fields.distribution') }}</span>
              <select v-model="draft.slovakDistribution" class="field-input">
                <option value="fixed_seeding">{{ t('tournaments.fields.fixedSeeding') }}</option>
                <option value="random">{{ t('tournaments.fields.randomDraw') }}</option>
              </select>
            </label>
            <p class="hint">{{ t('tournaments.createFlow.slovakHint') }}</p>
          </template>
          <template v-if="fields.includes('melee')">
            <label class="app-field">
              <span>{{ t('tournaments.createFlow.meleeTeamSize') }}</span>
              <select v-model.number="draft.meleeTeamSize" class="field-input">
                <option :value="2">{{ t('tournaments.createFlow.doublette') }}</option>
                <option :value="3">{{ t('tournaments.createFlow.triplette') }}</option>
              </select>
            </label>
            <label class="app-field">
              <span>{{ t('tournaments.createFlow.meleeRounds') }}</span>
              <InputText v-model.number="draft.meleeRounds" type="number" :min="meleeRoundsMin" :max="meleeRoundsMax" fluid />
            </label>
            <p class="hint">{{ t('tournaments.createFlow.meleeHint') }}</p>
          </template>
        </div>
      </div>

      <div v-else-if="step === 'lanes'" class="step">
        <label class="app-field">
          <span>{{ t('tournaments.fields.lanes') }}</span>
          <InputText v-model.number="draft.numberOfLanes" type="number" min="1" max="40" fluid />
        </label>
        <label class="app-field">
          <span>{{ t('tournaments.fields.excludedLanes') }}</span>
          <InputText v-model="draft.excludedText" placeholder="5, 8" fluid />
        </label>
        <p class="hint">{{ t('tournaments.createFlow.availableLanes') }} : {{ lanePreview.length ? lanePreview.join(', ') : t('tournaments.createFlow.none') }}</p>
      </div>

      <div v-else-if="step === 'rules'" class="step">
        <label class="app-field">
          <span>{{ t('tournaments.createFlow.rulesLabel') }}</span>
          <Textarea v-model="draft.rules" rows="6" auto-resize :maxlength="rulesMax" fluid />
        </label>
        <p class="hint">{{ t('tournaments.createFlow.rulesHint') }}</p>
      </div>

      <p v-else-if="step === 'teams' && draft.format === 'super_melee'" class="hint">
        {{ t('tournaments.createFlow.meleePlayersLater') }}
      </p>
      <TournamentCreateTeamsStep
        v-else-if="step === 'teams'"
        v-model:teams="draft.teams"
        :min-players-per-team="draft.minPlayers"
        :max-players-per-team="draft.maxPlayers"
        :show-seeding="draft.format === 'slovak_masters'"
        @error="onTeamsStepError"
      />

      <div v-else class="step review">
        <div class="review-row">
          <div>
            <p class="label">{{ t('tournaments.fields.name') }}</p>
            <p>{{ draft.name.trim() }}</p>
          </div>
          <Button type="button" :label="t('tournaments.createFlow.edit')" text @click="go(0)" />
        </div>
        <p v-if="draft.description.trim()" class="text">{{ draft.description.trim() }}</p>
        <p class="label">{{ t('tournaments.fields.admins') }}</p>
        <p>{{ draft.admins.map((admin) => admin.email).join(', ') }}</p>
        <p v-if="draft.format === 'super_melee'">
          {{ draft.meleeTeamSize === 3 ? t('tournaments.createFlow.triplette') : t('tournaments.createFlow.doublette') }}
          · {{ t('tournaments.createFlow.meleeRounds') }} : {{ draft.meleeRounds }}
        </p>
        <p v-else>{{ t('tournaments.createFlow.players', { min: draft.minPlayers, max: draft.maxPlayers }) }}</p>
        <div class="review-row">
          <div>
            <p class="label">{{ t('tournaments.createFlow.formatChoice') }}</p>
            <p>{{ t(`tournaments.formats.${draft.format}.name`) }}</p>
            <p v-if="fields.includes('pointsForWin')">{{ t('tournaments.fields.pointsWin') }} : {{ draft.pointsForWin }}</p>
            <p v-if="fields.includes('noDraws')">{{ t('tournaments.createFlow.drawsForbidden') }}</p>
            <p v-if="fields.includes('fixedQualifiers')">{{ t('tournaments.createFlow.championshipQualifiers') }}</p>
            <p v-if="fields.includes('swissRounds')">{{ t('tournaments.createFlow.swissRounds') }} : {{ draft.swissRounds }}</p>
            <p v-if="fields.includes('playoffQualifiers')">{{ t('tournaments.createFlow.qualifiers') }} : {{ draft.playoffQualifiers }}</p>
            <p v-if="fields.includes('byes')">{{ t('tournaments.createFlow.byesHint') }}</p>
            <p v-if="fields.includes('fullRanking')">{{ t('tournaments.createFlow.fullRankingHint') }}</p>
            <p v-if="fields.includes('masters')">{{ t('tournaments.createFlow.mastersHint') }}</p>
            <p v-if="fields.includes('slovak')">
              {{ t('tournaments.fields.groupCount') }} : {{ draft.slovakGroupCount }}
              · {{ t('tournaments.fields.teamsPerGroup') }} : {{ draft.slovakTeamsPerGroup }}
              · {{ t('tournaments.fields.qualifiersPerGroup') }} : {{ draft.slovakQualifiersPerGroup }}
              · {{ draft.slovakDistribution === 'random' ? t('tournaments.fields.randomDraw') : t('tournaments.fields.fixedSeeding') }}
            </p>
          </div>
          <Button type="button" :label="t('tournaments.createFlow.edit')" text @click="go(1)" />
        </div>
        <div class="review-row">
          <div>
            <p class="label">{{ t('tournaments.createFlow.availableLanes') }}</p>
            <p>{{ lanePreview.join(', ') }}</p>
            <p>{{ t('tournaments.fields.excludedLanes') }} : {{ excludedPreview.length ? excludedPreview.join(', ') : t('tournaments.createFlow.none') }}</p>
          </div>
          <Button type="button" :label="t('tournaments.createFlow.edit')" text @click="go(2)" />
        </div>
        <div class="review-row">
          <div>
            <p class="label">{{ t('tournaments.createFlow.rulesLabel') }}</p>
            <p class="text">{{ draft.rules.trim() || t('tournaments.createFlow.none') }}</p>
          </div>
          <Button type="button" :label="t('tournaments.createFlow.edit')" text @click="go(3)" />
        </div>
        <div class="review-row">
          <div>
            <p class="label">{{ draft.format === 'super_melee' ? t('tournaments.admin.playerList') : t('tournaments.admin.teams') }}</p>
            <p>{{ draft.format === 'super_melee' ? t('tournaments.createFlow.meleePlayersLater') : teamsReviewSummary }}</p>
            <ul v-if="draft.format !== 'super_melee' && draft.teams.length" class="review-teams">
              <li v-for="team in draft.teams" :key="team.localId">
                {{ teamReviewName(team) }}
              </li>
            </ul>
          </div>
          <Button type="button" :label="t('tournaments.createFlow.edit')" text @click="go(4)" />
        </div>
      </div>

      <Message v-if="stepError" severity="error">{{ stepError }}</Message>
      <Message v-if="error" severity="error">{{ error }}</Message>
      <div class="actions">
        <Button v-if="stepIndex > 0" type="button" :label="t('tournaments.createFlow.back')" outlined @click="back" />
        <Button
          v-if="step !== 'review'"
          type="button"
          :label="t('tournaments.createFlow.next')"
          @click="next"
        />
        <Button
          v-else
          type="submit"
          :label="t('tournaments.createFlow.create')"
          :loading="saving"
        />
      </div>
    </form>
  </AppPage>
</template>

<script setup lang="ts">
import Button from "primevue/button";
import InputText from "primevue/inputtext";
import Message from "primevue/message";
import Textarea from "primevue/textarea";
import { computed, reactive, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useRouter } from "vue-router";
import AppPage from "../components/layout/AppPage.vue";
import PageHeader from "../components/layout/PageHeader.vue";
import TournamentCreateTeamsStep from "../components/tournament/TournamentCreateTeamsStep.vue";
import TournamentUserAutocomplete from "../components/tournament/TournamentUserAutocomplete.vue";
import type { TournamentPendingTeam } from "../models/TournamentPendingTeam";
import type { TournamentUserSearchResponse } from "../dto/tournament/TournamentUserSearchResponse";
import { TOURNAMENT_CREATE_STEPS } from "../models/TournamentCreateDraft";
import {
	PLAYOFF_QUALIFIER_OPTIONS,
	MELEE_ROUNDS_MAX,
	MELEE_ROUNDS_MIN,
	SWISS_ROUNDS_MAX,
	SWISS_ROUNDS_MIN,
	TOURNAMENT_FORMATS,
	TOURNAMENT_RULES_MAX,
	isTournamentFormatId,
	type TournamentFormatId,
} from "../models/TournamentFormat";
import { userCanCreateTournaments } from "../models/UserRole";
import { tournamentsService } from "../services/tournaments";
import { useAuthStore } from "../stores/auth";
import {
	applyTournamentFormat,
	emptyTournamentCreateDraft,
	firstCreateIssue,
	openCreateStep,
	tournamentCreatePayload,
	visibleFormatFields,
} from "../utils/tournamentCreateDraft";
import { tournamentErrorMessage } from "../utils/tournamentError";
import { displayPendingTeamName } from "../utils/tournamentTeamDraft";
import { parseLaneNumbers, usableLaneNumbers } from "../utils/tournamentLanes";

const { t, te } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const canCreate = computed(() => userCanCreateTournaments(auth.user));
const draft = reactive(emptyTournamentCreateDraft());
const steps = TOURNAMENT_CREATE_STEPS;
const formats = TOURNAMENT_FORMATS;
const qualifierOptions = PLAYOFF_QUALIFIER_OPTIONS;
const swissRoundsMin = SWISS_ROUNDS_MIN;
const swissRoundsMax = SWISS_ROUNDS_MAX;
const meleeRoundsMin = MELEE_ROUNDS_MIN;
const meleeRoundsMax = MELEE_ROUNDS_MAX;
const rulesMax = TOURNAMENT_RULES_MAX;
const stepIndex = ref(0);
const furthest = ref(0);
const stepError = ref("");
const error = ref("");
const saving = ref(false);
const creatorAdminSeeded = ref(false);

const step = computed(() => steps[stepIndex.value]);
const fields = computed(() => visibleFormatFields(draft.format));
const hasFormatSettings = computed(() => fields.value.length > 0);
const excludedPreview = computed(() => parseLaneNumbers(draft.excludedText));
const lanePreview = computed(() =>
	usableLaneNumbers(draft.numberOfLanes || 0, excludedPreview.value),
);
const teamsReviewSummary = computed(() =>
	draft.teams.length === 0
		? t("tournaments.createFlow.teamsEmpty")
		: t("tournaments.createFlow.teamsCount", { count: draft.teams.length }),
);

function stepLabel(item: (typeof TOURNAMENT_CREATE_STEPS)[number]): string {
	if (item === "teams" && draft.format === "super_melee") {
		return t("tournaments.createFlow.steps.players");
	}
	return t(`tournaments.createFlow.steps.${item}`);
}

function teamReviewName(team: TournamentPendingTeam): string {
	return displayPendingTeamName(team);
}

function onTeamsStepError(caught: unknown): void {
	error.value = tournamentErrorMessage(caught, t, te);
}

watch(
	() => auth.user,
	(user) => {
		if (user && !userCanCreateTournaments(user)) {
			void router.replace({ name: "tournaments" });
			return;
		}
		if (!user || creatorAdminSeeded.value) {
			return;
		}
		if (!draft.admins.some((admin) => admin.id === user.id)) {
			draft.admins.unshift({ id: user.id, email: user.email });
		}
		creatorAdminSeeded.value = true;
	},
	{ immediate: true },
);

function selectFormat(format: TournamentFormatId): void {
	Object.assign(
		draft,
		applyTournamentFormat(
			{ ...draft, admins: [...draft.admins] },
			format,
		),
	);
}

function onFormatInput(event: Event): void {
	const value = (event.target as HTMLSelectElement).value;
	if (!isTournamentFormatId(value) || value === draft.format) {
		return;
	}
	selectFormat(value);
}

function go(index: number): void {
	const opened = openCreateStep(currentDraft(), stepIndex.value, index, furthest.value);
	applyNavigation(opened.step, opened.issue);
}

function next(): void {
	go(stepIndex.value + 1);
}

function back(): void {
	stepError.value = "";
	error.value = "";
	stepIndex.value = Math.max(0, stepIndex.value - 1);
}

function applyNavigation(nextStep: number, issue: string | null): void {
	stepError.value = issue ? t(`tournaments.createFlow.errors.${issue}`) : "";
	stepIndex.value = nextStep;
	if (issue) {
		return;
	}
	furthest.value = Math.max(furthest.value, nextStep);
	error.value = "";
}

function currentDraft() {
	return { ...draft, admins: [...draft.admins] };
}

function addAdmin(user: TournamentUserSearchResponse): void {
	if (!draft.admins.some((admin) => admin.id === user.id)) {
		draft.admins.push(user);
	}
}

function removeAdmin(id: number): void {
	draft.admins = draft.admins.filter((admin) => admin.id !== id);
}

async function onSubmit(): Promise<void> {
	if (step.value !== "review") {
		next();
		return;
	}
	const issue = firstCreateIssue(currentDraft());
	if (issue) {
		stepIndex.value = issue.step;
		stepError.value = t(`tournaments.createFlow.errors.${issue.issue}`);
		return;
	}
	stepError.value = "";
	error.value = "";
	saving.value = true;
	try {
		const payload = tournamentCreatePayload(currentDraft());
		const pendingTeams = draft.format === "super_melee" ? [] : [...draft.teams];
		let created = await tournamentsService.create(payload);
		for (const team of pendingTeams) {
			created = await tournamentsService.createTeam(
				created.id,
				team.name,
				team.players.map((player) => player.id),
				draft.format === "slovak_masters" ? team.seeding ?? 0 : null,
			);
		}
		await router.push({ name: "tournamentDetail", params: { id: created.id } });
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
	} finally {
		saving.value = false;
	}
}
</script>

<style scoped>
.form-card,
.step {
  display: grid;
  gap: var(--app-space-md);
}

.form-card {
  padding: var(--app-space-md);
}

.progress {
  margin: 0;
  color: var(--app-text-muted);
  font-size: 0.8125rem;
}

.stepper {
  display: grid;
  grid-template-columns: repeat(var(--step-count, 6), minmax(0, 1fr));
  gap: 0.25rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.stepper-item {
  display: grid;
  justify-items: center;
  gap: 0.35rem;
  width: 100%;
  min-height: var(--app-touch-min);
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--app-text-subtle);
}

.stepper-item:disabled {
  opacity: 0.4;
}

.dot {
  display: grid;
  place-items: center;
  width: 1.75rem;
  height: 1.75rem;
  border: 1px solid var(--app-border-strong);
  border-radius: 999px;
  background: var(--app-surface);
  font-size: 0.75rem;
  font-weight: 700;
}

.stepper-item.done .dot {
  border-color: var(--app-primary);
  background: var(--app-primary-soft);
  color: var(--app-primary);
}

.stepper-item.current .dot {
  border-color: var(--app-primary);
  background: var(--app-primary);
  color: #fff;
}

.stepper-item.current .stepper-label {
  color: var(--app-text);
  font-weight: 700;
}

.review-teams {
  margin: 0.35rem 0 0;
  padding-left: 1.1rem;
}

.stepper-label {
  max-width: 3.75rem;
  font-size: 0.62rem;
  line-height: 1.15;
  text-align: center;
}

.actions,
.review-row,
.admins li {
  display: flex;
  gap: var(--app-space-sm);
  align-items: center;
}

.admins {
  display: grid;
  gap: 0.25rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.admins li {
  justify-content: space-between;
  min-height: var(--app-touch-min);
  padding: 0 0.25rem 0 0.75rem;
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius-sm);
  background: var(--app-surface-muted);
}

.pair {
  display: grid;
  grid-template-columns: 1fr;
  gap: var(--app-space-sm);
}

.settings {
  display: grid;
  gap: var(--app-space-md);
  padding: var(--app-space-md);
  border-radius: var(--app-radius-sm);
  background: var(--app-surface-muted);
}

.hint,
.text,
.review p {
  margin: 0;
}

.hint {
  color: var(--app-text-muted);
  font-size: 0.875rem;
  line-height: 1.45;
}

.label {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  color: var(--app-text-muted);
}

.review-row {
  align-items: flex-start;
  justify-content: space-between;
}

.text {
  white-space: pre-wrap;
}

.field-input {
  width: 100%;
  min-height: var(--app-touch-min);
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius-sm);
  padding: 0.5rem 0.75rem;
  background: var(--app-surface);
  color: inherit;
  font: inherit;
}

.actions {
  justify-content: flex-end;
  flex-wrap: wrap;
}

@media (min-width: 720px) {
  .pair {
    grid-template-columns: 1fr 1fr;
  }
}
</style>
