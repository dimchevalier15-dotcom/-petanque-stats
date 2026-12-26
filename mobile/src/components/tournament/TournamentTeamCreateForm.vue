<template>
  <div class="team-create-body">
    <p v-if="title" class="team-create-title">{{ title }}</p>
    <div class="team-identity">
      <label class="app-field team-name-field" data-cy="tournament-team-name-field">
        <span>{{ t('tournaments.fields.teamName') }}</span>
        <InputText v-model="teamName" :placeholder="namePlaceholder" fluid />
      </label>
      <label
        v-if="showSeeding || title"
        class="app-field team-seeding-field"
        data-cy="tournament-team-seeding-field"
      >
        <span>{{ t('tournaments.fields.seeding') }}</span>
        <InputText
          v-model.number="seeding"
          type="number"
          min="0"
          max="1000000"
          :disabled="seedingLocked"
        />
      </label>
    </div>
    <TournamentPlayerAdd
      :key="playerAddKey"
      :placeholder="t('tournaments.admin.players')"
      :exclude-ids="excludeIds"
      @select="pushPlayer"
      @error="(error) => emit('error', error)"
    />
    <div v-for="player in selectedPlayers" :key="player.id" class="chip">
      <span>{{ playerLabel(player) }}</span>
      <Button
        type="button"
        icon="pi pi-times"
        text
        rounded
        :aria-label="t('tournaments.actions.remove')"
        @click="removePlayer(player.id)"
      />
    </div>
    <p v-if="showSeeding" class="hint">{{ t('tournaments.fields.seedingHint') }}</p>
    <p class="hint">{{ teamSizeHint }}</p>
    <div class="team-create-actions">
      <Button
        v-if="showCancel"
        type="button"
        text
        :label="t('tournaments.actions.cancel')"
        @click="reset(); emit('cancel')"
      />
      <Button
        type="button"
        :label="submitLabel ?? t('tournaments.actions.add')"
        :disabled="!canSubmit"
        :loading="loading"
        data-cy="tournament-team-submit"
        @click="submit"
      />
    </div>
  </div>
</template>

<script setup lang="ts">
import Button from "primevue/button";
import InputText from "primevue/inputtext";
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import type { Player } from "../../models/Player";
import {
	canCommitTeamDraft,
	teamNamePlaceholderFromPlayers,
} from "../../utils/tournamentTeamDraft";
import TournamentPlayerAdd from "./TournamentPlayerAdd.vue";

const props = withDefaults(
	defineProps<{
		minPlayersPerTeam: number;
		maxPlayersPerTeam: number;
		excludeIds: number[];
		title?: string;
		submitLabel?: string;
		showCancel?: boolean;
		loading?: boolean;
		resetKey?: number;
		initialDraft?: { name: string; players: Player[]; seeding?: number | null } | null;
		showSeeding?: boolean;
		seedingLocked?: boolean;
	}>(),
	{
		showCancel: false,
		loading: false,
		initialDraft: null,
		showSeeding: false,
		seedingLocked: false,
	},
);

const emit = defineEmits<{
	submit: [payload: { name: string; players: Player[]; seeding: number | null }];
	cancel: [];
	error: [error: unknown];
}>();

const { t } = useI18n();
const teamName = ref("");
const seeding = ref<number | null>(null);
const selectedPlayers = ref<Player[]>([]);
const playerAddKey = ref(0);

const namePlaceholder = computed(() =>
	teamNamePlaceholderFromPlayers(selectedPlayers.value),
);
const canSubmit = computed(() =>
	canCommitTeamDraft(
		teamName.value,
		selectedPlayers.value.length,
		props.maxPlayersPerTeam,
	),
);
const teamSizeHint = computed(() =>
	t("tournaments.admin.teamSizeHint", {
		min: props.minPlayersPerTeam,
		max: props.maxPlayersPerTeam,
	}),
);
const excludeIds = computed(() => [
	...props.excludeIds,
	...selectedPlayers.value.map((player) => player.id),
]);

watch(
	() => props.resetKey,
	() => {
		if (props.initialDraft) {
			teamName.value = props.initialDraft.name;
			selectedPlayers.value = [...props.initialDraft.players];
			seeding.value = props.initialDraft.seeding ?? null;
		} else {
			teamName.value = "";
			selectedPlayers.value = [];
			seeding.value = null;
		}
		playerAddKey.value += 1;
	},
);

watch(
	() => props.initialDraft,
	(draft) => {
		if (draft) {
			teamName.value = draft.name;
			selectedPlayers.value = [...draft.players];
			seeding.value = draft.seeding ?? null;
		}
	},
	{ immediate: true },
);

function playerLabel(player: Player): string {
	return `${player.firstName} ${player.lastName}`;
}

function pushPlayer(player: Player): void {
	if (
		selectedPlayers.value.some((item) => item.id === player.id) ||
		props.excludeIds.includes(player.id)
	) {
		return;
	}
	selectedPlayers.value.push(player);
}

function removePlayer(playerId: number): void {
	selectedPlayers.value = selectedPlayers.value.filter(
		(player) => player.id !== playerId,
	);
}

function reset(): void {
	teamName.value = "";
	selectedPlayers.value = [];
	seeding.value = null;
	playerAddKey.value += 1;
}

function submit(): void {
	if (!canSubmit.value) {
		return;
	}
	const weight = seeding.value;
	emit("submit", {
		name: teamName.value.trim(),
		players: [...selectedPlayers.value],
		seeding: props.showSeeding && typeof weight === "number" && Number.isInteger(weight) ? weight : null,
	});
	reset();
}
</script>

<style scoped>
.team-create-body {
  display: grid;
  gap: var(--app-space-sm);
}

.team-create-title {
  margin: 0;
  font-weight: 700;
}

.team-identity {
  display: flex;
  align-items: flex-end;
  gap: var(--app-space-sm);
}

.team-name-field {
  flex: 1;
  min-width: 0;
}

.team-seeding-field {
  flex: 0 0 5rem;
  width: 5rem;
}

.team-seeding-field > span {
  white-space: nowrap;
}

.team-seeding-field :deep(input.p-inputtext) {
  width: 100%;
  text-align: center;
  padding-inline: 0.35rem;
}

.chip {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--app-space-sm);
  min-height: var(--app-touch-min);
  padding: 0 0.25rem 0 0.75rem;
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius-sm);
  background: var(--app-surface-muted);
}

.hint {
  margin: 0;
  color: var(--app-text-muted);
  font-size: 0.8125rem;
  line-height: 1.45;
}

.team-create-actions {
  display: flex;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: var(--app-space-sm);
}
</style>