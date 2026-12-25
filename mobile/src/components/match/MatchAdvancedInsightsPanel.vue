<template>
  <section class="tactical-insights">
    <header class="tactical-header">
      <h2>{{ t('summary.insights.title') }}</h2>
      <p class="tactical-subtitle">{{ t('summary.insights.subtitle') }}</p>
    </header>

    <!-- Marking balls — primary metric -->
    <article class="tactical-block tactical-block--hero">
      <h3>{{ t('summary.insights.marking.title') }}</h3>
      <p class="tactical-hint">{{ t('summary.insights.marking.hint') }}</p>
      <div class="marking-grid">
        <div v-for="team in teams" :key="team" class="marking-team" :class="`marking-team--${team.toLowerCase()}`">
          <span class="marking-team-label">{{ labelForTeam(team) }}</span>
          <p v-if="!hasMarkingStats(team)" class="tactical-metric-empty">
            {{ t('summary.insights.marking.empty') }}
          </p>
          <div v-else class="marking-rows">
            <div v-for="shot in shotTypes" :key="`${team}-${shot}`" class="marking-row">
              <div class="marking-row-head">
                <span>{{ t(`summary.insights.marking.${shot}`) }}</span>
                <strong>{{ markingLabel(team, shot) }}</strong>
              </div>
              <div class="marking-bar" aria-hidden="true">
                <div
                  class="marking-bar-fill"
                  :style="{ width: `${markingRate(team, shot)}%` }"
                />
              </div>
            </div>
          </div>
        </div>
      </div>
    </article>

    <!-- Rajout balls -->
    <article class="tactical-block">
      <h3>{{ t('summary.insights.rajout.title') }}</h3>
      <p class="tactical-hint">{{ t('summary.insights.rajout.hint') }}</p>
      <div class="marking-grid">
        <div v-for="team in teams" :key="`rajout-${team}`" class="marking-team" :class="`marking-team--${team.toLowerCase()}`">
          <span class="marking-team-label">{{ labelForTeam(team) }}</span>
          <p v-if="!hasRajoutStats(team)" class="tactical-metric-empty">
            {{ t('summary.insights.rajout.empty') }}
          </p>
          <div v-else class="marking-rows">
            <div v-for="shot in shotTypes" :key="`${team}-rajout-${shot}`" class="marking-row">
              <div class="marking-row-head">
                <span>{{ t(`summary.insights.rajout.${shot}`) }}</span>
                <strong>{{ rajoutLabel(team, shot) }}</strong>
              </div>
              <div class="marking-bar" aria-hidden="true">
                <div
                  class="marking-bar-fill marking-bar-fill--rajout"
                  :style="{ width: `${rajoutRate(team, shot)}%` }"
                />
              </div>
            </div>
          </div>
        </div>
      </div>
    </article>

    <!-- Held end errors (-2 when opponent is out) -->
    <article class="tactical-block">
      <h3>{{ t('summary.insights.heldEndError.title') }}</h3>
      <p class="tactical-hint">{{ t('summary.insights.heldEndError.hint') }}</p>
      <div class="marking-grid">
        <div
          v-for="team in teams"
          :key="`held-end-${team}`"
          class="marking-team"
          :class="`marking-team--${team.toLowerCase()}`"
        >
          <span class="marking-team-label">{{ labelForTeam(team) }}</span>
          <div class="marking-rows">
            <div class="marking-row">
              <div class="marking-row-head">
                <span>{{ t('summary.insights.heldEndError.label') }}</span>
                <strong>{{ heldEndErrorLabel(team) }}</strong>
              </div>
              <div class="marking-bar marking-bar--error" aria-hidden="true">
                <div
                  class="marking-bar-fill marking-bar-fill--error"
                  :style="{ width: `${heldEndErrorRate(team)}%` }"
                />
              </div>
            </div>
          </div>
        </div>
      </div>
    </article>

    <!-- End sequence dominance -->
    <article class="tactical-block">
      <h3>{{ t('summary.insights.endSequenceDominance.title') }}</h3>
      <p class="tactical-hint">{{ t('summary.insights.endSequenceDominance.hint') }}</p>
      <div class="compare-grid">
        <div
          v-for="team in teams"
          :key="`end-seq-${team}`"
          class="compare-card compare-card--stacked"
          :class="`compare-card--${team.toLowerCase()}`"
        >
          <span class="compare-label">{{ labelForTeam(team) }}</span>
          <p v-if="!hasEndSequenceDominance(team)" class="tactical-metric-empty">
            {{ t('summary.insights.endSequenceDominance.empty') }}
          </p>
          <template v-else>
            <div class="dominance-bar-block">
              <div class="dominance-bar-label">{{ endSequenceDominanceEndsLegend(team) }}</div>
              <div class="marking-bar marking-bar--dominance" aria-hidden="true">
                <div
                  class="marking-bar-fill"
                  :style="{ width: `${endSequenceDominanceEndsFill(team)}%` }"
                />
              </div>
            </div>
            <div class="dominance-bar-block">
              <div class="dominance-bar-label">{{ endSequenceDominancePointsLegend(team) }}</div>
              <div class="marking-bar marking-bar--dominance" aria-hidden="true">
                <div
                  class="marking-bar-fill marking-bar-fill--dominance-points"
                  :style="{ width: `${endSequenceDominancePointsFill(team)}%` }"
                />
              </div>
            </div>
          </template>
        </div>
      </div>
    </article>

    <!-- Ends won when team opened (played first) -->
    <article class="tactical-block">
      <h3>{{ t('summary.insights.point.title') }}</h3>
      <p class="tactical-hint">{{ t('summary.insights.point.hint') }}</p>
      <div class="compare-grid">
        <div
          v-for="team in teams"
          :key="`point-${team}`"
          class="compare-card compare-card--stacked"
          :class="`compare-card--${team.toLowerCase()}`"
        >
          <span class="compare-label">{{ labelForTeam(team) }}</span>
          <p v-if="!hasPointDominance(team)" class="tactical-metric-empty">
            {{ t('summary.insights.point.empty') }}
          </p>
          <template v-else>
            <div class="dominance-bar-block">
              <div class="dominance-bar-label">
                <span>{{ pointDominanceWonLegend(team) }}</span>
                <span class="dominance-bar-rate">{{ formatPointBarRate(pointDominanceWonFill(team)) }}</span>
              </div>
              <div class="marking-bar marking-bar--dominance" aria-hidden="true">
                <div
                  class="marking-bar-fill"
                  :style="{ width: `${pointDominanceWonFill(team)}%` }"
                />
              </div>
            </div>
            <div class="dominance-bar-block">
              <div class="dominance-bar-label">
                <span>{{ pointDominanceWellStartedLegend(team) }}</span>
                <span class="dominance-bar-rate">{{
                  formatPointBarRate(pointDominanceWellStartedFill(team))
                }}</span>
              </div>
              <div class="marking-bar marking-bar--dominance" aria-hidden="true">
                <div
                  class="marking-bar-fill marking-bar-fill--dominance-points"
                  :style="{ width: `${pointDominanceWellStartedFill(team)}%` }"
                />
              </div>
            </div>
          </template>
        </div>
      </div>
    </article>

    <!-- Distance dominance -->
    <article v-if="hasDistanceSection" class="tactical-block">
      <h3>{{ t('summary.insights.distance.title') }}</h3>
      <p v-if="insights.distanceOutlook?.singleDominantTeam" class="distance-single">
        {{
          t('summary.insights.distance.monopoly', {
            team: labelForTeam(insights.distanceOutlook.singleDominantTeam),
          })
        }}
      </p>
      <ul v-else-if="competitiveBuckets.length > 0" class="distance-list">
        <li v-for="row in competitiveBuckets" :key="row.bucket">
          <span class="distance-bucket">{{ bucketLabel(row.bucket) }}</span>
          <span class="distance-winner">{{ labelForTeam(row.dominantTeam!) }}</span>
        </li>
      </ul>
      <p v-else class="tactical-hint">{{ t('summary.insights.distance.none') }}</p>
    </article>

    <p v-if="insights.coverage" class="tactical-footnote">
      {{
        t('summary.insights.coverage', {
          rate: Math.round(insights.coverage.distanceSampleRate * 100),
          ends: insights.coverage.endsAnalyzed,
        })
      }}
    </p>
  </section>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MatchContext } from '../../models/MatchContext'
