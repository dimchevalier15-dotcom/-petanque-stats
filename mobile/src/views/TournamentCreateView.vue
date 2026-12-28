<template>
  <AppPage>
    <PageHeader :title="t('tournaments.create')" :back-to="{ name: 'tournaments' }" />

    <form class="app-form app-card form-card" @submit.prevent="onSubmit">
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
          <InputText v-model="draft.name" fluid data-cy="tournament-create-name" />
        </label>
        <label class="app-field">
          <span>{{ t('tournaments.fields.description') }}</span>
          <InputText v-model="draft.description" fluid />
        </label>
        <label class="app-field">
          <span>{{ t('tournaments.fields.country') }}</span>
          <div data-cy="tournament-create-country">
            <Dropdown
              v-model="draft.countryId"
              :options="countries"
              option-label="name"
              option-value="id"
              :placeholder="t('tournaments.placeholders.country')"
              overlay-class="context-dropdown-overlay"
              scroll-height="40vh"
              filter
              fluid
            />
          </div>
        </label>
        <div class="app-field">
          <span>{{ t('tournaments.fields.admins') }}</span>
          <TournamentUserAutocomplete
            :placeholder="t('tournaments.fields.adminSearch')"
            :empty-label="t('tournaments.createFlow.adminEmpty')"
            :exclude-ids="draft.admins.map((admin) => admin.id)"
            @select="addAdmin"
          />
          <p class="hint">{{ t(adminHintKey) }}</p>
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
        <TournamentRegistrationPicker v-model="draft.registration" />
      </div>

      <div v-else-if="step === 'format'" class="step">
        <div v-for="(stage, index) in draft.stages" :key="index" class="settings">
          <label class="app-field">
            <span>{{ t('tournaments.createFlow.stageChoice', { number: index + 1 }) }}</span>
            <select class="field-input" :value="stage.system" :data-cy="`tournament-stage-system-${index}`" @change="onStageInput(index, $event)">
              <option value="">{{ t('tournaments.createFlow.stageNone') }}</option>
              <option v-for="system in optionsForStage(draft, index)" :key="system" :value="system">
                {{ t(`tournaments.formats.${system}.name`) }}
              </option>
            </select>
          </label>
          <p v-if="stage.system" class="hint">{{ t(`tournaments.formats.${stage.system}.summary`) }} {{ t(`tournaments.formats.${stage.system}.detail`) }}</p>
          <template v-if="stage.system === 'swiss'">
            <label class="app-field">
              <span>{{ t('tournaments.createFlow.swissRounds') }}</span>
              <InputText
                v-model.number="stage.rounds"
                type="number"
                :min="swissRoundsMin"
                :max="swissRoundsMax"
                fluid
                :data-cy="`tournament-stage-${index}-swiss-rounds`"
              />
            </label>
            <label class="app-field">
              <span>{{ t('tournaments.createFlow.swissTieBreak') }}</span>
              <select v-model="stage.tieBreak" class="field-input" :data-cy="`tournament-stage-${index}-tie-break`">
                <option v-for="tieBreak in swissTieBreaks" :key="tieBreak" :value="tieBreak">
                  {{ t(`tournaments.createFlow.tieBreaks.${tieBreak}`) }}
                </option>
              </select>
            </label>
            <p class="hint">{{ t(`tournaments.createFlow.tieBreakHints.${stage.tieBreak}`) }}</p>
            <label v-if="index < selectedCount - 1" class="app-field">
              <span>{{ t('tournaments.createFlow.qualifiers') }}</span>
              <InputText
                v-model.number="stage.qualifiers"
                type="number"
                min="2"
                fluid
                :data-cy="`tournament-stage-${index}-qualifiers`"
              />
            </label>
          </template>
          <template v-if="stage.system === 'round_robin'">
            <label class="app-field">
              <span>{{ t('tournaments.fields.groupCount') }}</span>
              <InputText
                v-model.number="stage.groupCount"
                type="number"
                min="1"
                max="16"
                fluid
                :data-cy="`tournament-stage-${index}-group-count`"
              />
            </label>
            <label v-if="index < selectedCount - 1" class="app-field">
              <span>{{ t('tournaments.fields.qualifiersPerGroup') }}</span>
              <InputText
                v-model.number="stage.qualifiersPerGroup"
                type="number"
                min="1"
                max="15"
                fluid
                :data-cy="`tournament-stage-${index}-qualifiers-per-group`"
              />
            </label>
            <label class="app-field">
              <span>{{ t('tournaments.fields.distribution') }}</span>
              <select
                v-model="stage.distribution"
                class="field-input"
                :data-cy="`tournament-stage-${index}-distribution`"
              >
                <option value="fixed_seeding">{{ t('tournaments.fields.fixedSeeding') }}</option>
                <option value="random">{{ t('tournaments.fields.randomDraw') }}</option>
              </select>
            </label>
          </template>
          <template v-if="stage.system === 'double_elim_pools'">
            <label v-if="index < selectedCount - 1" class="app-field">
              <span>{{ t('tournaments.fields.qualifiersPerGroup') }}</span>
              <InputText v-model.number="stage.qualifiersPerGroup" type="number" min="1" max="3" fluid />
            </label>
            <label class="app-field">
              <span>{{ t('tournaments.fields.distribution') }}</span>
              <select v-model="stage.distribution" class="field-input">
                <option value="fixed_seeding">{{ t('tournaments.fields.fixedSeeding') }}</option>
                <option value="random">{{ t('tournaments.fields.randomDraw') }}</option>
              </select>
            </label>
            <p class="hint">{{ t('tournaments.createFlow.mastersHint') }}</p>
          </template>
          <label v-if="stage.system === 'knockout'" class="app-field check">
            <input v-model="stage.thirdPlaceMatch" type="checkbox" :data-cy="`tournament-stage-${index}-third-place`" />
            <span>{{ t('tournaments.createFlow.thirdPlaceMatch') }}</span>
          </label>
          <template v-if="stage.system === 'melee' || stage.system === 'super_melee'">
            <label class="app-field">
              <span>{{ t('tournaments.createFlow.meleeTeamSize') }}</span>
              <select v-model.number="stage.teamSize" class="field-input">
                <option :value="2">{{ t('tournaments.createFlow.doublette') }}</option>
                <option :value="3">{{ t('tournaments.createFlow.triplette') }}</option>
              </select>
            </label>
            <label v-if="stage.system === 'super_melee'" class="app-field">
              <span>{{ t('tournaments.createFlow.meleeRounds') }}</span>
              <InputText v-model.number="stage.rounds" type="number" :min="meleeRoundsMin" :max="meleeRoundsMax" fluid />
            </label>
          </template>
        </div>
        <template v-if="!individualRoster">
          <div class="pair">
            <label class="app-field">
              <span>{{ t('tournaments.fields.minPlayers') }}</span>
              <InputText
                v-model.number="draft.minPlayers"
                type="number"
                min="1"
                max="10"
                fluid
                data-cy="tournament-create-min-players"
              />
            </label>
            <label class="app-field">
              <span>{{ t('tournaments.fields.maxPlayers') }}</span>
              <InputText
                v-model.number="draft.maxPlayers"
                type="number"
                min="1"
                max="10"
                fluid
                data-cy="tournament-create-max-players"
              />
            </label>
          </div>
          <p class="hint">{{ t('tournaments.createFlow.minPlayersHint') }}</p>
        </template>
      </div>

      <div v-else-if="step === 'lanes'" class="step">
        <label class="app-field">
          <span>{{ t('tournaments.fields.lanes') }}</span>
          <InputText v-model.number="draft.numberOfLanes" type="number" min="1" max="40" fluid data-cy="tournament-create-lanes" />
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

      <p v-else-if="step === 'teams' && individualRoster" class="hint">
        {{ t(superMelee ? 'tournaments.createFlow.superMeleePlayersLater' : 'tournaments.createFlow.meleePlayersLater') }}
      </p>
      <TournamentCreateTeamsStep
        v-else-if="step === 'teams'"
        v-model:teams="draft.teams"
        :min-players-per-team="draft.minPlayers"
        :max-players-per-team="draft.maxPlayers"
        :show-seeding="true"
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
        <p class="label">{{ t('tournaments.fields.country') }}</p>
        <p>{{ selectedCountryName }}</p>
        <p class="label">{{ t('tournaments.registration.label') }}</p>
        <p>{{ t(`tournaments.registration.${draft.registration}.name`) }}</p>
        <p v-if="individualRoster">
          {{ draft.stages[0].teamSize === 3 ? t('tournaments.createFlow.triplette') : t('tournaments.createFlow.doublette') }}
        </p>
        <p v-else>{{ t('tournaments.createFlow.players', { min: draft.minPlayers, max: draft.maxPlayers }) }}</p>
        <div class="review-row">
          <div>
            <p class="label">{{ t('tournaments.createFlow.formatChoice') }}</p>
            <p v-for="(stage, index) in selectedStages" :key="index">
              {{ t('tournaments.createFlow.stageChoice', { number: index + 1 }) }} :
              {{ t(`tournaments.formats.${stage.system}.name`) }}
              <template v-if="stage.system === 'swiss'"> · {{ t(`tournaments.createFlow.tieBreaks.${stage.tieBreak}`) }}</template>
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
            <p class="label">{{ individualRoster ? t('tournaments.admin.playerList') : t('tournaments.admin.teams') }}</p>
            <p>{{ individualRoster ? t(superMelee ? 'tournaments.createFlow.superMeleePlayersLater' : 'tournaments.createFlow.meleePlayersLater') : teamsReviewSummary }}</p>
            <ul v-if="!individualRoster && draft.teams.length" class="review-teams">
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
          data-cy="tournament-create-next"
          @click="next"
        />
        <Button
          v-else
          type="submit"
          :label="t('tournaments.createFlow.create')"
          :loading="saving"
          data-cy="tournament-create-submit"
        />
      </div>
    </form>
  </AppPage>
