<template>
  <div class="pointing-stats-panel">
    <div class="stats-filters">
      <div class="nature-filter">
        <button
          v-for="opt in natureFilterOptions"
          :key="opt.value"
          type="button"
          class="filter-btn"
          :class="{ active: natureFilter === opt.value }"
          @click="setNatureFilter(opt.value)"
        >
          {{ opt.label }}
        </button>
      </div>

      <StatsDateRangeFilter
        v-if="showDateFilter"
        v-model:date-from="dateFrom"
        v-model:date-to="dateTo"
        v-model:date-filter-enabled="dateFilterEnabled"
        :max-date="maxDate"
        show-all-button
        @change="onDateRangeChange"
      />
    </div>

    <div v-if="loading && !stats" class="loading">
      <ProgressSpinner stroke-width="4" />
    </div>

    <div v-else-if="loadError" class="empty-state">
      <i class="pi pi-exclamation-circle empty-icon" aria-hidden="true" />
      <p class="empty-title">{{ t('pointing.stats.empty.loadErrorTitle') }}</p>
      <Button :label="t('pointing.stats.empty.retry')" @click="load" />
    </div>

    <template v-else-if="stats">
      <div v-if="refreshing" class="refreshing">
        <ProgressSpinner stroke-width="4" />
      </div>

      <div
        v-if="stats.status === 'no_sessions' || stats.status === 'no_data_in_period'"
        class="empty-state"
        :class="{ dimmed: refreshing }"
      >
        <i class="pi pi-chart-bar empty-icon" aria-hidden="true" />
        <p class="empty-title">{{ t(emptyTitleKey) }}</p>
        <p class="empty-hint">{{ t(emptyHintKey) }}</p>
        <Button
          v-if="showEmptyStartAction && stats.status === 'no_sessions'"
          :label="t('pointing.stats.empty.startSession')"
          @click="emit('start-session')"
        />
      </div>

      <template v-else>
        <div :class="{ dimmed: refreshing }" class="panels-grouper">
          <div class="kpi-grid">
            <div class="kpi-card app-card">
              <span class="kpi-label">{{ t('pointing.stats.kpi.sessions') }}</span>
              <span class="kpi-value">{{ stats.summary.sessionsCount }}</span>
            </div>
            <div class="kpi-card best app-card">
              <span class="kpi-label">{{ t('pointing.stats.kpi.best') }}</span>
              <span class="kpi-value">{{ stats.summary.bestSessionScore ?? '—' }}</span>
            </div>
            <div class="kpi-card avg app-card">
              <span class="kpi-label">{{ t('pointing.stats.kpi.average') }}</span>
              <span class="kpi-value">{{ stats.summary.averageSessionScore ?? '—' }}</span>
            </div>
          </div>

          <div v-if="stats.summary.averageSessionScore !== null" class="hero-card app-card">
            <span class="hero-label">{{ t('pointing.stats.hero.averageSession') }}</span>
            <Tag
              class="hero-score"
              :value="`${stats.summary.averageSessionScore}/300`"
              :severity="sessionScoreSeverity(stats.summary.averageSessionScore)"
            />
            <span class="hero-meta">
              {{ t('pointing.stats.hero.shotsTracked', { n: stats.summary.totalShots }) }}
            </span>
          </div>

          <section v-if="strongestWorkshop && weakestWorkshop" class="insight-grid">
            <article class="insight-card strength app-card">
              <span class="insight-badge">{{ t('pointing.stats.insights.strength') }}</span>
              <strong>{{ workshopLabel(t, strongestWorkshop.workshop) }}</strong>
              <Tag
                :value="formatShotScore(strongestWorkshop.averageScore)"
                :severity="shotScoreSeverity(strongestWorkshop.averageScore)"
              />
            </article>
            <article class="insight-card weakness app-card">
              <span class="insight-badge">{{ t('pointing.stats.insights.toWork') }}</span>
              <strong>{{ workshopLabel(t, weakestWorkshop.workshop) }}</strong>
              <Tag
                :value="formatShotScore(weakestWorkshop.averageScore)"
                :severity="shotScoreSeverity(weakestWorkshop.averageScore)"
              />
            </article>
          </section>

          <section v-if="showEvolution && evolutionChart" class="panel app-card">
            <h3>{{ t('pointing.stats.sections.evolution') }}</h3>
            <p class="panel-hint">{{ t('pointing.stats.evolution.hint') }}</p>
            <div class="chart-box chart-line">
              <Chart type="line" :data="evolutionChart.data" :options="evolutionChart.options" />
            </div>
          </section>

          <section v-if="workshopChart" class="panel app-card">
            <h3>{{ t('pointing.stats.sections.workshops') }}</h3>
            <p class="panel-hint">{{ t('pointing.stats.workshops.hint') }}</p>
            <div class="chart-box chart-bar">
              <Chart type="bar" :data="workshopChart.data" :options="workshopChart.options" />
            </div>
          </section>

          <section v-if="distanceChart" class="panel app-card">
            <h3>{{ t('pointing.stats.sections.distances') }}</h3>
            <p class="panel-hint">{{ t('pointing.stats.distances.hint') }}</p>
            <div v-if="strongestDistance && weakestDistance" class="distance-pills">
              <span class="pill best">
                {{ t('pointing.stats.distances.best', { n: strongestDistance.distance }) }}
              </span>
              <span class="pill weak">
                {{ t('pointing.stats.distances.weakest', { n: weakestDistance.distance }) }}
              </span>
            </div>
            <div class="chart-box chart-bar">
              <Chart type="bar" :data="distanceChart.data" :options="distanceChart.options" />
            </div>
          </section>

          <section v-if="resultChart" class="panel app-card">
            <h3>{{ t('pointing.stats.sections.results') }}</h3>
            <p class="panel-hint">{{ t('pointing.stats.results.hint') }}</p>
            <div class="chart-box chart-bar">
              <Chart type="bar" :data="resultChart.data" :options="resultChart.options" />
            </div>
            <ul class="result-breakdown">
              <li v-for="item in stats.byResult" :key="item.result">
                <span>{{ t(`pointing.stats.resultTiers.${item.result}`) }}</span>
                <span class="result-pct">
                  {{ resultPercent(item.count) }}%
                  <small>({{ item.count }})</small>
                </span>
              </li>
            </ul>
          </section>

          <section v-if="heatmapGrid.length > 0" class="panel app-card heatmap-panel">
            <h3>{{ t('pointing.stats.sections.heatmap') }}</h3>
            <p class="panel-hint">{{ t('pointing.stats.heatmap.hint') }}</p>
            <div class="heatmap">
              <div class="heatmap-corner" />
              <div v-for="distance in distances" :key="distance" class="heatmap-col-label">
                {{ t('pointing.distanceMeters', { n: distance }) }}
              </div>
              <template v-for="workshop in workshops" :key="workshop">
                <div class="heatmap-row-label">{{ workshopLabel(t, workshop) }}</div>
                <div
                  v-for="distance in distances"
                  :key="`${workshop}-${distance}`"
                  class="heatmap-cell"
                  :style="{ backgroundColor: heatmapCellColor(cellFor(workshop, distance).averageScore) }"
                >
                  <span class="cell-score">{{ formatShotScore(cellFor(workshop, distance).averageScore) }}</span>
                  <span class="cell-count">{{ cellFor(workshop, distance).shotCount }}</span>
                </div>
              </template>
            </div>
          </section>
        </div>
      </template>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Button from 'primevue/button'