import type { MatchInsights } from '../../models/MatchInsights'
import type { TeamSide } from '../../models/MatchPlay'
import { useMatchTeamLabels } from '../../composables/useMatchTeamLabels'
import { formatPluralMessage } from '../../utils/i18nPlural'

const props = defineProps<{
  insights: MatchInsights
  context?: MatchContext | null
}>()

const { t, locale } = useI18n()
const { labelForTeam } = useMatchTeamLabels(computed(() => props.context ?? null), t)

const teams: TeamSide[] = ['A', 'B']
const shotTypes = ['point', 'tir'] as const

function markingTeam(team: TeamSide) {
  return team === 'A' ? props.insights.markingTeamA : props.insights.markingTeamB
}

function hasMarkingStats(team: TeamSide): boolean {
  const data = markingTeam(team)
  if (!data) return false
  return data.point.attempts + data.tir.attempts > 0
}

function hasRajoutStats(team: TeamSide): boolean {
  const data = rajoutTeam(team)
  if (!data) return false
  return data.point.attempts + data.tir.attempts > 0
}

const competitiveBuckets = computed(
  () => props.insights.distanceOutlook?.competitiveBuckets ?? [],
)

const hasDistanceSection = computed(() => {
  const outlook = props.insights.distanceOutlook
  if (!outlook) return false
  return outlook.singleDominantTeam !== null || outlook.competitiveBuckets.length > 0
})