</template>

<script setup lang="ts">
import Button from "primevue/button";
import Dropdown from "primevue/dropdown";
import InputText from "primevue/inputtext";
import Message from "primevue/message";
import Textarea from "primevue/textarea";
import { computed, onMounted, reactive, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useRouter } from "vue-router";
import AppPage from "../components/layout/AppPage.vue";
import PageHeader from "../components/layout/PageHeader.vue";
import TournamentCreateTeamsStep from "../components/tournament/TournamentCreateTeamsStep.vue";
import TournamentRegistrationPicker from "../components/tournament/TournamentRegistrationPicker.vue";
import TournamentUserAutocomplete from "../components/tournament/TournamentUserAutocomplete.vue";
import type { TournamentUserSearchResponse } from "../dto/tournament/TournamentUserSearchResponse";
import type { Country } from "../models/Country";
import type { TournamentPendingTeam } from "../models/TournamentPendingTeam";
import { TOURNAMENT_CREATE_STEPS } from "../models/TournamentCreateDraft";
import {
	MELEE_ROUNDS_MAX,
	MELEE_ROUNDS_MIN,
	SWISS_ROUNDS_MAX,
	SWISS_ROUNDS_MIN,
	SWISS_TIE_BREAKS,
	TOURNAMENT_RULES_MAX,
	isTournamentSystemId,
	usesIndividualRoster,
} from "../models/TournamentFormat";
import { userCanBrowseAccounts } from "../models/UserRole";
import { clubsService } from "../services/clubs";
import { countriesService } from "../services/countries";
import { playersService } from "../services/players";
import { tournamentsService } from "../services/tournaments";
import { useAuthStore } from "../stores/auth";
import {
	applyStageSystem,
	emptyTournamentCreateDraft,
	firstCreateIssue,
	openCreateStep,
	optionsForStage,
	selectedSystems,
	tournamentCreatePayload,
} from "../utils/tournamentCreateDraft";
import { countryIdFromClub } from "../utils/tournamentDefaultCountry";
import { tournamentErrorMessage } from "../utils/tournamentError";
import { displayPendingTeamName } from "../utils/tournamentTeamDraft";
import { parseLaneNumbers, usableLaneNumbers } from "../utils/tournamentLanes";

