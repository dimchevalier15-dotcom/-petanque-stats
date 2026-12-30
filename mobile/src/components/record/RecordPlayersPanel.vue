<template>
  <div v-if="loading" class="skeletons" role="status" :aria-label="t('playerRecord.players.loading')">
    <Skeleton v-for="index in 4" :key="index" height="4.25rem" border-radius="var(--app-radius)" />
  </div>
  <Message v-else-if="failed" severity="error">{{ t('playerRecord.players.error') }}</Message>
  <template v-else-if="interactions">
    <section class="block app-card">
      <h3 class="block-title">{{ t('playerRecord.players.rivals') }}</h3>
      <p v-if="!interactions.nemesis && !interactions.victim" class="muted">{{ t('playerRecord.players.noRival') }}</p>
      <RecordInteractionRow
        v-if="interactions.nemesis"
        :player="interactions.nemesis.player"
        :won="interactions.nemesis.won"
        :lost="interactions.nemesis.lost"
        :hint="t('playerRecord.players.nemesis')"
      />
      <RecordInteractionRow
        v-if="interactions.victim"
        :player="interactions.victim.player"
        :won="interactions.victim.won"
        :lost="interactions.victim.lost"
        :hint="t('playerRecord.players.victim')"
      />
    </section>

    <section class="block app-card">
      <h3 class="block-title">{{ t('playerRecord.players.bestPartners') }}</h3>
      <p v-if="!hasBestPartner" class="muted">{{ t('playerRecord.players.noBestPartner') }}</p>
      <RecordInteractionRow
        v-if="interactions.bestDoublette"
        :player="interactions.bestDoublette.player"
        :won="interactions.bestDoublette.won"
        :lost="interactions.bestDoublette.lost"
        :win-rate="interactions.bestDoublette.winRate"
        :hint="t('playerRecord.players.bestDoublette')"
      />
      <RecordInteractionRow
        v-if="interactions.bestTriplette"
        :player="interactions.bestTriplette.player"
        :won="interactions.bestTriplette.won"
        :lost="interactions.bestTriplette.lost"
        :win-rate="interactions.bestTriplette.winRate"
        :hint="t('playerRecord.players.bestTriplette')"
      />
      <RecordInteractionRow
        v-if="interactions.bestWinRate"
        :player="interactions.bestWinRate.player"
        :won="interactions.bestWinRate.won"
        :lost="interactions.bestWinRate.lost"
        :win-rate="interactions.bestWinRate.winRate"
        :hint="t('playerRecord.players.bestWinRate')"
      />
    </section>

    <section v-if="partners.length > 0" class="block app-card">
      <h3 class="block-title">{{ t('playerRecord.partners.title') }}</h3>
      <RecordPartnerRow v-for="partner in partners" :key="partner.player.id" :partner="partner" />
    </section>
  </template>
</template>

<script setup lang="ts">
import Message from "primevue/message";
import Skeleton from "primevue/skeleton";
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import type { PlayerTournamentInteractions } from "../../models/PlayerTournamentInteractions";
import type { FrequentPartner } from "../../utils/tournamentRecord";
import RecordInteractionRow from "./RecordInteractionRow.vue";
import RecordPartnerRow from "./RecordPartnerRow.vue";

const props = defineProps<{
	loading: boolean;
	failed: boolean;
	interactions: PlayerTournamentInteractions | null;
}>();

const { t } = useI18n();

const hasBestPartner = computed(() => {
	const data = props.interactions;
	return Boolean(data?.bestDoublette || data?.bestTriplette || data?.bestWinRate);
});

const partners = computed<FrequentPartner[]>(() =>
	(props.interactions?.frequentPartners ?? []).map((partner) => ({
		player: partner.player,
		record: {
			won: partner.won,
			lost: partner.lost,
			tournaments: partner.tournaments,
			wins: partner.wins,
			podiums: partner.podiums,
			quarters: partner.quarters,
			roundsOf16: partner.roundsOf16,
			winRate: null,
		},
	})),
);
</script>

<style scoped>
.skeletons {
  display: grid;
  gap: var(--app-space-sm);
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

.muted {
  margin: 0;
  font-size: 0.75rem;
  color: var(--app-text-muted);
  text-align: center;
}
</style>