function rajoutTeam(team: TeamSide) {
  return team === 'A' ? props.insights.rajoutTeamA : props.insights.rajoutTeamB
}

function heldEndErrorTeam(team: TeamSide) {
  return team === 'A' ? props.insights.heldEndErrorTeamA : props.insights.heldEndErrorTeamB
}

function pointDominance(team: TeamSide) {
  return team === 'A' ? props.insights.pointDominanceTeamA : props.insights.pointDominanceTeamB
}

function hasPointDominance(team: TeamSide): boolean {
  return (pointDominance(team)?.endsOpened ?? 0) > 0
}

function endSequenceDominance(team: TeamSide) {
  return team === 'A' ? props.insights.endSequenceDominanceTeamA : props.insights.endSequenceDominanceTeamB
}

function hasEndSequenceDominance(team: TeamSide): boolean {
  return (endSequenceDominance(team)?.endsDominated ?? 0) > 0
}

function markingRate(team: TeamSide, shot: 'point' | 'tir'): number {
  const data = markingTeam(team)?.[shot]
  return data?.rate ?? 0
}

function markingLabel(team: TeamSide, shot: 'point' | 'tir'): string {
  const data = markingTeam(team)?.[shot]
  if (!data || data.attempts === 0) {
    return t('summary.insights.marking.noData')
  }
  if (data.rate === null) {
    return `${data.made}/${data.attempts}`
  }
  return t('summary.insights.marking.rate', {
    rate: data.rate,
    made: data.made,
    total: data.attempts,
  })
}

function rajoutRate(team: TeamSide, shot: 'point' | 'tir'): number {
  const data = rajoutTeam(team)?.[shot]
  return data?.rate ?? 0
}

function rajoutLabel(team: TeamSide, shot: 'point' | 'tir'): string {
  const data = rajoutTeam(team)?.[shot]
  if (!data || data.attempts === 0) {
    return t('summary.insights.rajout.noData')
  }
  if (data.rate === null) {
    return `${data.made}/${data.attempts}`
  }
  return t('summary.insights.rajout.rate', {
    rate: data.rate,
    made: data.made,
    total: data.attempts,
  })
}

function heldEndErrorRate(team: TeamSide): number {
  return heldEndErrorTeam(team)?.rate ?? 0
}

function heldEndErrorLabel(team: TeamSide): string {
  const data = heldEndErrorTeam(team)
  if (!data || data.ballsPlayed === 0) {
    return t('summary.insights.heldEndError.noData')
  }
  if (data.rate === null) {
    return `${data.minusTwoCount}/${data.ballsPlayed}`
  }
  return t('summary.insights.heldEndError.rate', {
    rate: data.rate,
    errors: data.minusTwoCount,
    balls: data.ballsPlayed,
  })
}

function pointDominanceWonFill(team: TeamSide): number {
  const data = pointDominance(team)
  if (!data || data.endsOpened === 0) return 0
  return Math.round((data.endsWonWhenOpened / data.endsOpened) * 1000) / 10
}

