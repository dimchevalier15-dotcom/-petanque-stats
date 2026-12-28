<template>
  <section v-for="phase in phases" :key="phase.key" class="phase">
    <h4>
      {{ phase.system ? t(`tournaments.formats.${phase.system}.name`) : t("playerRecord.finals") }}
    </h4>
    <ul>
      <RecordMatchRow v-for="match in phase.matches" :key="match.id" :match="match" />
    </ul>
  </section>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import type { PlayerTournamentMatch } from "../../models/PlayerTournamentRecord";
import { groupByPhase } from "../../utils/tournamentRecord";
import RecordMatchRow from "./RecordMatchRow.vue";

const props = defineProps<{ matches: PlayerTournamentMatch[] }>();

const { t } = useI18n();

const phases = computed(() => groupByPhase(props.matches));
</script>

<style scoped>
.phase {
  display: grid;
  gap: 0.35rem;
}

h4 {
  margin: 0;
  padding-bottom: 0.2rem;
  border-bottom: 1px solid var(--app-border);
  font-size: 0.6875rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--app-text-subtle);
}

ul {
  display: grid;
  gap: 0.35rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
