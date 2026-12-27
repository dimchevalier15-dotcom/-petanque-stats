<template>
  <article class="card app-card" data-cy="record-tournament">
    <button type="button" class="summary" :aria-expanded="open" @click="open = !open">
      <span class="result" :class="resultTone">
        <strong>{{ resultLabel }}</strong>
        <small v-if="placeDetail">{{ placeDetail }}</small>
      </span>
      <span class="identity">
        <strong>{{ entry.name }}</strong>
        <small>{{ subtitle }}</small>
        <span class="tags">
          <small class="registration" :class="`registration--${entry.registration}`">
            {{ t(`tournaments.registration.${entry.registration}.name`) }}
          </small>
          <small v-if="!entry.countsInStats" class="excluded">{{ t('playerRecord.notCounted') }}</small>
        </span>
      </span>
      <span class="balance">{{ t('playerRecord.balance', balance) }}</span>
      <i class="pi" :class="open ? 'pi-chevron-up' : 'pi-chevron-down'" aria-hidden="true" />
    </button>
    <template v-if="open">
      <p v-if="entry.matches.length === 0" class="empty">{{ t('playerRecord.noMatch') }}</p>
      <ul v-else class="matches">
        <RecordMatchRow v-for="match in entry.matches" :key="match.id" :match="match" />
      </ul>
    </template>
  </article>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { useI18n } from "vue-i18n";
import type { PlayerTournamentEntry } from "../../models/PlayerTournamentRecord";
import { formatTournamentPlayerName } from "../../utils/tournamentMatchSideName";
import { matchBalance } from "../../utils/tournamentRecord";
import RecordMatchRow from "./RecordMatchRow.vue";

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

const resultTone = computed(() => {
	const level = props.entry.countsInStats ? props.entry.result?.level : undefined;
	if (level === "winner") {
		return "result--gold";
	}
	if (level === "runner_up") {
		return "result--silver";
	}
	return level === "third" ? "result--bronze" : "";
});

const subtitle = computed(() => {
	const date = d(new Date(`${props.entry.date}T12:00:00`));
	if (props.entry.teammates.length === 0) {
		return date;
	}
	const names = props.entry.teammates.map(formatTournamentPlayerName).join(", ");
	return `${date} · ${t("playerRecord.with", { names })}`;
});
</script>

<style scoped>
.card {
  padding: var(--app-space-md);
  display: grid;
  gap: var(--app-space-sm);
}

.summary {
  display: grid;
  grid-template-columns: 5.5rem 1fr auto auto;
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

.result,
.identity {
  display: grid;
  min-width: 0;
}

.result strong {
  font-size: 0.8125rem;
}

.result--gold strong {
  color: #b7791f;
}

.result--silver strong {
  color: #64748b;
}

.result--bronze strong {
  color: #9a5b34;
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

.balance {
  font-size: 0.75rem;
  font-weight: 700;
  white-space: nowrap;
}

.matches {
  display: grid;
  gap: 0.35rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.empty {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--app-text-muted);
}
</style>
