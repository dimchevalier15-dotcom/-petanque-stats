<template>
  <div class="tournament-search">
    <AutoComplete
      v-model="query"
      :suggestions="suggestions"
      option-label="name"
      :placeholder="placeholder"
      :loading="loading"
      force-selection
      fluid
      :pt="{ input: { autocomplete: 'off' } }"
      @complete="onComplete"
      @item-select="onSelect"
    />
    <p v-if="empty" class="empty-hint">{{ emptyLabel }}</p>
  </div>
</template>

<script setup lang="ts">
import AutoComplete from "primevue/autocomplete";
import { ref } from "vue";
import type { TournamentSearchResponse } from "../../dto/tournament/TournamentSearchResponse";
import { adminTournamentsService } from "../../services/adminTournaments";

withDefaults(
	defineProps<{
		placeholder?: string;
		emptyLabel?: string;
	}>(),
	{
		placeholder: "",
		emptyLabel: "",
	},
);

const emit = defineEmits<{
	select: [tournament: TournamentSearchResponse];
}>();

const query = ref("");
const suggestions = ref<TournamentSearchResponse[]>([]);
const loading = ref(false);
const empty = ref(false);
let searchTimer: number | undefined;

function onComplete(event: { query: string }): void {
	const text = event.query.trim();
	if (searchTimer) {
		window.clearTimeout(searchTimer);
	}
	if (text.length < 2) {
		suggestions.value = [];
		loading.value = false;
		empty.value = false;
		return;
	}
	loading.value = true;
	empty.value = false;
	searchTimer = window.setTimeout(() => {
		void search(text);
	}, 250);
}

async function search(text: string): Promise<void> {
	try {
		const tournaments = await adminTournamentsService.search(text);
		suggestions.value = tournaments;
		empty.value = tournaments.length === 0;
	} catch {
		suggestions.value = [];
		empty.value = false;
	} finally {
		loading.value = false;
	}
}

function onSelect(event: { value: TournamentSearchResponse }): void {
	emit("select", event.value);
	query.value = "";
	suggestions.value = [];
	empty.value = false;
}
</script>

<style scoped>
.tournament-search {
  display: grid;
  gap: var(--app-space-xs);
}

.empty-hint {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--app-text-muted);
}
</style>