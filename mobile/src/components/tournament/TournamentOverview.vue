<template>
  <section class="overview app-card">
    <p class="format">{{ formatName }}</p>
    <p v-if="slovakSummary" class="text">{{ slovakSummary }}</p>
    <p v-if="meleeSummary" class="text">{{ meleeSummary }}</p>
    <p v-if="description" class="text">{{ description }}</p>
    <div v-if="rules" class="rules-block">
      <h2>{{ t('tournaments.createFlow.rulesLabel') }}</h2>
      <p class="rules">{{ rules }}</p>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";

const props = defineProps<{
	format: string;
	description: string | null;
	rules: string | null;
	slovakGroupCount?: number | null;
	slovakTeamsPerGroup?: number | null;
	slovakQualifiersPerGroup?: number | null;
	slovakDistribution?: string | null;
	meleeRounds?: number | null;
	playersPerTeam?: number | null;
}>();

const { t, te } = useI18n();
const formatKey = computed(() => `tournaments.formats.${props.format}.name`);
const formatName = computed(() =>
	te(formatKey.value) ? t(formatKey.value) : props.format,
);
const slovakSummary = computed(() => {
	if (
		props.format !== "slovak_masters" ||
		props.slovakGroupCount == null ||
		props.slovakTeamsPerGroup == null ||
		props.slovakQualifiersPerGroup == null
	) {
		return "";
	}
	const distribution =
		props.slovakDistribution === "random"
			? t("tournaments.fields.randomDraw")
			: t("tournaments.fields.fixedSeeding");
	return t("tournaments.overview.slovak", {
		groups: props.slovakGroupCount,
		teams: props.slovakTeamsPerGroup,
		qualifiers: props.slovakQualifiersPerGroup,
		distribution,
	});
});
const meleeSummary = computed(() => {
	if (props.format !== "super_melee" || props.meleeRounds == null || props.playersPerTeam == null) {
		return "";
	}
	const composition =
		props.playersPerTeam === 3
			? t("tournaments.createFlow.triplette")
			: t("tournaments.createFlow.doublette");
	return t("tournaments.overview.melee", {
		composition,
		rounds: props.meleeRounds,
	});
});
</script>

<style scoped>
.overview {
  display: grid;
  gap: var(--app-space-sm);
  padding: var(--app-space-md);
}

.format,
.text,
.rules {
  margin: 0;
}

.format {
  font-weight: 700;
}

h2 {
  margin: 0 0 0.25rem;
  font-size: 0.95rem;
}

.text,
.rules {
  white-space: pre-wrap;
  line-height: 1.45;
}
</style>