import Chart from 'primevue/chart'
import ProgressSpinner from 'primevue/progressspinner'
import Tag from 'primevue/tag'
import StatsDateRangeFilter from '../stats/StatsDateRangeFilter.vue'
import {
  formatShotScore,
  heatmapCellColor,
  sessionScoreSeverity,
  shotScoreSeverity,
  usePointingStatsCharts,
  workshopLabel,
} from '../../composables/usePointingStatsCharts'
import { useStatsDateRange, type StatsDateRangeParams } from '../../composables/useStatsDateRange'
import { POINTING_DISTANCES, POINTING_WORKSHOPS, type PointingContextNature, type PointingStats } from '../../models/Pointing'

const props = withDefaults(
  defineProps<{
    fetchStats: (range: StatsDateRangeParams, nature: PointingContextNature | 'all') => Promise<PointingStats>
    showEmptyStartAction?: boolean
  }>(),
  {
    showEmptyStartAction: false,
  },
)

const emit = defineEmits<{
  'start-session': []
}>()

const { t } = useI18n()

const loading = ref(true)
const refreshing = ref(false)
const loadError = ref(false)
const stats = ref<PointingStats | null>(null)
const natureFilter = ref<PointingContextNature | 'all'>('all')
const { dateFrom, dateTo, maxDate, dateFilterEnabled, normalizeRange, queryParams } = useStatsDateRange()