const { t, te } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const adminHintKey = computed(() =>
	userCanBrowseAccounts(auth.user) ? "tournaments.createFlow.adminHint" : "tournaments.createFlow.adminHintExact",
);
const draft = reactive(emptyTournamentCreateDraft());
const steps = TOURNAMENT_CREATE_STEPS;
const swissRoundsMin = SWISS_ROUNDS_MIN;
const swissRoundsMax = SWISS_ROUNDS_MAX;
const swissTieBreaks = SWISS_TIE_BREAKS;
const meleeRoundsMin = MELEE_ROUNDS_MIN;
const meleeRoundsMax = MELEE_ROUNDS_MAX;
const rulesMax = TOURNAMENT_RULES_MAX;
const stepIndex = ref(0);
const furthest = ref(0);
const stepError = ref("");
const error = ref("");
const saving = ref(false);
const creatorAdminSeeded = ref(false);
const countries = ref<Country[]>([]);
const countrySeeded = ref(false);

const step = computed(() => steps[stepIndex.value]);
const selectedCount = computed(() => selectedSystems(draft).length);
const individualRoster = computed(() => {
	const first = selectedSystems(draft)[0];
	return first !== undefined && usesIndividualRoster(first);
});
const superMelee = computed(() => selectedSystems(draft)[0] === "super_melee");
const selectedStages = computed(() =>
	draft.stages.filter((stage) => isTournamentSystemId(stage.system)),
);
const excludedPreview = computed(() => parseLaneNumbers(draft.excludedText));
const lanePreview = computed(() =>
	usableLaneNumbers(draft.numberOfLanes || 0, excludedPreview.value),
);
const teamsReviewSummary = computed(() =>
	draft.teams.length === 0
		? t("tournaments.createFlow.teamsEmpty")
		: t("tournaments.createFlow.teamsCount", { count: draft.teams.length }),
);
const selectedCountryName = computed(
	() => countries.value.find((country) => country.id === draft.countryId)?.name ?? "",
);