function pointDominanceWellStartedFill(team: TeamSide): number {
  const data = pointDominance(team)
  if (!data || data.endsOpenedWell === 0) return 0
  return Math.round((data.endsOpenedWellAndWon / data.endsOpenedWell) * 1000) / 10
}

function pointDominanceWonLegend(team: TeamSide): string {
  const data = pointDominance(team)
  const opened = data?.endsOpened ?? 0
  const won = data?.endsWonWhenOpened ?? 0
  const wonPart = formatPluralMessage(t, locale.value, 'summary.insights.point.wonPart', won, { won })
  return formatPluralMessage(t, locale.value, 'summary.insights.point.wonLegend', opened, {
    opened,
    wonPart,
  })
}

function pointDominanceWellStartedLegend(team: TeamSide): string {
  const data = pointDominance(team)
  const total = data?.endsOpenedWell ?? 0
  const won = data?.endsOpenedWellAndWon ?? 0
  const wonPart = formatPluralMessage(t, locale.value, 'summary.insights.point.wonPart', won, { won })
  return formatPluralMessage(t, locale.value, 'summary.insights.point.wellStartedLegend', total, {
    total,
    wonPart,
  })
}

function formatPointBarRate(rate: number): string {
  const value = Number.isInteger(rate) ? rate : rate.toFixed(1)
  return t('summary.insights.point.barRate', { rate: value })
}

function endSequenceDominanceEndsFill(team: TeamSide): number {
  const data = endSequenceDominance(team)
  if (!data || data.endsDominated === 0) return 0
  return Math.round((data.endsWonWhileDominating / data.endsDominated) * 1000) / 10
}

function endSequenceDominancePointsFill(team: TeamSide): number {
  const data = endSequenceDominance(team)
  if (!data || data.totalPointsScored === 0) return 0
  return Math.round((data.pointsOnDominatedEnds / data.totalPointsScored) * 1000) / 10
}

function endSequenceDominanceEndsLegend(team: TeamSide): string {
  const data = endSequenceDominance(team)
  const count = data?.endsDominated ?? 0
  const won = data?.endsWonWhileDominating ?? 0
  const wonPart = formatPluralMessage(
    t,
    locale.value,
    'summary.insights.endSequenceDominance.endsWonPart',
    won,
    { won },
  )
  return formatPluralMessage(t, locale.value, 'summary.insights.endSequenceDominance.endsLegend', count, {
    count,
    wonPart,
  })
}

function endSequenceDominancePointsLegend(team: TeamSide): string {
  const data = endSequenceDominance(team)
  const total = data?.totalPointsScored ?? 0
  const dominated = data?.pointsOnDominatedEnds ?? 0
  const dominatedPart = formatPluralMessage(
    t,
    locale.value,
    'summary.insights.endSequenceDominance.pointsDominatedPart',
    dominated,
    { dominated },
  )
  return formatPluralMessage(t, locale.value, 'summary.insights.endSequenceDominance.pointsLegend', total, {
    total,
    dominatedPart,
  })
}

function bucketLabel(bucket: string): string {
  return t(`stats.byDistance.buckets.${bucket}`)
}
</script>

<style scoped>
.tactical-insights {
  display: grid;
  gap: var(--app-space-md);
}

.tactical-header {
  display: grid;
  gap: 0.25rem;
}

.tactical-header h2 {
  margin: 0;
  font-size: 1.125rem;
  font-weight: 700;
}

.tactical-subtitle {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--app-text-muted);
}

.tactical-block {
  padding: var(--app-space-md);
  border-radius: var(--app-radius-md, 0.75rem);
  border: 1px solid var(--app-border);
  background: var(--app-surface);
  display: grid;
  gap: var(--app-space-sm);
}

.tactical-block--hero {
  border-color: var(--app-border-strong);
  background: var(--app-surface-muted);
}

.tactical-block h3 {
  margin: 0;
  font-size: 0.9375rem;
  font-weight: 700;
}

.tactical-hint {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--app-text-muted);
  line-height: 1.4;
}

.marking-grid {
  display: grid;
  gap: var(--app-space-sm);
}

@media (min-width: 520px) {
  .marking-grid {
    grid-template-columns: 1fr 1fr;
  }
}

