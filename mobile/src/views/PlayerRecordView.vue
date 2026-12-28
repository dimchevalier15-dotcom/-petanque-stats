<template>
  <AppPage compact>
    <PageHeader :title="title" :subtitle="subtitle" />

    <p v-if="loading" class="app-section-subtitle">{{ t('playerRecord.loading') }}</p>
    <Message v-else-if="failed" severity="error">{{ t('playerRecord.error') }}</Message>
    <p v-else-if="record && record.tournaments.length === 0" class="app-section-subtitle">
      {{ t('playerRecord.empty') }}
    </p>

    <template v-else-if="record">
      <div class="filters">
        <select v-model="season" class="filter" :aria-label="t('playerRecord.filters.season')">
          <option :value="null">{{ t('playerRecord.filters.allSeasons') }}</option>
          <option v-for="year in seasons" :key="year" :value="year">{{ year }}</option>
        </select>
        <select v-model="teamSize" class="filter" :aria-label="t('playerRecord.filters.teamSize')">
          <option :value="null">{{ t('playerRecord.filters.allSizes') }}</option>
          <option v-for="size in teamSizes" :key="size" :value="size">{{ sizeLabel(size) }}</option>
        </select>
        <div v-if="hasUnrecorded || hasRefused" class="chips">
          <label v-if="hasUnrecorded" class="chip" :class="{ 'chip--on': showUnrecorded }">
            <input v-model="showUnrecorded" type="checkbox" class="chip-input" data-cy="record-show-unrecorded" />
            <i class="pi" :class="showUnrecorded ? 'pi-eye' : 'pi-eye-slash'" aria-hidden="true" />
            <span>{{ t('playerRecord.filters.showUnrecorded') }}</span>
          </label>
          <label v-if="hasRefused" class="chip" :class="{ 'chip--on': showRefused }">
            <input v-model="showRefused" type="checkbox" class="chip-input" data-cy="record-show-refused" />
            <i class="pi" :class="showRefused ? 'pi-eye' : 'pi-eye-slash'" aria-hidden="true" />
            <span>{{ t('playerRecord.filters.showRefused') }}</span>
          </label>
        </div>
      </div>

      <RecordSummaryTiles :summary="summary" />

      <section v-if="duel" class="block app-card">
        <h3 class="block-title">{{ t('playerRecord.headToHead.title') }}</h3>
        <p v-if="duelSides.length === 0" class="muted">{{ t('playerRecord.headToHead.none') }}</p>
        <template v-for="side in duelSides" :key="side.key">
          <button
            type="button"
            class="line"
            :aria-expanded="openSide === side.key"
            @click="openSide = openSide === side.key ? null : side.key"
          >
            <span>{{ t(`playerRecord.headToHead.${side.key}`) }}</span>
            <RecordBalance :won="side.won" :lost="side.lost" />
          </button>
          <ul v-if="openSide === side.key" class="matches">
            <RecordMatchRow
              v-for="shared in side.matches"
              :key="shared.match.id"
              :match="shared.match"
              :tournament-name="shared.tournamentName"
            />
          </ul>
        </template>
      </section>

      <section v-if="partners.length > 0" class="block app-card">
        <h3 class="block-title">{{ t('playerRecord.partners.title') }}</h3>
        <RecordPartnerRow v-for="partner in partners" :key="partner.player.id" :partner="partner" />
      </section>

      <h3 class="block-title">{{ t('playerRecord.history') }}</h3>
      <RecordTournamentCard v-for="entry in entries" :key="`${playerId}-${entry.tournamentId}`" :entry="entry" />
      <p v-if="entries.length === 0" class="muted">{{ t('playerRecord.noTournament') }}</p>
    </template>
  </AppPage>
</template>

<script setup lang="ts">
import Message from "primevue/message";
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useRoute } from "vue-router";
import AppPage from "../components/layout/AppPage.vue";
import PageHeader from "../components/layout/PageHeader.vue";
import RecordBalance from "../components/record/RecordBalance.vue";
import RecordMatchRow from "../components/record/RecordMatchRow.vue";
import RecordPartnerRow from "../components/record/RecordPartnerRow.vue";
import RecordSummaryTiles from "../components/record/RecordSummaryTiles.vue";
import RecordTournamentCard from "../components/record/RecordTournamentCard.vue";
import { useOwnPlayerId } from "../composables/useOwnPlayerId";
import type { PlayerTournamentRecord } from "../models/PlayerTournamentRecord";
import { playersService } from "../services/players";
import {
	filterEntries,
	frequentPartners,
	headToHead,
	seasonOf,
	summarize,
} from "../utils/tournamentRecord";

const { t } = useI18n();
const route = useRoute();
const ownPlayerId = useOwnPlayerId();

