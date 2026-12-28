<template>
  <div class="teams-step">
    <p class="hint">{{ t('tournaments.createFlow.teamsHint') }}</p>

    <div class="team-create app-card" data-cy="tournament-team-add-panel">
      <TournamentTeamCreateForm
        :min-players-per-team="minPlayersPerTeam"
        :max-players-per-team="maxPlayersPerTeam"
        :exclude-ids="rosterIds"
        :show-seeding="showSeeding"
        :title="t('tournaments.admin.addTeam')"
        :submit-label="t('tournaments.createFlow.addTeam')"
        :reset-key="addFormResetKey"
        submit-on-enter
        @submit="addTeam"
        @error="(error) => emit('error', error)"
      />
    </div>

    <p class="list-title" role="status">
      {{ t('teamEntry.teams', { count: teams.length }) }}
      <span v-if="lastAddedName" class="added">
        <i class="pi pi-check" aria-hidden="true" />
        {{ t('teamEntry.added', { name: lastAddedName }) }}
      </span>
    </p>

    <ul v-if="teams.length > 0" class="team-list">
      <li v-for="team in newestFirst" :key="team.localId">
        <details
          class="team-fold app-card"
          :class="{ 'team-fold--new': team.localId === lastAddedId }"
          :open="expandedId === team.localId"
        >
          <summary class="team-summary" @click.prevent="toggleExpand(team.localId)">
            <span class="team-summary-identity">
              <span class="team-summary-name">{{ displayName(team) }}</span>
              <span
                v-if="showSeeding && formatTournamentSeeding(team.seeding)"
                class="team-summary-seeding"
              >{{ formatTournamentSeeding(team.seeding) }}</span>
            </span>
            <span class="team-summary-meta">{{
              t('tournaments.admin.playerCount', { count: team.players.length })
            }}</span>
            <Button
              type="button"
              icon="pi pi-times"
              text
              rounded
              severity="danger"
              class="team-remove"
              :aria-label="t('tournaments.actions.remove')"
              @click.stop="removeTeam(team.localId)"
            />
            <i class="pi pi-chevron-down team-chevron" aria-hidden="true" />
          </summary>
          <div class="team-body">
            <TournamentTeamCreateForm
              :min-players-per-team="minPlayersPerTeam"
              :max-players-per-team="maxPlayersPerTeam"
              :exclude-ids="excludeIdsForTeam(team.localId)"
              :show-seeding="showSeeding"
              :initial-draft="teamDraft(team)"
              :reset-key="editResetKeys[team.localId] ?? 0"
              :submit-label="t('tournaments.actions.save')"
              show-cancel
              @submit="(payload) => saveTeam(team.localId, payload)"
              @cancel="closeExpand"
              @error="(error) => emit('error', error)"
            />
          </div>
        </details>
      </li>
    </ul>
    <p v-else class="empty app-card">{{ t('tournaments.createFlow.teamsEmpty') }}</p>

  </div>
</template>

<script setup lang="ts">
import Button from "primevue/button";
import { computed, ref } from "vue";
import { useI18n } from "vue-i18n";
import type { Player } from "../../models/Player";
import type { TournamentPendingTeam } from "../../models/TournamentPendingTeam";
import {
	displayPendingTeamName,
	newPendingTeamId,
	rosterPlayerIdsFromPending,
} from "../../utils/tournamentTeamDraft";
import { formatTournamentSeeding } from "../../utils/tournamentSeeding";
import TournamentTeamCreateForm from "./TournamentTeamCreateForm.vue";

const props = withDefaults(
	defineProps<{
		teams: TournamentPendingTeam[];
		minPlayersPerTeam: number;
		maxPlayersPerTeam: number;
		showSeeding?: boolean;
	}>(),
	{ showSeeding: false },
);

const emit = defineEmits<{
	"update:teams": [teams: TournamentPendingTeam[]];
	error: [error: unknown];
}>();

const { t } = useI18n();

const expandedId = ref<string | null>(null);
const editResetKeys = ref<Record<string, number>>({});
const addFormResetKey = ref(0);

const rosterIds = computed(() => rosterPlayerIdsFromPending(props.teams));
// The team just added shows up right under the form, without scrolling.
const newestFirst = computed(() => [...props.teams].reverse());
const lastAddedId = ref<string | null>(null);
const lastAddedName = computed(() => {
	const team = props.teams.find((item) => item.localId === lastAddedId.value);
	return team ? displayName(team) : "";
});

function displayName(team: TournamentPendingTeam): string {
	return displayPendingTeamName(team);
}

function teamDraft(team: TournamentPendingTeam): {
	name: string;
	players: Player[];
	seeding: number | null;
} {
	return { name: team.name, players: [...team.players], seeding: team.seeding };
}

