<template>
  <span
    v-if="players.length === 0"
    class="team"
    :class="{ 'team--right': align === 'right', 'team--compact': compact }"
  >
    <span class="team-title">
      <span class="team-label">{{ label }}</span>
      <span v-if="seedingLabel" class="team-seeding">{{ seedingLabel }}</span>
    </span>
    <span v-if="playerSubtitle" class="team-player">{{ playerSubtitle }}</span>
  </span>
  <RouterLink
    v-else-if="singlePlayer"
    class="team team-hint team-link"
    :class="{ 'team--right': align === 'right', 'team--compact': compact }"
    :to="{ name: 'playerRecord', params: { id: singlePlayer.id } }"
    @click.stop
  >
    <span class="team-title">
      <span class="team-label">{{ label }}</span>
      <span v-if="seedingLabel" class="team-seeding">{{ seedingLabel }}</span>
    </span>
    <span v-if="playerSubtitle" class="team-player">{{ playerSubtitle }}</span>
  </RouterLink>
  <button
    v-else
    ref="trigger"
    type="button"
    class="team team-hint"
    :class="{
      'team--right': align === 'right',
      'team--compact': compact,
      'team-hint--open': open,
    }"
    :aria-expanded="open"
    :aria-controls="panelId"
    :aria-label="t('tournaments.matches.compositionHint', { team: label })"
    @mouseenter="onPointerEnter"
    @mouseleave="onPointerLeave"
    @click="onTriggerClick"
  >
    <span class="team-title">
      <span class="team-label">{{ label }}</span>
      <span v-if="seedingLabel" class="team-seeding">{{ seedingLabel }}</span>
    </span>
    <span v-if="playerSubtitle" class="team-player">{{ playerSubtitle }}</span>
  </button>
  <Teleport to="body">
    <div
      v-if="open"
      :id="panelId"
      ref="panel"
      class="composition"
      :class="{
        'composition--above': placeAbove,
        'composition--right': align === 'right',
      }"
      role="dialog"
      @mouseenter="clearCloseTimer"
      @mouseleave="onPointerLeave"
      :aria-label="t('tournaments.matches.composition')"
      :style="{
        ...panelStyle,
        visibility: panelStyle.top ? 'visible' : 'hidden',
      }"
    >
      <p class="composition-kicker">{{ t("tournaments.matches.composition") }}</p>
      <p class="composition-team">{{ label }}</p>
      <ul class="composition-list">
        <li v-for="player in players" :key="player.id">
          <component
            :is="linkable ? RouterLink : 'div'"
            v-bind="linkable ? { to: { name: 'playerRecord', params: { id: player.id } } } : {}"
            class="composition-player"
            :class="{ 'composition-player--link': linkable }"
          >
            <span class="composition-avatar" aria-hidden="true">{{ initials(player) }}</span>
            <span class="composition-identity">
              <span class="composition-name">{{ formatTournamentPlayerName(player) }}</span>
              <span v-if="showNickname(player)" class="composition-nick">{{ player.nickname }}</span>
            </span>
            <i v-if="linkable" class="pi pi-chevron-right composition-arrow" aria-hidden="true" />
          </component>
        </li>
      </ul>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import {
	computed,
	nextTick,
	onBeforeUnmount,
	onMounted,
	ref,
	watch,
} from "vue";
import { useI18n } from "vue-i18n";
import { RouterLink, useRoute } from "vue-router";
import type { TournamentTeamPlayer } from "../../models/TournamentTeam";
import { formatTournamentPlayerName } from "../../utils/tournamentMatchSideName";
import { formatTournamentSeeding } from "../../utils/tournamentSeeding";

const HINT_EVENT = "tournament-team-composition-open";
const VIEWPORT_GAP = 10;
const PANEL_GAP = 8;

const props = withDefaults(
	defineProps<{
		label: string;
		players: TournamentTeamPlayer[];
		playerSubtitle?: string;
		align?: "left" | "right";
		compact?: boolean;
		seeding?: number | null;
	}>(),
	{
		playerSubtitle: "",
		align: "left",
		compact: false,
		seeding: null,
	},
);

const seedingLabel = computed(() => formatTournamentSeeding(props.seeding));

const { t } = useI18n();
const route = useRoute();
// Spectators of the public page have no access to player records.
const linkable = computed(() => route.name !== "publicTournament");
// In singles there is no composition to show: the name leads straight to the record.
const singlePlayer = computed(() =>
	linkable.value && props.players.length === 1 ? props.players[0] : null,
);
const trigger = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const open = ref(false);
const pinned = ref(false);
const placeAbove = ref(false);
const panelStyle = ref<Record<string, string>>({});
const panelId = `team-composition-${Math.random().toString(36).slice(2, 10)}`;
let closeTimer: number | null = null;

