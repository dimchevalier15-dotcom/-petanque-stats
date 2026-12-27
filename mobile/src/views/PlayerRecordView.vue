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
        <label v-if="hasUnrecorded" class="filter-check">
          <input v-model="showUnrecorded" type="checkbox" data-cy="record-show-unrecorded" />
          <span>{{ t('playerRecord.filters.showUnrecorded') }}</span>
        </label>
      </div>

      <section class="tiles" data-cy="record-summary">
        <div v-for="tile in tiles" :key="tile.key" class="tile app-card" :data-cy="`record-${tile.key}`">
          <strong>{{ tile.value }}</strong>
          <span>{{ t(`playerRecord.summary.${tile.key}`) }}</span>
        </div>
      </section>
      <p class="totals">{{ totals }}</p>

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
            <strong>{{ t('playerRecord.balance', { won: side.won, lost: side.lost }) }}</strong>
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
        <RouterLink
          v-for="partner in partners"
          :key="partner.player.id"
          class="line"
          :to="{ name: 'playerRecord', params: { id: partner.player.id } }"
        >
          <span>{{ formatTournamentPlayerName(partner.player) }}</span>
          <strong>{{ partnerFigures(partner) }}</strong>
        </RouterLink>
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
import RecordMatchRow from "../components/record/RecordMatchRow.vue";
import RecordTournamentCard from "../components/record/RecordTournamentCard.vue";
import { useOwnPlayerId } from "../composables/useOwnPlayerId";
import type { PlayerTournamentRecord } from "../models/PlayerTournamentRecord";
import { playersService } from "../services/players";
import { formatTournamentPlayerName } from "../utils/tournamentMatchSideName";
import {
	type FrequentPartner,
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
	}),
);
const hasUnrecorded = computed(() => all.value.some((entry) => entry.registration === "unrecorded"));
// Season and team size choices follow the tournaments the unrecorded filter lets through.
const shown = computed(() =>
	filterEntries(all.value, { season: null, teamSize: null, showUnrecorded: showUnrecorded.value }),
);
const seasons = computed(() => [...new Set(shown.value.map(seasonOf))].sort((a, b) => b - a));
const teamSizes = computed(() =>
	[...new Set(shown.value.flatMap((entry) => (entry.teamSize === null ? [] : [entry.teamSize])))].sort(
		(a, b) => a - b,
	),
);
const summary = computed(() => summarize(entries.value));
const partners = computed(() => frequentPartners(entries.value));

const tiles = computed(() => [
	{ key: "tournaments", value: summary.value.tournaments },
	{ key: "wins", value: summary.value.wins },
	{ key: "podiums", value: summary.value.podiums },
	{ key: "quarters", value: summary.value.quarters },
	{ key: "roundsOf16", value: summary.value.roundsOf16 },
	{ key: "winRate", value: summary.value.winRate === null ? "–" : `${summary.value.winRate} %` },
]);

const totals = computed(() => {
	const { won, lost, pointsFor, pointsAgainst } = summary.value;
	return t("playerRecord.totals", { won, lost, pointsFor, pointsAgainst });
});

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

function partnerFigures(partner: FrequentPartner): string {
	const count = t("playerRecord.partners.tournaments", { count: partner.tournaments });
	return partner.winRate === null ? count : `${count} · ${partner.winRate} %`;
}

async function load(id: number): Promise<void> {
	loading.value = true;
	failed.value = false;
	record.value = null;
	season.value = null;
	teamSize.value = null;
	showUnrecorded.value = false;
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

.filter-check {
  grid-column: 1 / -1;
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.8125rem;
  color: var(--app-text-muted);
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

.tiles {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--app-space-sm);
}

.tile {
  display: grid;
  justify-items: center;
  padding: var(--app-space-sm);
  text-align: center;
}

.tile strong {
  font-size: 1.25rem;
}

.tile span,
.totals,
.muted {
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.totals,
.muted {
  margin: 0;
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
  text-decoration: none;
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