function excludeIdsForTeam(localId: string): number[] {
	return rosterPlayerIdsFromPending(
		props.teams.filter((team) => team.localId !== localId),
	);
}

function toggleExpand(localId: string): void {
	if (expandedId.value === localId) {
		expandedId.value = null;
		return;
	}
	expandedId.value = localId;
	editResetKeys.value = {
		...editResetKeys.value,
		[localId]: (editResetKeys.value[localId] ?? 0) + 1,
	};
}

function closeExpand(): void {
	expandedId.value = null;
}

function saveTeam(
	localId: string,
	payload: { name: string; players: Player[]; seeding: number | null },
): void {
	expandedId.value = null;
	emit(
		"update:teams",
		props.teams.map((team) =>
			team.localId === localId
				? { ...team, name: payload.name, players: payload.players, seeding: payload.seeding }
				: team,
		),
	);
}

function addTeam(payload: { name: string; players: Player[]; seeding: number | null }): void {
	const localId = newPendingTeamId();
	lastAddedId.value = localId;
	emit("update:teams", [
		...props.teams,
		{
			localId,
			name: payload.name,
			players: payload.players,
			seeding: payload.seeding,
		},
	]);
	addFormResetKey.value += 1;
}

function removeTeam(localId: string): void {
	if (expandedId.value === localId) {
		expandedId.value = null;
	}
	emit(
		"update:teams",
		props.teams.filter((team) => team.localId !== localId),
	);
}
</script>

<style scoped>
.teams-step {
  display: grid;
  gap: var(--app-space-md);
}

.hint,
.empty {
  margin: 0;
  color: var(--app-text-muted);
  font-size: 0.875rem;
  line-height: 1.45;
}

.list-title {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: var(--app-space-xs);
  margin: 0;
  font-size: 0.875rem;
  font-weight: 700;
}

.added {
  color: var(--app-primary-dark);
}

.team-fold--new {
  animation: team-added 1.6s ease;
}

@keyframes team-added {
  from {
    background: var(--app-primary-soft);
    border-color: var(--app-primary);
  }
}

.team-list {
  display: grid;
  gap: var(--app-space-sm);
  margin: 0;
  padding: 0;
  list-style: none;
}

.team-fold,
.empty,
.team-create {
  padding: 0;
  overflow: hidden;
}

.team-summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--app-space-sm);
  min-height: var(--app-touch-min);
  padding: var(--app-space-sm) var(--app-space-md);
  font-weight: 700;
  cursor: pointer;
  list-style: none;
}

.team-summary::-webkit-details-marker {
  display: none;
}

.team-summary-identity {
  display: flex;
  align-items: baseline;
  gap: 0.35rem;
  flex: 1;
  min-width: 0;
}

.team-summary-name {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.team-summary-seeding {
  flex-shrink: 0;
  font-weight: 700;
}

.team-summary-meta {
  flex-shrink: 0;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--app-text-muted);
}

.team-remove {
  flex-shrink: 0;
}

.team-chevron {
  flex-shrink: 0;
  font-size: 0.75rem;
  color: var(--app-text-muted);
  transition: transform 0.15s ease;
}

.team-fold[open] {
  border-color: color-mix(in srgb, var(--app-primary) 38%, var(--app-border));
  box-shadow:
    0 0 0 1px color-mix(in srgb, var(--app-primary) 14%, transparent),
    var(--app-shadow-md);
}

.team-fold[open] .team-chevron {
  transform: rotate(180deg);
  color: var(--app-primary);
}

.team-fold[open] .team-summary {
  border-bottom: 1px solid color-mix(in srgb, var(--app-primary) 22%, var(--app-border));
  background: color-mix(in srgb, var(--app-primary-soft) 72%, var(--app-surface));
}

.team-fold[open] .team-summary-name,
.team-fold[open] .team-summary-seeding {
  color: var(--app-primary-dark);
}

.team-body {
  display: grid;
  gap: var(--app-space-sm);
  padding: var(--app-space-sm) var(--app-space-md) var(--app-space-md);
}

.team-fold[open] .team-body {
  background: linear-gradient(
    180deg,
    var(--app-primary-soft) 0%,
    color-mix(in srgb, var(--app-primary-soft) 55%, var(--app-surface)) 100%
  );
  border-top: 1px solid color-mix(in srgb, var(--app-primary) 12%, transparent);
  box-shadow: inset 0 1px 0 color-mix(in srgb, var(--app-surface) 65%, transparent);
}

.team-create :deep(.team-create-title) {
  padding: var(--app-space-sm) var(--app-space-md) 0;
}

.team-create :deep(.team-create-body) {
  padding: var(--app-space-sm) var(--app-space-md) var(--app-space-md);
}

.empty {
  padding: var(--app-space-md);
}
</style>