const natureFilterOptions = computed(() => [
  { value: 'all' as const, label: t('pointing.stats.filters.all') },
  { value: 'training' as const, label: t('pointing.context.nature.training') },
  { value: 'competition' as const, label: t('pointing.context.nature.competition') },
])

const showDateFilter = computed(() => stats.value !== null)

const emptyTitleKey = computed(() =>
  stats.value?.status === 'no_data_in_period'
    ? 'pointing.stats.empty.noDataInPeriodTitle'
    : 'pointing.stats.empty.noSessionsTitle',
)

const emptyHintKey = computed(() =>
  stats.value?.status === 'no_data_in_period'
    ? 'pointing.stats.empty.noDataInPeriodHint'
    : 'pointing.stats.empty.noSessionsHint',
)

const workshops = POINTING_WORKSHOPS
const distances = POINTING_DISTANCES

const {
  showEvolution,
  evolutionChart,
  workshopChart,
  distanceChart,
  resultChart,
  strongestWorkshop,
  weakestWorkshop,
  strongestDistance,
  weakestDistance,
  heatmapGrid,
  totalResults,
} = usePointingStatsCharts(stats, t)

function cellFor(workshop: number, distance: number) {
  return heatmapGrid.value.find((c) => c.workshop === workshop && c.distance === distance) ?? {
    workshop,
    distance,
    averageScore: 0,
    shotCount: 0,
  }
}

function resultPercent(count: number): string {
  if (totalResults.value === 0) return '0'
  return ((count / totalResults.value) * 100).toFixed(0)
}

function setNatureFilter(value: PointingContextNature | 'all'): void {
  natureFilter.value = value
  if (stats.value) {
    void load({ refresh: true })
  }
}

async function load(options: { refresh?: boolean } = {}): Promise<void> {
  const isRefresh = options.refresh === true
  if (isRefresh) {
    refreshing.value = true
  } else {
    loading.value = true
  }
  loadError.value = false
  try {
    stats.value = await props.fetchStats(queryParams(), natureFilter.value)
  } catch {
    loadError.value = true
  } finally {
    loading.value = false
    refreshing.value = false
  }
}

function onDateRangeChange(): void {
  normalizeRange()
  if (stats.value) {
    void load({ refresh: true })
  }
}

onMounted(() => {
  void load()
})

defineExpose({ reload: load })
</script>

<style scoped>
.stats-filters {
  display: flex;
  flex-direction: column;
  gap: var(--app-space-sm);
}

.panels-grouper {
  display: flex;
  flex-direction: column;
  gap: var(--app-space-sm);
}

.nature-filter {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: var(--app-space-xs);
}

.filter-btn {
  min-height: 2.25rem;
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius-sm);
  background: var(--app-surface);
  font: inherit;
  font-size: 0.8125rem;
  font-weight: 600;
  color: var(--app-text-muted);
  cursor: pointer;
}

.filter-btn.active {
  border-color: var(--app-primary);
  background: var(--app-primary-soft);
  color: var(--app-primary);
}

.loading {
  display: grid;
  place-items: center;
  min-height: 12rem;
}

.refreshing {
  display: grid;
  place-items: center;
  min-height: 2rem;
}

.dimmed {
  opacity: 0.55;
  pointer-events: none;
}

.empty-state {
  padding: var(--app-space-xl) var(--app-space-lg);
  text-align: center;
  display: grid;
  gap: var(--app-space-sm);
  justify-items: center;
}

.empty-icon {
  font-size: 2rem;
  opacity: 0.45;
}