const record = ref<PlayerTournamentRecord | null>(null);
const loading = ref(true);
const failed = ref(false);
const season = ref<number | null>(null);
const teamSize = ref<number | null>(null);
const showUnrecorded = ref(false);
const showRefused = ref(false);
const openSide = ref<"against" | "together" | null>(null);

const playerId = computed(() => Number(route.params.id));
const isSelf = computed(() => ownPlayerId.value === playerId.value);

const title = computed(() => {
	if (isSelf.value) {
		return t("playerRecord.mine");
	}
	const player = record.value?.player;
	return player ? `${player.firstName} ${player.lastName}`.trim() || player.nickname : t("playerRecord.title");
});

const subtitle = computed(() => {
	const player = record.value?.player;
	if (!player) {
		return "";
	}
	const nickname = player.nickname.trim() ? `« ${player.nickname.trim()} »` : "";
	return [nickname, player.clubName ?? ""].filter((part) => part !== "").join(" · ");
});

const all = computed(() => record.value?.tournaments ?? []);
const entries = computed(() =>
	filterEntries(all.value, {
		season: season.value,
		teamSize: teamSize.value,
		showUnrecorded: showUnrecorded.value,
		showRefused: showRefused.value,
	}),
);
const hasUnrecorded = computed(() => all.value.some((entry) => entry.registration === "unrecorded"));
const hasRefused = computed(() => all.value.some((entry) => !entry.participationCounted));
// Season and team size choices follow the tournaments the hidden-tournament filters let through.
const shown = computed(() =>
	filterEntries(all.value, {
		season: null,
		teamSize: null,
		showUnrecorded: showUnrecorded.value,
		showRefused: showRefused.value,
	}),
);
const seasons = computed(() => [...new Set(shown.value.map(seasonOf))].sort((a, b) => b - a));
const teamSizes = computed(() =>
	[...new Set(shown.value.flatMap((entry) => (entry.teamSize === null ? [] : [entry.teamSize])))].sort(
		(a, b) => a - b,
	),
);
const summary = computed(() => summarize(entries.value));
const partners = computed(() => frequentPartners(entries.value));

const duel = computed(() =>
	ownPlayerId.value === null || isSelf.value ? null : headToHead(entries.value, ownPlayerId.value),
);

const duelSides = computed(() => {
	if (!duel.value) {
		return [];
	}
	return (["against", "together"] as const)
		.map((key) => ({ key, ...duel.value![key] }))
		.filter((side) => side.matches.length > 0);
});

function sizeLabel(size: number): string {
	return size <= 3 ? t(`playerRecord.sizes.${size}`) : t("playerRecord.sizes.other", { count: size });
}

async function load(id: number): Promise<void> {
	loading.value = true;
	failed.value = false;
	record.value = null;
	season.value = null;
	teamSize.value = null;
	showUnrecorded.value = false;
	showRefused.value = false;
	openSide.value = null;
	try {
		const loaded = await playersService.getTournamentRecord(id);
		if (id === playerId.value) {
			record.value = loaded;
		}
	} catch {
		failed.value = true;
	} finally {
		loading.value = false;
	}
}

watch(
	playerId,
	(id) => {
		if (route.name === "playerRecord") {
			void load(id);
		}
	},
	{ immediate: true },
);
</script>

<style scoped>
.filters {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--app-space-sm);
}

.chips {
  grid-column: 1 / -1;
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.chip {
  position: relative;
  display: flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.3rem 0.7rem;
  border: 1px solid var(--app-border);
  border-radius: 999px;
  font-size: 0.75rem;
  color: var(--app-text-muted);
  cursor: pointer;
}

.chip--on {
  border-color: var(--app-primary);
  background: var(--app-primary-soft);
  color: var(--app-primary-dark);
}

.chip:focus-within {
  outline: 2px solid var(--app-primary);
}

.chip-input {
  position: absolute;
  inset: 0;
  margin: 0;
  opacity: 0;
  cursor: pointer;
}

.filter {
  min-width: 0;
  padding: 0.5rem;
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius);
  background: var(--app-surface);
  color: var(--app-text);
  font: inherit;
}

.muted {
  margin: 0;
  font-size: 0.75rem;
  color: var(--app-text-muted);
  text-align: center;
}

.block {
  display: grid;
  gap: var(--app-space-sm);
  padding: var(--app-space-md);
}

.block-title {
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--app-text-subtle);
}

.line {
  display: flex;
  justify-content: space-between;
  gap: var(--app-space-sm);
  padding: 0.25rem 0;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  font-size: 0.875rem;
  text-align: left;
  cursor: pointer;
}

.matches {
  display: grid;
  gap: 0.35rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