.marking-team {
  padding: var(--app-space-sm);
  border-radius: 0.625rem;
  display: grid;
  gap: 0.5rem;
}

.marking-team--a {
  background: var(--app-success-bg);
  border: 1px solid var(--app-success-border);
}

.marking-team--b {
  background: var(--app-info-bg);
  border: 1px solid var(--app-info-border);
}

.marking-team-label {
  font-size: 0.8125rem;
  font-weight: 700;
}

.marking-rows {
  display: grid;
  gap: 0.625rem;
}

.marking-row-head {
  display: flex;
  justify-content: space-between;
  gap: 0.5rem;
  font-size: 0.8125rem;
}

.marking-row-head strong {
  font-weight: 700;
  text-align: right;
}

.marking-bar {
  margin-top: 0.25rem;
  height: 0.375rem;
  border-radius: 999px;
  background: color-mix(in srgb, var(--app-text) 12%, transparent);
  overflow: hidden;
}

.marking-bar-fill {
  height: 100%;
  border-radius: inherit;
  background: var(--app-primary, #2563eb);
  min-width: 0;
  transition: width 0.3s ease;
}

.marking-team--a .marking-bar-fill {
  background: #16a34a;
}

.marking-team--b .marking-bar-fill {
  background: #2563eb;
}

.marking-bar-fill--rajout {
  opacity: 0.75;
}

.marking-bar--error {
  height: 0.5rem;
}

.marking-team--a .marking-bar-fill.marking-bar-fill--error,
.marking-team--b .marking-bar-fill.marking-bar-fill--error,
.marking-bar-fill.marking-bar-fill--error {
  background: #dc2626;
  opacity: 1;
}

.compare-grid {
  display: grid;
  gap: var(--app-space-sm);
}

@media (min-width: 520px) {
  .compare-grid {
    grid-template-columns: 1fr 1fr;
  }
}

.compare-card {
  padding: var(--app-space-sm) var(--app-space-md);
  border-radius: 0.625rem;
  display: grid;
  gap: 0.25rem;
}

.compare-card--a {
  background: var(--app-success-bg);
  border: 1px solid var(--app-success-border);
}

.compare-card--b {
  background: var(--app-info-bg);
  border: 1px solid var(--app-info-border);
}

.compare-label {
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  opacity: 0.85;
}

.compare-value {
  font-size: 1rem;
  font-weight: 700;
}

.dominance-bar-block {
  display: grid;
  gap: 0.25rem;
}

.dominance-bar-label {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem;
  align-items: baseline;
  font-size: 0.8125rem;
  font-weight: 600;
  line-height: 1.35;
}

.dominance-bar-rate {
  color: var(--app-text-muted);
  font-size: 0.75rem;
  font-weight: 500;
}

.tactical-metric-empty {
  margin: 0;
  padding: var(--app-space-sm) 0;
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--app-text-muted);
  text-align: center;
  line-height: 1.4;
}

.marking-bar--dominance {
  height: 0.5rem;
}

.compare-card--a .marking-bar--dominance .marking-bar-fill:not(.marking-bar-fill--dominance-points) {
  background: #16a34a;
}

.compare-card--b .marking-bar--dominance .marking-bar-fill:not(.marking-bar-fill--dominance-points) {
  background: #2563eb;
}

.compare-card--a .marking-bar-fill--dominance-points {
  background: #15803d;
}

.compare-card--b .marking-bar-fill--dominance-points {
  background: #1d4ed8;
}

.compare-card--stacked {
  align-items: stretch;
  text-align: left;
}

.distance-single {
  margin: 0;
  font-size: 0.875rem;
  font-weight: 600;
}

.distance-list {
  margin: 0;
  padding: 0;
  list-style: none;
  display: grid;
  gap: 0.375rem;
}

.distance-list li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--app-space-sm);
  padding: 0.5rem 0.625rem;
  border-radius: 0.5rem;
  background: var(--app-surface-muted);
  font-size: 0.8125rem;
}

.distance-bucket {
  color: var(--app-text-muted);
}

.distance-winner {
  font-weight: 700;
}

.tactical-footnote {
  margin: 0;
  font-size: 0.75rem;
  color: var(--app-text-muted);
  text-align: center;
}
</style>
