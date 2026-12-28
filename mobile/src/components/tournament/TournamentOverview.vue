<template>
  <section class="overview app-card">
    <p class="format">{{ formatName }}</p>
    <p v-if="countryName" class="text">{{ countryName }}</p>
    <p v-for="stage in stages ?? []" :key="stage.id" class="text">
      {{ t('tournaments.createFlow.stageChoice', { number: stage.position }) }} :
      {{ stageName(stage.system) }}
    </p>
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
	stages?: { id: number; position: number; system: string }[];
	countryName?: string | null;
}>();

const { t, te } = useI18n();
const formatKey = computed(() => `tournaments.formats.${props.format}.name`);
const formatName = computed(() =>
	te(formatKey.value) ? t(formatKey.value) : props.format,
);

function stageName(system: string): string {
	const key = `tournaments.formats.${system}.name`;
	return te(key) ? t(key) : system;
}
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
</style>
