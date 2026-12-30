<template>
  <section class="hero" :class="`hero--${day.state}`" data-cy="player-day-card">
    <div class="top">
      <span class="state">
        <span v-if="day.state === 'in_progress'" class="dot" aria-hidden="true" />
        <i v-else class="pi" :class="stateIcon" aria-hidden="true" />
        {{ t(`playerDay.state.${day.state}`) }}
      </span>
      <span v-if="phaseLabel" class="phase">{{ phaseLabel }}</span>
    </div>

    <div v-if="day.laneNumber !== null" class="lane">
      <span>{{ t('playerDay.lane') }}</span>
      <strong>{{ day.laneNumber }}</strong>
    </div>
    <div v-else class="rest">
      <i class="pi" :class="stateIcon" aria-hidden="true" />
      <p>{{ t(`playerDay.restHint.${day.state}`) }}</p>
    </div>
  </section>

  <section v-if="day.laneNumber !== null" class="versus app-card">
    <div class="side side--mine">
      <span class="side-label">{{ t('playerDay.myTeam') }}</span>
      <span class="name name--me">{{ t('playerDay.me') }}</span>
      <span v-for="partner in day.partners" :key="partner" class="name">{{ partner }}</span>
    </div>

    <div class="middle">
      <span v-if="hasScore" class="score" data-cy="player-day-score">
        <strong>{{ day.scoreFor }}</strong>
        <span aria-hidden="true">–</span>
        <strong>{{ day.scoreAgainst }}</strong>
      </span>
      <span v-else class="vs">{{ t('playerDay.vs') }}</span>
      <span v-if="outcome" class="outcome" :class="`outcome--${outcome}`">
        {{ t(`playerDay.outcome.${outcome}`) }}
      </span>
    </div>

    <div class="side side--theirs">
      <span class="side-label">{{ t('playerDay.opponents') }}</span>
      <span v-for="opponent in day.opponents" :key="opponent" class="name">{{ opponent }}</span>
      <span v-if="day.opponents.length === 0" class="name">–</span>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PlayerTournamentDay } from '../../dto/tournament/PlayerTournamentDayResponse'

const props = defineProps<{ day: PlayerTournamentDay }>()

const { t } = useI18n()

const STATE_ICONS: Record<string, string> = {
  waiting: 'pi-hourglass',
  scheduled: 'pi-clock',
  finished: 'pi-check-circle',
  bye: 'pi-pause-circle',
  exempt: 'pi-star-fill',
}

const stateIcon = computed(() => STATE_ICONS[props.day.state] ?? 'pi-flag')

const phaseLabel = computed(() => {
  if (props.day.playoffRound) return t(`tournaments.matches.rounds.${props.day.playoffRound}`)
  if (props.day.dayNumber !== null) return t('tournaments.matches.day', { number: props.day.dayNumber })
  return ''
})

const hasScore = computed(() => props.day.scoreFor !== null && props.day.scoreAgainst !== null)

const outcome = computed(() => {
  const { state, scoreFor, scoreAgainst } = props.day
  if (state !== 'finished' || scoreFor === null || scoreAgainst === null || scoreFor === scoreAgainst) return null
  return scoreFor > scoreAgainst ? 'won' : 'lost'
})
</script>

<style scoped>
.hero {
  display: grid;
  gap: var(--app-space-md);
  padding: var(--app-space-lg);
  border-radius: var(--app-radius-lg);
  background: linear-gradient(160deg, var(--app-primary), var(--app-primary-dark));
  color: var(--app-on-primary);
  box-shadow: var(--app-shadow-md);
}

.top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--app-space-sm);
}

.state {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.3rem 0.7rem;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.2);
  font-size: 0.75rem;
  font-weight: 700;
}

.hero--in_progress .state {
  background: #dc2626;
  color: #fff;
}

.dot {
  width: 0.5rem;
  height: 0.5rem;
  border-radius: 50%;
  background: currentColor;
  animation: blink 1.4s ease-in-out infinite;
}

@keyframes blink {
  50% {
    opacity: 0.25;
  }
}

.phase {
  font-size: 0.8125rem;
  font-weight: 600;
  opacity: 0.9;
}

.lane {
  display: grid;
  justify-items: center;
  padding-bottom: var(--app-space-sm);
}

.lane span {
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.12em;
  opacity: 0.85;
}

.lane strong {
  font-size: 5rem;
  font-weight: 800;
  line-height: 1;
  font-variant-numeric: tabular-nums;
}

.rest {
  display: grid;
  justify-items: center;
  gap: var(--app-space-sm);
  padding: var(--app-space-sm) 0;
  text-align: center;
}

.rest .pi {
  font-size: 2.5rem;
}

.rest p {
  margin: 0;
  max-width: 22rem;
  font-weight: 600;
}

.versus {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  align-items: center;
  gap: var(--app-space-sm);
  padding: var(--app-space-lg) var(--app-space-md);
}

.side {
  display: grid;
  gap: 0.3rem;
  min-width: 0;
}

.side--theirs {
  text-align: right;
}

.side-label {
  font-size: 0.6875rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--app-text-subtle);
}

.name {
  font-size: 0.875rem;
  font-weight: 700;
  line-height: 1.25;
  overflow-wrap: anywhere;
}

.name--me {
  color: var(--app-primary);
}

.middle {
  display: grid;
  justify-items: center;
  gap: 0.4rem;
}

.score {
  display: flex;
  align-items: baseline;
  gap: 0.35rem;
  white-space: nowrap;
}

.score strong {
  font-size: 2rem;
  font-weight: 800;
  line-height: 1;
  font-variant-numeric: tabular-nums;
}

.vs {
  display: grid;
  place-items: center;
  width: 2.5rem;
  height: 2.5rem;
  border: 2px solid var(--app-border-strong);
  border-radius: 50%;
  font-size: 0.75rem;
  font-weight: 800;
  color: var(--app-text-muted);
}

.outcome {
  padding: 0.1rem 0.6rem;
  border-radius: 999px;
  font-size: 0.6875rem;
  font-weight: 800;
}

.outcome--won {
  background: var(--app-success-badge-bg);
  color: var(--app-success-text);
}

.outcome--lost {
  background: var(--app-danger-bg);
  color: var(--app-danger-text);
}
</style>
