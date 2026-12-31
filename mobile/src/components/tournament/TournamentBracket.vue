<template>
  <div class="brackets">
    <p v-if="sections.length === 0" class="empty">{{ t('tournaments.ranking.bracketEmpty') }}</p>

    <section v-for="section in sections" :key="section.key" class="bracket">
      <h3 v-if="sections.length > 1" class="bracket-title">{{ sectionTitle(section) }}</h3>
      <div class="scroller">
        <div class="columns-head" :style="{ width: `${width(section)}px` }">
          <span
            v-for="(column, index) in section.columns"
            :key="index"
            class="column-title"
            :style="{ width: `${NODE_WIDTH}px` }"
          >
            {{ columnTitle(section, index) }}
          </span>
        </div>
        <div class="canvas" :style="{ width: `${width(section)}px`, height: `${height(section)}px` }">
          <svg class="links" :width="width(section)" :height="height(section)" aria-hidden="true">
            <path v-for="(path, index) in links(section)" :key="index" :d="path" />
          </svg>
          <template v-for="(column, columnIndex) in section.columns" :key="columnIndex">
            <div
              v-for="(node, nodeIndex) in column"
              :key="nodeIndex"
              class="node"
              :class="node.match ? `node--${node.match.status}` : 'node--pending'"
              :style="{
                left: `${columnIndex * (NODE_WIDTH + COLUMN_GAP)}px`,
                top: `${positions(section)[columnIndex][nodeIndex]}px`,
                width: `${NODE_WIDTH}px`,
                height: `${NODE_HEIGHT}px`,
              }"
            >
              <div
                v-for="(row, rowIndex) in rows(node)"
                :key="rowIndex"
                class="row"
                :class="{ 'row--winner': row.winner, 'row--mine': row.mine, 'row--muted': row.muted }"
              >
                <RouterLink
                  v-if="row.playerId !== null"
                  class="name name--link"
                  :to="{ name: 'playerRecord', params: { id: row.playerId } }"
                >{{ row.name }}</RouterLink
                >
                <span v-else class="name">{{ row.name }}</span>
                <span class="score">{{ row.score }}</span>
              </div>
              <span v-if="node.match?.status === 'in_progress'" class="live-dot" :title="t('tournaments.matches.in_progress')" />
            </div>
          </template>
        </div>
      </div>
      <div v-if="section.thirdPlace" class="third">
        <span class="column-title">{{ t('tournaments.matches.rounds.third_place') }}</span>
        <div class="node node--static" :class="`node--${section.thirdPlace.status}`" :style="{ width: `${NODE_WIDTH}px`, height: `${NODE_HEIGHT}px` }">
          <div
            v-for="(row, rowIndex) in rows(thirdPlaceNode(section.thirdPlace))"
            :key="rowIndex"
            class="row"
            :class="{ 'row--winner': row.winner, 'row--mine': row.mine }"
          >
            <RouterLink
              v-if="row.playerId !== null"
              class="name name--link"
              :to="{ name: 'playerRecord', params: { id: row.playerId } }"
            >{{ row.name }}</RouterLink
            >
            <span v-else class="name">{{ row.name }}</span>
            <span class="score">{{ row.score }}</span>
          </div>
        </div>
      </div>
    </section>
  </div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";
import { RouterLink, useRoute } from "vue-router";
import type {
	TournamentDay,
	TournamentMatch,
} from "../../models/TournamentDay";
import type { TournamentTeam } from "../../models/TournamentTeam";
import {
	type BracketNode,
	type BracketSection,
	buildBrackets,
	winnerTeamId,
} from "../../utils/tournamentBracket";
import { tournamentTeamPlayers } from "../../utils/tournamentMatchSideName";

const NODE_WIDTH = 156;
const NODE_HEIGHT = 56;
const NODE_GAP = 12;
const COLUMN_GAP = 24;

const props = defineProps<{
	system: string;
	days: TournamentDay[];
	teams: TournamentTeam[];
	viewerTeamId: number | null;
}>();

const { t } = useI18n();
const route = useRoute();
const sections = computed(() => buildBrackets(props.system, props.days));
// A match sits halfway between the two matches leading to it.
const layout = computed(
	() =>
		new Map(
			sections.value.map((section) => {
				const tops: number[][] = [];
				for (const column of section.columns) {
					const previous = tops[tops.length - 1];
					tops.push(
						column.map((node, index) =>
							previous && node.feeders.length > 0
								? node.feeders.reduce(
										(sum, feeder) => sum + previous[feeder],
										0,
									) / node.feeders.length
								: index * (NODE_HEIGHT + NODE_GAP),
						),
					);
				}
				return [section.key, tops];
			}),
		),
);

function positions(section: BracketSection): number[][] {
	return layout.value.get(section.key) ?? [];
}

function width(section: BracketSection): number {
	return section.columns.length * (NODE_WIDTH + COLUMN_GAP) - COLUMN_GAP;
}

function height(section: BracketSection): number {
	return Math.max(0, ...positions(section).flat()) + NODE_HEIGHT;
}