const canHover = computed(() => {
	if (typeof window === "undefined") {
		return false;
	}
	return window.matchMedia("(hover: hover) and (pointer: fine)").matches;
});

function showNickname(player: TournamentTeamPlayer): boolean {
	const nickname = player.nickname.trim();
	return nickname !== "" && nickname !== formatTournamentPlayerName(player);
}

function initials(player: TournamentTeamPlayer): string {
	const first = player.firstName.trim().charAt(0);
	const last = player.lastName.trim().charAt(0);
	const letters = `${first}${last}`.toUpperCase();
	if (letters !== "") {
		return letters;
	}
	return player.nickname.trim().charAt(0).toUpperCase() || "?";
}

function clearCloseTimer(): void {
	if (closeTimer !== null) {
		window.clearTimeout(closeTimer);
		closeTimer = null;
	}
}

function close(): void {
	clearCloseTimer();
	open.value = false;
	pinned.value = false;
}

function announceOpen(): void {
	window.dispatchEvent(
		new CustomEvent(HINT_EVENT, { detail: { id: panelId } }),
	);
}

async function show(fromTap: boolean): Promise<void> {
	clearCloseTimer();
	announceOpen();
	pinned.value = fromTap;
	open.value = true;
	await nextTick();
	positionPanel();
}

function onPointerEnter(): void {
	if (!canHover.value) {
		return;
	}
	void show(false);
}

function onPointerLeave(): void {
	if (!canHover.value || pinned.value) {
		return;
	}
	clearCloseTimer();
	closeTimer = window.setTimeout(() => {
		if (!pinned.value) {
			close();
		}
	}, 80);
}

function onTriggerClick(event: MouseEvent): void {
	event.preventDefault();
	event.stopPropagation();
	if (canHover.value && !pinned.value && open.value) {
		pinned.value = true;
		return;
	}
	if (open.value && pinned.value) {
		close();
		return;
	}
	void show(true);
}

function onOtherHintOpen(event: Event): void {
	const detail = (event as CustomEvent<{ id: string }>).detail;
	if (detail?.id !== panelId) {
		close();
	}
}

function onDocumentPointerDown(event: PointerEvent): void {
	if (!open.value) {
		return;
	}
	const target = event.target as Node | null;
	if (!target) {
		return;
	}
	if (trigger.value?.contains(target) || panel.value?.contains(target)) {
		return;
	}
	close();
}

function onKeydown(event: KeyboardEvent): void {
	if (event.key === "Escape" && open.value) {
		close();
	}
}

function positionPanel(): void {
	const triggerEl = trigger.value;
	const panelEl = panel.value;
	if (!triggerEl || !panelEl) {
		return;
	}
	const rect = triggerEl.getBoundingClientRect();
	const panelRect = panelEl.getBoundingClientRect();
	const viewportWidth = window.innerWidth;
	const viewportHeight = window.innerHeight;
	const width = Math.min(panelRect.width, viewportWidth - VIEWPORT_GAP * 2);
	let left = props.align === "right" ? rect.right - width : rect.left;
	left = Math.min(
		Math.max(VIEWPORT_GAP, left),
		viewportWidth - width - VIEWPORT_GAP,
	);
	const below = rect.bottom + PANEL_GAP;
	const above = rect.top - PANEL_GAP - panelRect.height;
	const fitsBelow = below + panelRect.height <= viewportHeight - VIEWPORT_GAP;
	placeAbove.value = !fitsBelow && above >= VIEWPORT_GAP;
	const top = placeAbove.value ? Math.max(VIEWPORT_GAP, above) : below;
	panelStyle.value = {
		top: `${Math.round(top)}px`,
		left: `${Math.round(left)}px`,
		width: `${Math.round(width)}px`,
	};
}

function onViewportChange(): void {
	if (open.value) {
		positionPanel();
	}
}

watch(open, (isOpen) => {
	if (isOpen) {
		document.addEventListener("pointerdown", onDocumentPointerDown);
		document.addEventListener("keydown", onKeydown);
		window.addEventListener("resize", onViewportChange);
		window.addEventListener("scroll", onViewportChange, true);
		return;
	}
	document.removeEventListener("pointerdown", onDocumentPointerDown);
	document.removeEventListener("keydown", onKeydown);
	window.removeEventListener("resize", onViewportChange);
	window.removeEventListener("scroll", onViewportChange, true);
});

