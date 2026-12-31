<template>
  <div ref="root" class="tournament-player-add">
    <div data-cy="tournament-player-search">
    <PlayerSearchSelect
      :model-value="null"
      :placeholder="placeholder"
      :disabled-player-ids="excludeIds"
      clear-on-select
      @update:model-value="onExistingSelected"
    />
    </div>
    <p v-if="duplicateName" class="duplicate" role="alert">
      {{ t('teamEntry.alreadyTaken', { name: duplicateName }) }}
    </p>

    <Button
      type="button"
      text
      size="small"
      class="create-toggle"
      :icon="showCreate ? 'pi pi-chevron-up' : 'pi pi-user-plus'"
      :label="t('coach.addPlayer.createTitle')"
      :aria-expanded="showCreate"
      data-cy="tournament-player-create-toggle"
      @click="showCreate = !showCreate"
    />

    <section v-if="showCreate" class="create-block" data-cy="tournament-player-create" data-enter-creates-player>
      <label class="app-field">
        <span>{{ t('players.fields.firstName') }}</span>
        <div data-cy="tournament-player-create-first">
          <InputText v-model="firstName" fluid :disabled="busy" @keydown.enter.prevent.stop="createAndSelect" />
        </div>
      </label>
      <label class="app-field">
        <span>{{ t('players.fields.lastName') }}</span>
        <div data-cy="tournament-player-create-last">
          <InputText v-model="lastName" fluid :disabled="busy" @keydown.enter.prevent.stop="createAndSelect" />
        </div>
      </label>
      <Button
        type="button"
        size="small"
        icon="pi pi-user-plus"
        :label="t('tournaments.admin.createPlayer')"
        :loading="busy"
        :disabled="!canCreate"
        class="create-btn"
        @click="createAndSelect"
      />
    </section>
  </div>
</template>

<script setup lang="ts">
import Button from "primevue/button";
import InputText from "primevue/inputtext";
import { computed, nextTick, ref } from "vue";
import { useI18n } from "vue-i18n";
import PlayerSearchSelect from "../players/PlayerSearchSelect.vue";
import type { Player } from "../../models/Player";
import { playersService } from "../../services/players";

const props = withDefaults(
	defineProps<{
		placeholder?: string;
		disabled?: boolean;
		excludeIds?: number[];
	}>(),
	{
		placeholder: "",
		disabled: false,
		excludeIds: () => [],
	},
);

const emit = defineEmits<{
	select: [player: Player];
	error: [error: unknown];
}>();

const { t } = useI18n();
const firstName = ref("");
const lastName = ref("");
const busy = ref(false);
const root = ref<HTMLElement | null>(null);
const showCreate = ref(false);
const duplicateName = ref("");

const canCreate = computed(
	() =>
		!props.disabled &&
		!busy.value &&
		firstName.value.trim() !== "" &&
		lastName.value.trim() !== "",
);

function onExistingSelected(player: Player | null): void {
	if (!player || props.disabled) {
		return;
	}
	if (props.excludeIds.includes(player.id)) {
		duplicateName.value = `${player.firstName} ${player.lastName}`;
		return;
	}
	duplicateName.value = "";
	emit("select", player);
	focusSearch();
}

// Ready for the next player.
function focusSearch(): void {
	void nextTick(() => root.value?.querySelector<HTMLInputElement>("input[role=combobox]")?.focus());
}

async function createAndSelect(): Promise<void> {
	if (!canCreate.value) {
		return;
	}
	busy.value = true;
	try {
		const player = await playersService.create({
			firstName: firstName.value.trim(),
			lastName: lastName.value.trim(),
		});
		if (props.excludeIds.includes(player.id)) {
			return;
		}
		firstName.value = "";
		lastName.value = "";
		showCreate.value = false;
		duplicateName.value = "";
		emit("select", player);
		focusSearch();
	} catch (error) {
		emit("error", error);
	} finally {
		busy.value = false;
	}
}
</script>

<style scoped>
.tournament-player-add {
  display: grid;
  gap: var(--app-space-sm);
}

.duplicate {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--app-text-muted);
}

.create-toggle {
  justify-self: start;
}

.create-block {
  display: grid;
  gap: var(--app-space-sm);
}

.create-btn {
  justify-self: start;
}
</style>