function links(section: BracketSection): string[] {
	const tops = positions(section);
	return section.columns.flatMap((column, columnIndex) =>
		column.flatMap((node, nodeIndex) =>
			node.feeders.map((feeder) => {
				const endX = columnIndex * (NODE_WIDTH + COLUMN_GAP);
				const startX = endX - COLUMN_GAP;
				const startY = tops[columnIndex - 1][feeder] + NODE_HEIGHT / 2;
				const endY = tops[columnIndex][nodeIndex] + NODE_HEIGHT / 2;
				return `M${startX} ${startY}H${startX + COLUMN_GAP / 2}V${endY}H${endX}`;
			}),
		),
	);
}

function teamName(teamId: number | null): string {
	return props.teams.find((team) => team.id === teamId)?.name ?? "";
}

// In singles the bracket name leads to the player's record, as in the match list.
function singlePlayerId(teamId: number | null): number | null {
	if (route.name === "publicTournament") {
		return null;
	}
	const players = tournamentTeamPlayers(props.teams, teamId);
	return players.length === 1 ? players[0].id : null;
}

function rows(node: BracketNode) {
	if (node.bye) {
		const teamId = node.teamIds[0];
		return [
			{
				name: teamName(teamId),
				playerId: singlePlayerId(teamId),
				score: "",
				winner: false,
				mine: isMine(teamId),
				muted: false,
			},
			{
				name: t("tournaments.ranking.exempt"),
				playerId: null,
				score: "",
				winner: false,
				mine: false,
				muted: true,
			},
		];
	}
	const winner = node.match ? winnerTeamId(node) : null;
	const scores = [node.match?.score1, node.match?.score2];
	return node.teamIds.map((teamId, index) => ({
		name: teamName(teamId),
		playerId: singlePlayerId(teamId),
		score: scores[index] ?? "",
		winner: winner !== null && teamId === winner,
		mine: isMine(teamId),
		muted: winner !== null && teamId !== winner,
	}));
}

function isMine(teamId: number | null): boolean {
	return teamId !== null && teamId === props.viewerTeamId;
}

function thirdPlaceNode(match: TournamentMatch): BracketNode {
	return {
		match,
		teamIds: [match.team1.teamId, match.team2.teamId],
		bye: false,
		feeders: [],
	};
}

function sectionTitle(section: BracketSection): string {
	const title = section.title;
	return title.kind === "places"
		? t("tournaments.ranking.places", { from: title.from, to: title.to })
		: t(`tournaments.ranking.${title.kind}Bracket`);
}

// Only a single-elimination tree has named rounds.
function columnTitle(section: BracketSection, index: number): string {
	const names: Record<number, string> = {
		1: "final",
		2: "semi",
		4: "quarter",
		8: "round_of_16",
		16: "round_of_32",
	};
	const name = names[section.columns[index].length];
	if (section.title.kind === "main" && name) {
		return t(`tournaments.matches.rounds.${name}`);
	}
	return t("tournaments.matches.round", { number: index + 1 });
}
</script>

<style scoped>
.brackets {
  display: grid;
  gap: var(--app-space-md);
  min-width: 0;
}

.empty {
  margin: 0;
  padding: var(--app-space-md);
  color: var(--app-text-muted);
  text-align: center;
}

.bracket {
  display: grid;
  gap: var(--app-space-sm);
  min-width: 0;
}

.bracket-title {
  margin: 0;
  font-size: 0.875rem;
}

.scroller {
  overflow-x: auto;
  padding-bottom: var(--app-space-sm);
}

.columns-head {
  display: flex;
  gap: 24px;
  margin-bottom: 0.5rem;
}

.column-title {
  flex-shrink: 0;
  color: var(--app-text-muted);
  font-size: 0.7rem;
  font-weight: 700;
  text-align: center;
  text-transform: uppercase;
}

.canvas {
  position: relative;
}

.links {
  position: absolute;
  inset: 0;
  fill: none;
  stroke: var(--app-text-muted);
  stroke-width: 1;
  opacity: 0.6;
}

.node {
  position: absolute;
  display: grid;
  grid-template-rows: 1fr 1fr;
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius-sm);
  background: var(--app-surface);
  font-size: 0.75rem;
  overflow: hidden;
}

.node--static {
  position: relative;
}

.node--pending {
  border-style: dashed;
}

/* Same state colors as the match list. */
.node--in_progress {
  border-color: #ea580c;
}

.node--finished {
  border-color: #16a34a;
}

.row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.35rem;
  min-width: 0;
  padding-inline: 0.5rem;
}

.row + .row {
  border-top: 1px solid var(--app-border);
}

.name--link {
  color: inherit;
  cursor: pointer;
  text-decoration: none;
}

.name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.score {
  font-variant-numeric: tabular-nums;
  font-weight: 800;
}

.row--winner {
  font-weight: 800;
}

.row--muted {
  color: var(--app-text-muted);
}

.row--mine {
  background: var(--app-primary-soft);
}

.live-dot {
  position: absolute;
  top: -0.25rem;
  right: -0.25rem;
  width: 0.5rem;
  height: 0.5rem;
  border-radius: 50%;
  background: #ea580c;
}

.third {
  display: grid;
  justify-items: start;
  gap: 0.35rem;
}
</style>