onMounted(() => {
	window.addEventListener(HINT_EVENT, onOtherHintOpen);
});

onBeforeUnmount(() => {
	clearCloseTimer();
	window.removeEventListener(HINT_EVENT, onOtherHintOpen);
	document.removeEventListener("pointerdown", onDocumentPointerDown);
	document.removeEventListener("keydown", onKeydown);
	window.removeEventListener("resize", onViewportChange);
	window.removeEventListener("scroll", onViewportChange, true);
});
</script>

<style scoped>
.team {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.08rem;
  min-width: 0;
  text-align: left;
  font-weight: 800;
  font-size: 0.9rem;
}

.team-title {
  display: inline-flex;
  align-items: baseline;
  gap: 0.15rem;
  min-width: 0;
  max-width: 100%;
}

.team-label {
  font-weight: 800;
  overflow-wrap: anywhere;
}

.team-seeding {
  flex-shrink: 0;
  font-weight: inherit;
  color: var(--app-text-muted);
}

.team-player {
  font-weight: 500;
  font-size: 0.7rem;
  line-height: 1.2;
  color: var(--app-text-muted);
  overflow-wrap: anywhere;
}

.team-hint {
  margin: 0;
  padding: 0.1rem 0.15rem;
  border: 0;
  border-radius: 0.45rem;
  background: transparent;
  color: inherit;
  font: inherit;
  font-weight: 800;
  text-align: left;
  cursor: pointer;
  -webkit-tap-highlight-color: transparent;
}

.team-link {
  text-decoration: none;
}

.team--right,
.team-hint.team--right {
  align-items: flex-end;
  text-align: right;
}

.team-hint:hover,
.team-hint--open,
.team-hint:focus-visible {
  background: color-mix(in srgb, var(--app-primary) 10%, transparent);
}

.team-hint:focus-visible {
  outline: 2px solid var(--app-primary);
  outline-offset: 1px;
}

.team--compact {
  max-width: 100%;
  font-size: 0.6875rem;
  font-weight: 700;
}

.team--compact .team-title {
  max-width: 100%;
  overflow: hidden;
}

.team--compact .team-label {
  min-width: 0;
  overflow: hidden;
  font-weight: 700;
  font-size: 0.6875rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.team-hint.team--compact {
  padding: 0.12rem 0.1rem;
  font-weight: 700;
}

.composition {
  position: fixed;
  z-index: 40;
  min-width: 11.5rem;
  max-width: min(18rem, calc(100vw - 1.25rem));
  padding: 0.7rem 0.75rem 0.65rem;
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius);
  background: var(--app-surface);
  box-shadow: 0 10px 28px rgba(28, 36, 48, 0.14);
  color: var(--app-text);
}

.composition::before {
  content: "";
  position: absolute;
  top: -5px;
  left: 1.1rem;
  width: 0.6rem;
  height: 0.6rem;
  border-top: 1px solid var(--app-border);
  border-left: 1px solid var(--app-border);
  background: var(--app-surface);
  transform: rotate(45deg);
}

.composition--right::before {
  left: auto;
  right: 1.1rem;
}

.composition--above::before {
  top: auto;
  bottom: -5px;
  border-top: 0;
  border-left: 0;
  border-right: 1px solid var(--app-border);
  border-bottom: 1px solid var(--app-border);
}

.composition-kicker {
  margin: 0;
  color: var(--app-primary);
  font-size: 0.68rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.composition-team {
  margin: 0.12rem 0 0.55rem;
  font-size: 0.92rem;
  font-weight: 800;
}

.composition-list {
  display: grid;
  gap: 0.4rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.composition-player {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-width: 0;
}

.composition-player--link {
  color: inherit;
  text-decoration: none;
}

.composition-arrow {
  margin-left: auto;
  font-size: 0.7rem;
  color: var(--app-text-muted);
}

.composition-avatar {
  display: grid;
  place-items: center;
  flex: 0 0 auto;
  width: 1.7rem;
  height: 1.7rem;
  border-radius: 999px;
  background: var(--app-primary-soft);
  color: var(--app-primary-dark);
  font-size: 0.68rem;
  font-weight: 800;
}

.composition-identity {
  display: grid;
  min-width: 0;
}

.composition-name {
  font-size: 0.82rem;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.composition-nick {
  color: var(--app-text-muted);
  font-size: 0.72rem;
  overflow-wrap: anywhere;
}
</style>