.empty-title {
  margin: 0;
  font-weight: 700;
}

.empty-hint {
  margin: 0;
  opacity: 0.75;
  font-size: 0.9rem;
  max-width: 280px;
}

.kpi-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 0.5rem;
}

.kpi-card {
  padding: var(--app-space-md) var(--app-space-sm);
  display: grid;
  gap: 0.125rem;
  text-align: center;
  border-radius: 8px;
}

.kpi-card.best {
  background: var(--app-warn-bg);
  border-color: var(--app-warn-border);
}

.kpi-card.avg {
  background: var(--app-success-bg);
  border-color: var(--app-success-border);
}

.kpi-label {
  font-size: 0.7rem;
  text-transform: uppercase;
  opacity: 0.7;
  letter-spacing: 0.02em;
}

.kpi-value {
  font-size: 1.5rem;
  font-weight: 800;
  line-height: 1.1;
}

.hero-card {
  border: 1px solid var(--app-success-border);
  background: var(--app-success-bg);
  border-radius: 12px;
  padding: 1rem;
  display: grid;
  gap: 0.375rem;
  justify-items: center;
  text-align: center;
}

.hero-label {
  font-size: 0.8rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  opacity: 0.7;
}

.hero-score :deep(.p-tag) {
  font-size: 1.75rem;
  font-weight: 800;
  padding: 0.35rem 0.75rem;
}

.hero-meta {
  font-size: 0.85rem;
  opacity: 0.7;
}

.insight-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--app-space-sm);
}

.insight-card {
  padding: var(--app-space-md);
  display: grid;
  gap: 0.375rem;
  align-content: start;
}

.insight-card.strength {
  background: var(--app-success-bg);
  border-color: var(--app-success-border);
}

.insight-card.weakness {
  background: var(--app-warn-bg);
  border-color: var(--app-warn-border);
}

.insight-badge {
  font-size: 0.6875rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  opacity: 0.75;
}

.insight-card strong {
  font-size: 0.875rem;
  line-height: 1.3;
}

.panel {
  padding: var(--app-space-md);
  display: grid;
  gap: var(--app-space-sm);
}

.panel h3 {
  margin: 0;
  font-size: 0.9375rem;
}

.panel-hint {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--app-text-muted);
}

.chart-box {
  width: 100%;
}

.chart-line {
  height: 200px;
}

.chart-bar {
  height: 180px;
}

.distance-pills {
  display: flex;
  flex-wrap: wrap;
  gap: 0.375rem;
}

.pill {
  font-size: 0.75rem;
  font-weight: 700;
  padding: 0.25rem 0.5rem;
  border-radius: 999px;
}

.pill.best {
  background: var(--app-success-badge-bg);
  color: var(--app-success-text);
}

.pill.weak {
  background: var(--app-warn-badge-bg);
  color: var(--app-warn-text);
}

.result-breakdown {
  list-style: none;
  padding: 0;
  margin: 0;
  display: grid;
  gap: 0.375rem;
}

.result-breakdown li {
  display: flex;
  justify-content: space-between;
  font-size: 0.875rem;
}

.result-pct {
  font-weight: 700;
}

.result-pct small {
  font-weight: 500;
  opacity: 0.7;
}

.heatmap {
  display: grid;
  grid-template-columns: minmax(4.5rem, 1.2fr) repeat(4, 1fr);
  gap: 0.375rem;
  align-items: stretch;
}

.heatmap-corner {
  min-height: 1.5rem;
}

.heatmap-col-label,
.heatmap-row-label {
  font-size: 0.6875rem;
  font-weight: 700;
  color: var(--app-text-muted);
  display: flex;
  align-items: center;
}

.heatmap-col-label {
  justify-content: center;
  text-align: center;
}

.heatmap-cell {
  border-radius: 8px;
  min-height: 3rem;
  display: grid;
  place-items: center;
  gap: 0.125rem;
  color: #fff;
  text-shadow: 0 1px 1px rgba(0, 0, 0, 0.2);
}

.cell-score {
  font-size: 0.875rem;
  font-weight: 800;
}

.cell-count {
  font-size: 0.625rem;
  opacity: 0.9;
}
</style>
