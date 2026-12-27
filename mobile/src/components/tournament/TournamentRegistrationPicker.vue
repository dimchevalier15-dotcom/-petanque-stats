<template>
  <div class="picker" role="radiogroup" :aria-label="t('tournaments.registration.label')">
    <span class="picker-label">{{ t('tournaments.registration.label') }}</span>
    <div class="options">
      <button
        v-for="option in TOURNAMENT_REGISTRATIONS"
        :key="option"
        type="button"
        role="radio"
        class="option"
        :class="[`option--${option}`, { 'option--selected': model === option }]"
        :aria-checked="model === option"
        :data-cy="`tournament-registration-${option}`"
        @click="model = option"
      >
        <i class="pi" :class="ICONS[option]" aria-hidden="true" />
        <strong>{{ t(`tournaments.registration.${option}.name`) }}</strong>
        <small>{{ t(`tournaments.registration.${option}.hint`) }}</small>
      </button>
    </div>
  </div>
</template>

<script setup lang="ts">
import { useI18n } from "vue-i18n";
import {
	TOURNAMENT_REGISTRATIONS,
	type TournamentRegistration,
} from "../../models/TournamentRegistration";

const ICONS: Record<TournamentRegistration, string> = {
	unrecorded: "pi-eye-slash",
	unofficial: "pi-users",
	official: "pi-verified",
};

const model = defineModel<TournamentRegistration>({ required: true });

const { t } = useI18n();
</script>

<style scoped>
.picker {
  display: grid;
  gap: 0.4rem;
}

.picker-label {
  font-size: 0.875rem;
  font-weight: 600;
}

.options {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 0.4rem;
}

.option {
  display: grid;
  justify-items: center;
  gap: 0.25rem;
  min-width: 0;
  padding: 0.65rem 0.35rem;
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius);
  background: var(--app-surface);
  color: var(--app-text-muted);
  font: inherit;
  text-align: center;
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s, color 0.15s;
}

.option .pi {
  font-size: 1.15rem;
}

.option strong {
  font-size: 0.75rem;
  line-height: 1.2;
  color: var(--app-text);
}

.option small {
  font-size: 0.625rem;
  line-height: 1.25;
}

.option--selected {
  border-color: var(--app-primary);
  background: var(--app-primary-soft);
  color: var(--app-primary-dark);
  box-shadow: inset 0 0 0 1px var(--app-primary);
}

.option--selected strong {
  color: var(--app-primary-dark);
}

.option:focus-visible {
  outline: 2px solid var(--app-primary);
  outline-offset: 1px;
}
</style>
