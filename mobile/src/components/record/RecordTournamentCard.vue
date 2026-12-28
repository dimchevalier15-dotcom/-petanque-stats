<template>
  <article class="card app-card" data-cy="record-tournament">
    <button type="button" class="summary" :aria-expanded="open" @click="open = !open">
      <RecordMedal :entry="entry" />
      <span class="identity">
        <strong>{{ entry.name }}</strong>
        <small class="result">{{ resultLabel }}<template v-if="placeDetail"> · {{ placeDetail }}</template></small>
        <small class="meta">
          <span><i class="pi pi-calendar" aria-hidden="true" /> {{ date }}</span>
          <span v-if="partners"><i class="pi pi-users" aria-hidden="true" /> {{ partners }}</span>
        </small>
        <span class="tags">
          <small class="registration" :class="`registration--${entry.registration}`">
            {{ t(`tournaments.registration.${entry.registration}.name`) }}
          </small>
          <small v-if="!entry.participationCounted" class="excluded">{{ t('playerRecord.notPlayed') }}</small>
          <small v-else-if="!entry.countsInStats" class="excluded">{{ t('playerRecord.notCounted') }}</small>
        </span>
      </span>
      <RecordBalance v-bind="balance" />
      <i class="pi" :class="open ? 'pi-chevron-up' : 'pi-chevron-down'" aria-hidden="true" />
    </button>
    <template v-if="open">
      <p v-if="entry.matches.length === 0" class="empty">{{ t('playerRecord.noMatch') }}</p>
      <RecordMatchList v-else :matches="entry.matches" />
      <RouterLink
        v-if="entry.viewerCanOpen"
        class="open-link"
        :to="{ name: 'tournamentDetail', params: { id: entry.tournamentId }, query: { from: 'record' } }"
        data-cy="record-open-tournament"
      >
        {{ t('playerRecord.openTournament') }}
        <i class="pi pi-arrow-right" aria-hidden="true" />
      </RouterLink>
    </template>
  </article>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { useI18n } from "vue-i18n";
import type { PlayerTournamentEntry } from "../../models/PlayerTournamentRecord";
import { formatTournamentPlayerName } from "../../utils/tournamentMatchSideName";
import { matchBalance } from "../../utils/tournamentRecord";
import RecordBalance from "./RecordBalance.vue";
import RecordMatchList from "./RecordMatchList.vue";
import RecordMedal from "./RecordMedal.vue";

const props = defineProps<{ entry: PlayerTournamentEntry }>();

const { t, d } = useI18n();
const open = ref(false);

const balance = computed(() => ({ ...matchBalance(props.entry.matches) }));

const resultLabel = computed(() => {
	const result = props.entry.result;
	if (!result) {
		return t(props.entry.status === "finished" ? "playerRecord.results.none" : "playerRecord.results.ongoing");
	}
	if (result.level === "ranked") {
		return t("playerRecord.results.ranked", { place: result.place });
	}
	if (result.level === "pool") {
		const key = result.poolPlace === 1 ? "poolFirst" : "pool";
		return t(`playerRecord.results.${key}`, { place: result.poolPlace });
	}
	return t(`playerRecord.results.${result.level}`);
});

const placeDetail = computed(() => {
	const place = props.entry.result?.place;
	if (!place) {
		return "";
	}
	const level = props.entry.result?.level;
	const parts: string[] = [];
	if (level === "quarter" || level === "round_of_16") {
		parts.push(t("playerRecord.results.ranked", { place }));
	}
	if (props.entry.teamCount) {
		parts.push(t("playerRecord.outOf", { count: props.entry.teamCount }));
	}
	return parts.join(" ");
});

const date = computed(() => d(new Date(`${props.entry.date}T12:00:00`)));

const partners = computed(() =>
	props.entry.teammates.map(formatTournamentPlayerName).join(", "),
);
</script>

<style scoped>
.card {
  padding: var(--app-space-md);
  display: grid;
  gap: var(--app-space-sm);
}

.summary {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto auto;
  align-items: center;
  gap: var(--app-space-sm);
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.identity {
  display: grid;
  min-width: 0;
}

.identity .result {
  font-weight: 700;
  color: var(--app-text);
}

.meta {
  display: flex;
  flex-wrap: wrap;
  column-gap: 0.6rem;
}

.meta .pi {
  font-size: 0.625rem;
}

.identity strong {
  font-size: 0.875rem;
  overflow-wrap: anywhere;
}

small {
  font-size: 0.6875rem;
  color: var(--app-text-muted);
}

.excluded {
  font-style: italic;
}

.tags {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.35rem;
  margin-top: 0.15rem;
}

.registration {
  padding: 0.05rem 0.4rem;
  border-radius: 999px;
  background: var(--app-surface-muted);
  color: var(--app-text-muted);
  font-size: 0.625rem;
  line-height: 1.4;
}

.registration--official {
  background: var(--app-primary-soft);
  color: var(--app-primary-dark);
}

.open-link {
  justify-self: end;
  display: flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.35rem 0 0.1rem 0.75rem;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--app-primary);
  text-decoration: none;
}

.open-link .pi {
  font-size: 0.65rem;
}

.empty {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--app-text-muted);
}
</style>