function stepLabel(item: (typeof TOURNAMENT_CREATE_STEPS)[number]): string {
	if (item === "teams" && individualRoster.value) {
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

watch(
	() => auth.user?.playerId ?? null,
	() => {
		void seedDefaultCountry();
	},
	{ immediate: true },
);

onMounted(() => {
	void loadCountries();
});

async function loadCountries(): Promise<void> {
	try {
		countries.value = await countriesService.list();
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
	}
}

async function seedDefaultCountry(): Promise<void> {
	if (countrySeeded.value || draft.countryId !== null) {
		return;
	}
	const playerId = auth.user?.playerId ?? null;
	if (playerId === null) {
		return;
	}
	try {
		const player = await playersService.getById(playerId);
		if (player.clubId == null) {
			countrySeeded.value = true;
			return;
		}
		const clubs = await clubsService.list();
		const countryId = countryIdFromClub(player.clubId, clubs);
		if (countryId !== null && draft.countryId === null) {
			draft.countryId = countryId;
		}
		countrySeeded.value = true;
	} catch {
		countrySeeded.value = true;
	}
}

function onStageInput(index: number, event: Event): void {
	const value = (event.target as HTMLSelectElement).value;
	const system = value === "" ? "" : value;
	if (system !== "" && !isTournamentSystemId(system)) {
		return;
	}
	Object.assign(draft, applyStageSystem({ ...draft, admins: [...draft.admins], stages: draft.stages.map((stage) => ({ ...stage })) }, index, system));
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
		const pendingTeams = individualRoster.value ? [] : [...draft.teams];
		let created = await tournamentsService.create(payload);
		for (const team of pendingTeams) {
			created = await tournamentsService.createTeam(
				created.id,
				team.name,
				team.players.map((player) => player.id),
				team.seeding ?? 0,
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
  color: var(--app-on-primary);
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

.check {
  display: flex;
  gap: 0.5rem;
  align-items: center;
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
