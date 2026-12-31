<template>
  <div class="player-search">
    <label v-if="label" class="app-field">
      <span>{{ label }}</span>
      <AutoComplete
        v-model="selectedOption"
        :suggestions="suggestions"
        option-label="label"
        :placeholder="placeholder"
        force-selection
        fluid
        :min-length="minQueryLength"
        :delay="0"
        :loading="loading"
        @focus="focused = true"
        @blur="focused = false"
        @complete="onComplete"
        option-disabled="disabled"
        @item-select="onItemSelect"
        @clear="onClear"
      >
        <template #option="{ option }">
          <span
            data-cy="player-search-option"
            class="player-search-option"
            :class="{ 'player-search-option--disabled': option.disabled }"
          >{{ option.label }}</span>
        </template>
      </AutoComplete>
    </label>
    <AutoComplete
      v-else
      v-model="selectedOption"
      :suggestions="suggestions"
      option-label="label"
      :placeholder="placeholder"
      force-selection
      fluid
      :min-length="minQueryLength"
      :delay="0"
      :loading="loading"
      @focus="focused = true"
      @blur="focused = false"
      @complete="onComplete"
      option-disabled="disabled"
      @item-select="onItemSelect"
      @clear="onClear"
    >
      <template #option="{ option }">
        <span
          data-cy="player-search-option"
          class="player-search-option"
          :class="{ 'player-search-option--disabled': option.disabled }"
        >{{ option.label }}</span>
      </template>
    </AutoComplete>
    <!-- Always rendered: a line that comes and goes would move the buttons below. -->
    <p class="search-status" role="status" data-cy="player-search-status">{{ status }}</p>
    <p v-if="showEmptyHint && emptyHint" class="empty-hint">{{ emptyHint }}</p>
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AutoComplete from 'primevue/autocomplete'
import { accountService } from '../../services/account'
import { playersService } from '../../services/players'
import type { Player } from '../../models/Player'
import {
  playerToSearchOption,
  playerToSearchOptionWithBlock,
  type PlayerSearchOption,
} from '../../composables/usePlayerSearch'

const props = withDefaults(
  defineProps<{
    modelValue: Player | null
    label?: string
    placeholder?: string
    emptyHint?: string
    unlinkedOnly?: boolean
    authenticatedSearch?: boolean
    minQueryLength?: number
    searchPlayers?: (query: string) => Promise<Player[]>
    /** Empties the field once a player is picked, for lists filled one player at a time. */
    clearOnSelect?: boolean
    /** Shown in the list, greyed out and not selectable (e.g. already in the tournament). */
    disabledPlayerIds?: number[]
  }>(),
  {
    label: undefined,
    placeholder: '',
    emptyHint: undefined,
    unlinkedOnly: false,
    authenticatedSearch: false,
    minQueryLength: 3,
    searchPlayers: undefined,
    clearOnSelect: false,
    disabledPlayerIds: () => [],
  },
)

const emit = defineEmits<{
  'update:modelValue': [value: Player | null]
  empty: []
}>()

const suggestions = ref<PlayerSearchOption[]>([])
// The AutoComplete holds the typed text until an option is picked.
const selectedOption = ref<PlayerSearchOption | string | null>(null)
const lastResults = ref<Player[]>([])
const showEmptyHint = ref(false)
let searchTimer: number | undefined
let searchRun = 0
const loading = ref(false)
const focused = ref(false)
const { t } = useI18n()

const blockedIds = computed(
  () => new Set(props.disabledPlayerIds.filter((id) => Number.isFinite(id))),
)
const blockedSuffix = computed(() => t('playerSearch.alreadyInTournament'))

function toOptions(players: Player[]): PlayerSearchOption[] {
  return players.map((player) =>
    playerToSearchOptionWithBlock(player, blockedIds.value, blockedSuffix.value),
  )
}

const query = computed(() =>
  typeof selectedOption.value === 'string' ? selectedOption.value.trim() : '',
)
const status = computed(() => {
  if (loading.value) {
    return t('playerSearch.searching')
  }
  const picked = selectedOption.value !== null && typeof selectedOption.value !== 'string'
  if (!focused.value || picked || query.value.length >= props.minQueryLength) {
    return ''
  }
  return query.value === ''
    ? t('playerSearch.minChars', { count: props.minQueryLength })
    : t('playerSearch.remainingChars', { count: props.minQueryLength - query.value.length })
})

function cancelSearch() {
  window.clearTimeout(searchTimer)
  searchRun += 1
  loading.value = false
}

// Below the minimum the AutoComplete stays silent, so the pending search is dropped here.
// The suggestions must stay: pressing on one blurs the field, which empties it before the click lands.
watch(query, (value) => {
  if (value.length < props.minQueryLength) {
    cancelSearch()
    showEmptyHint.value = false
  }
})

onBeforeUnmount(cancelSearch)

watch(
  () => props.modelValue,
  (player) => {
    selectedOption.value = player ? playerToSearchOption(player) : null
  },
  { immediate: true },
)

async function searchPlayers(q: string): Promise<Player[]> {
  if (props.searchPlayers) {
    return props.searchPlayers(q)
  }
  if (props.authenticatedSearch) {
    return accountService.searchUnlinkedPlayers(q)
  }
  return playersService.search(q, { unlinkedOnly: props.unlinkedOnly })
}

function onComplete(event: { query: string }) {
  const q = event.query.trim()
  cancelSearch()

  if (q.length < props.minQueryLength) {
    suggestions.value = []
    lastResults.value = []
    showEmptyHint.value = false
    return
  }

  const run = searchRun
  loading.value = true
  showEmptyHint.value = false
  searchTimer = window.setTimeout(async () => {
    try {
      const list = await searchPlayers(q)
      if (run !== searchRun) {
        return
      }
      lastResults.value = list
      suggestions.value = toOptions(list)
      showEmptyHint.value = list.length === 0
      if (list.length === 0) {
        emit('empty')
      }
    } finally {
      if (run === searchRun) {
        loading.value = false
      }
    }
  }, 300)
}

function onItemSelect(event: { value: PlayerSearchOption }) {
  if (event.value.disabled || blockedIds.value.has(event.value.id)) {
    return
  }
  const player = lastResults.value.find((item) => item.id === event.value.id) ?? null
  emit('update:modelValue', player)
  if (props.clearOnSelect) {
    // One tick later: the field only empties if it has first received the picked option.
    void nextTick(() => {
      selectedOption.value = null
    })
  }
}

function onClear() {
  emit('update:modelValue', null)
  showEmptyHint.value = false
}
</script>

<style scoped>
.player-search {
  display: grid;
  gap: var(--app-space-xs);
}

.empty-hint,
.search-status {
  margin: 0;
  font-size: 0.8125rem;
  color: var(--app-text-muted);
}

.search-status {
  height: 1.3em;
  overflow: hidden;
  line-height: 1.3;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.player-search-option--disabled {
  color: var(--app-text-muted);
}

.player-search :deep(.p-autocomplete-option[data-p-disabled='true']) {
  cursor: not-allowed;
  opacity: 0.65;
}
</style>
