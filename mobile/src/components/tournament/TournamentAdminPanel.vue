<template>
  <section class="admin">
    <nav class="coach-subsegments" role="tablist" :aria-label="t('tournaments.tabs.admin')">
      <div ref="sectionTrack" class="coach-subsegments-track">
        <button
          v-for="item in sections"
          :key="item.id"
          type="button"
          role="tab"
          class="coach-subsegment"
          :class="{ 'coach-subsegment--active': activeSection === item.id }"
          :aria-selected="activeSection === item.id"
          @click="selectSection(item.id)"
        >
          {{ item.label }}
        </button>
      </div>
    </nav>

    <section v-if="!championship" class="block app-card">
      <template v-if="detail.status === 'finished'">
        <p class="hint" data-cy="tournament-finished-hint">{{ t('tournaments.admin.tournamentFinished') }}</p>
      </template>
      <template v-else-if="detail.canFinish">
        <p class="hint">{{ t('tournaments.admin.finishHint') }}</p>
        <Button
          type="button"
          :label="t('tournaments.actions.finishTournament')"
          :loading="roundBusy"
          data-cy="tournament-finish"
          @click="finishTournament"
        />
      </template>
      <template v-else>
        <p class="hint">{{ t('tournaments.admin.roundHint') }}</p>
        <p v-if="superMelee" class="hint">
          {{ t('tournaments.admin.meleeProgress', { done: detail.days.length, total: meleeRounds }) }}
        </p>
        <p v-if="individualRoster && meleeMissing > 0" class="hint">
          {{ t('tournaments.errors.melee_incomplete', { count: meleeMissing }) }}
        </p>
        <p v-else-if="superMelee && meleeByes > 0" class="hint">
          {{ t('tournaments.admin.meleeByes', { count: meleeByes }) }}
        </p>
        <p v-else-if="superMelee && detail.days.length < meleeRounds" class="hint">
          {{ t('tournaments.admin.meleeReady', { count: activeMeleePlayers.length }) }}
        </p>
        <Button
          type="button"
          :label="t('tournaments.actions.generateRound')"
          :loading="roundBusy"
          :disabled="(individualRoster && meleeMissing > 0) || (superMelee && detail.days.length >= meleeRounds)"
          data-cy="tournament-generate-round"
          @click="generateRound"
        />
      </template>
    </section>

    <section v-show="activeSection === 'share'" class="block app-card">
      <MatchSharePromo
        copy-key="tournaments.public.share"
        :share-uuid="detail.publicUuid"
        :share-url="publicUrl"
      />
    </section>

    <section v-show="activeSection === 'schedule'" class="block app-card">
      <p class="hint">{{ t('tournaments.admin.scheduleHint') }}</p>
      <p class="label">{{ t('tournaments.admin.present') }}</p>
      <label v-for="team in detail.teams" :key="team.id" class="check">
        <input v-model="present[team.id]" type="checkbox" />
        <span>{{ team.name }}</span>
      </label>
      <div class="inline">
        <InputText v-model="fakeName" :placeholder="t('tournaments.fields.fakeTeam')" fluid />
        <Button type="button" outlined :label="t('tournaments.actions.add')" @click="addFake" />
      </div>
      <div v-for="(fake, index) in fakes" :key="`${fake}-${index}`" class="chip">
        <span>{{ fake }}</span>
        <Button type="button" icon="pi pi-times" text rounded @click="fakes.splice(index, 1)" />
      </div>
      <p class="label">{{ t('tournaments.admin.lanes') }}</p>
      <div class="lanes">
        <label v-for="lane in laneChoices" :key="lane" class="check">
          <input type="checkbox" :checked="!excluded.includes(lane)" @change="toggleLane(lane)" />
          <span>{{ lane }}</span>
        </label>
      </div>
      <p class="hint">{{ usable.join(', ') }}</p>
      <Button :label="t('tournaments.actions.generate')" :loading="busy" @click="generate" />
    </section>

    <section v-show="activeSection === 'teams' && individualRoster" class="teams-section">
      <header class="teams-toolbar">
        <p class="hint">{{ t('tournaments.admin.meleeCount', { count: activeMeleePlayers.length }) }}</p>
        <Button
          v-if="meleeRosterOpen"
          type="button"
          class="teams-add"
          icon="pi pi-plus"
          rounded
          :aria-label="t('tournaments.admin.addMeleePlayer')"
          :aria-expanded="showMeleeAdd"
          @click="showMeleeAdd = !showMeleeAdd"
        />
      </header>
      <p v-if="meleeMissing > 0" class="hint">{{ t('tournaments.errors.melee_incomplete', { count: meleeMissing }) }}</p>
      <p v-else-if="meleeByes > 0" class="hint">{{ t('tournaments.admin.meleeByes', { count: meleeByes }) }}</p>
      <p v-else class="hint">{{ t('tournaments.admin.meleeReady', { count: activeMeleePlayers.length }) }}</p>
      <p v-if="superMelee && meleeRosterOpen && detail.days.length > 0" class="hint">{{ t('tournaments.admin.meleeRosterFlexible') }}</p>
      <p v-else-if="superMelee && !meleeRosterOpen && detail.status !== 'finished'" class="hint">{{ t('tournaments.admin.meleeRoundOpen') }}</p>
      <p v-else-if="!meleeRosterOpen" class="hint">{{ t('tournaments.admin.meleeLocked') }}</p>
      <div v-if="meleeRosterOpen && showMeleeAdd" class="team-create app-card melee-card">
        <TournamentPlayerAdd
          :placeholder="t('tournaments.admin.players')"
          :exclude-ids="meleePlayerIds"
          @select="addMeleePlayer"
          @error="fail"
        />
      </div>
      <p v-if="activeMeleePlayers.length === 0" class="empty-teams app-card melee-card">{{ t('tournaments.admin.noMeleePlayers') }}</p>
      <ul v-else class="player-list app-card melee-card">
        <li v-for="player in sortedMeleePlayers" :key="player.id" class="player-line">
          <span class="player-name">{{ player.firstName }} {{ player.lastName }}</span>
          <span v-if="player.nickname" class="player-nick">{{ player.nickname }}</span>
          <Button
            v-if="meleeRosterOpen"
            type="button"
            icon="pi pi-times"
            text
            rounded
            :aria-label="t('tournaments.actions.remove')"
            @click="removeMeleePlayer(player.id)"
          />
        </li>
      </ul>
    </section>

    <section v-show="activeSection === 'teams' && !individualRoster" class="teams-section">
      <header class="teams-toolbar">
        <p class="hint">{{ t('tournaments.admin.playerHint') }}</p>
        <Button
          v-if="canAddTeam"
          type="button"
          class="teams-add"
          icon="pi pi-plus"
          rounded
          :aria-label="t('tournaments.admin.addTeam')"
          :aria-expanded="showCreateTeam"
          @click="showCreateTeam = !showCreateTeam"
        />
      </header>
      <p v-if="!canAddTeam" class="hint">{{ t('tournaments.admin.teamsLocked') }}</p>

      <div v-if="canAddTeam && showCreateTeam" class="team-create app-card">
        <TournamentTeamCreateForm
          :min-players-per-team="detail.minPlayersPerTeam"
          :max-players-per-team="detail.maxPlayersPerTeam"
          :exclude-ids="rosterPlayerIds"
          :show-seeding="!individualRoster"
          :seeding-locked="detail.seedingLocked"
          :title="t('tournaments.admin.addTeam')"
          :submit-label="t('tournaments.actions.save')"
          show-cancel
          :reset-key="createFormReset"
          submit-on-enter
          :loading="createTeamBusy"
          @submit="createTeamFromForm"
          @cancel="cancelCreateTeam"
          @error="fail"
        />
      </div>

      <p v-if="detail.teams.length === 0 && !showCreateTeam" class="empty-teams app-card">{{ t('tournaments.admin.noTeams') }}</p>

      <details v-for="team in sortedTeams" :key="team.id" class="team-fold app-card">
        <summary class="team-summary">
          <span class="team-summary-identity">
            <span class="team-summary-name">{{ team.name }}</span>
            <span
              v-if="!individualRoster && formatTournamentSeeding(team.seeding)"
              class="team-summary-seeding"
            >{{ formatTournamentSeeding(team.seeding) }}</span>
          </span>
          <span class="team-summary-meta">{{ t('tournaments.admin.playerCount', { count: team.players.length }) }}</span>
          <i class="pi pi-chevron-down team-chevron" aria-hidden="true" />
        </summary>
        <div class="team-body">
          <label v-if="!individualRoster" class="app-field rename-field">
            <span>{{ t('tournaments.fields.seeding') }}</span>
            <div class="rename-row">
              <InputText v-model.number="teamSeedings[team.id]" type="number" min="0" fluid :disabled="detail.seedingLocked" />
              <Button
                type="button"
                icon="pi pi-check"
                text
                rounded
                :aria-label="t('tournaments.actions.save')"
                :disabled="detail.seedingLocked"
                @click="saveSeeding(team.id)"
              />
            </div>
            <span v-if="detail.seedingLocked" class="hint">{{ t('tournaments.admin.seedingLocked') }}</span>
          </label>
          <label class="app-field rename-field">
            <span>{{ t('tournaments.fields.teamName') }}</span>
            <div class="rename-row">
              <InputText v-model="teamNames[team.id]" fluid />
              <Button type="button" icon="pi pi-check" text rounded :aria-label="t('tournaments.actions.save')" @click="renameTeam(team.id)" />
            </div>
          </label>
          <p v-if="team.players.length === 0" class="hint">{{ t('tournaments.admin.noPlayersInTeam') }}</p>
          <ul v-else class="player-list">
            <li v-for="player in team.players" :key="player.id" class="player-line">
              <span class="player-name">{{ player.firstName }} {{ player.lastName }}</span>
              <span v-if="player.nickname" class="player-nick">{{ player.nickname }}</span>
              <Button
                type="button"
                icon="pi pi-times"
                text
                rounded
                :aria-label="t('tournaments.actions.remove')"
                @click="removePlayer(team.id, player.id)"
              />
            </li>
          </ul>
          <div class="add-player">
            <span class="label">{{ t('tournaments.admin.addPlayer') }}</span>
            <TournamentPlayerAdd
              :placeholder="t('tournaments.admin.players')"
              :exclude-ids="rosterPlayerIds"
              @select="(player) => addPlayer(team.id, player.id)"
              @error="fail"
            />
          </div>
          <Button
            type="button"
            class="remove-team"
            text
            severity="danger"
            :label="t('tournaments.admin.removeTeam')"
            @click="removeTeam(team.id)"
          />
        </div>
      </details>
    </section>

    <section v-show="activeSection === 'members'" class="block app-card">
      <div class="inline">
        <InputText v-model="memberQuery" :placeholder="t('tournaments.fields.adminSearch')" fluid />
        <p v-if="!canBrowseAccounts" class="hint">{{ t('tournaments.createFlow.adminHintExact') }}</p>
        <Button type="button" outlined :label="t('tournaments.actions.search')" @click="searchMembers" />
      </div>
      <button v-for="user in memberResults" :key="user.id" type="button" class="pick" @click="addMember(user.id)">
        {{ user.email }}
      </button>
      <article v-for="member in detail.members ?? []" :key="member.userId" class="member">
        <span>{{ member.email }}</span>
        <span>{{ t('tournaments.admin.makeAdmin') }}</span>
        <Button type="button" :label="t('tournaments.actions.remove')" text @click="removeMember(member.userId)" />
      </article>
    </section>

    <section v-show="activeSection === 'playoffs'" class="block app-card">
      <p class="hint">{{ t('tournaments.admin.playoffsHint') }}</p>
      <p class="hint">{{ playoffMessage }}</p>
      <Button
        v-if="!detail.playoffsGenerated"
        :label="t('tournaments.actions.generatePlayoffs')"
        :disabled="!playoffsReady"
        @click="generatePlayoffs"
      />
    </section>

    <section v-show="activeSection === 'catchUp'" class="block app-card">
      <p class="hint">{{ t('tournaments.admin.catchUpHint') }}</p>
      <p v-if="detail.playoffsGenerated" class="hint">{{ t('tournaments.admin.catchUpBlocked') }}</p>
      <label class="app-field">
        <span>{{ t('tournaments.admin.catchUpTeam1') }}</span>
        <select v-model.number="catchUpTeam1Id" class="native-select" :disabled="detail.playoffsGenerated">
          <option :value="0">{{ t('tournaments.admin.catchUpPickTeam') }}</option>
          <option v-for="team in detail.teams" :key="team.id" :value="team.id">{{ team.name }}</option>
        </select>
      </label>
      <label class="app-field">
        <span>{{ t('tournaments.admin.catchUpTeam2') }}</span>
        <select v-model.number="catchUpTeam2Id" class="native-select" :disabled="detail.playoffsGenerated">
          <option :value="0">{{ t('tournaments.admin.catchUpPickTeam') }}</option>
          <option v-for="team in detail.teams" :key="team.id" :value="team.id">{{ team.name }}</option>
        </select>
      </label>
      <label class="app-field">
        <span>{{ t('tournaments.pdf.lane') }}</span>
        <select v-model.number="catchUpLane" class="native-select" :disabled="detail.playoffsGenerated">
          <option v-for="lane in catchUpLanes" :key="lane" :value="lane">{{ lane }}</option>
        </select>
      </label>
      <Button
        :label="t('tournaments.actions.createCatchUpMatch')"
        :loading="catchUpBusy"
        :disabled="!canCreateCatchUp"
        @click="createCatchUpMatch"
      />
    </section>

    <form v-show="activeSection === 'settings'" class="block app-card" @submit.prevent="saveSettings">
      <label class="app-field">
        <span>{{ t('tournaments.fields.name') }}</span>
        <InputText v-model="settings.name" fluid />
      </label>
      <label class="app-field">
        <span>{{ t('tournaments.fields.description') }}</span>
        <InputText v-model="settings.description" fluid />
      </label>
      <TournamentRegistrationPicker v-model="settings.registration" />
      <div v-if="!individualRoster" class="pair">
        <label class="app-field">
          <span>{{ t('tournaments.fields.minPlayers') }}</span>
          <InputText v-model.number="settings.minPlayersPerTeam" type="number" min="1" fluid />
        </label>
        <label class="app-field">
          <span>{{ t('tournaments.fields.maxPlayers') }}</span>
          <InputText v-model.number="settings.maxPlayersPerTeam" type="number" min="1" fluid />
        </label>
      </div>
      <p v-if="!individualRoster" class="hint">{{ t('tournaments.createFlow.minPlayersHint') }}</p>
      <p v-else class="hint">
        {{ detail.maxPlayersPerTeam === 3 ? t('tournaments.createFlow.triplette') : t('tournaments.createFlow.doublette') }}
        <template v-if="superMelee"> · {{ t('tournaments.createFlow.meleeRounds') }} : {{ meleeRounds }}</template>
      </p>
      <label v-if="championship" class="app-field">
        <span>{{ t('tournaments.fields.pointsWin') }}</span>
        <InputText v-model.number="settings.pointsForWin" type="number" min="0" fluid />
      </label>
      <label class="app-field">
        <span>{{ t('tournaments.createFlow.rulesLabel') }}</span>
        <Textarea v-model="settings.rules" rows="4" auto-resize :maxlength="8000" fluid />
        <span class="hint">{{ t('tournaments.createFlow.rulesHint') }}</span>
      </label>
      <label class="app-field">
        <span>{{ t('tournaments.fields.lanes') }}</span>
        <InputText v-model.number="settings.numberOfLanes" type="number" min="1" fluid />
      </label>
      <label class="app-field">
        <span>{{ t('tournaments.fields.excludedLanes') }}</span>
        <InputText v-model="settings.excludedText" fluid />
      </label>
      <Button type="submit" :label="t('tournaments.actions.save')" />
    </form>

    <section v-show="activeSection === 'settings'" class="block app-card">
      <p class="hint">{{ t('tournaments.admin.deleteHint') }}</p>
      <Button
        type="button"
        severity="danger"
        :label="t('tournaments.actions.deleteTournament')"
        :loading="deleting"
        @click="removeTournament"
      />
    </section>
  </section>
</template>

<script setup lang="ts">
import Button from "primevue/button";
import InputText from "primevue/inputtext";
import Textarea from "primevue/textarea";
import { computed, nextTick, reactive, ref, watch } from "vue";
import { userCanBrowseAccounts } from "../../models/UserRole";
import { useAuthStore } from "../../stores/auth";
import { useI18n } from "vue-i18n";
import { useRouter } from "vue-router";
import type { Player } from "../../models/Player";
import type { TournamentDetail } from "../../models/TournamentDetail";
import { usesIndividualRoster } from "../../models/TournamentFormat";
import {
	DEFAULT_TOURNAMENT_REGISTRATION,
	type TournamentRegistration,
} from "../../models/TournamentRegistration";
import { tournamentsService } from "../../services/tournaments";
import { useToast } from "primevue/usetoast";
import { meleePlayersMissing, meleeRoundScored, meleeSittingOut } from "../../utils/meleeRoster";
import { tournamentErrorMessage } from "../../utils/tournamentError";
import {
	parseLaneNumbers,
	usableLaneNumbers,
} from "../../utils/tournamentLanes";
import { formatTournamentSeeding } from "../../utils/tournamentSeeding";
import MatchSharePromo from "../match/MatchSharePromo.vue";
import { buildTournamentPublicUrl } from "../../utils/buildTournamentPublicUrl";
import TournamentPlayerAdd from "./TournamentPlayerAdd.vue";
import TournamentRegistrationPicker from "./TournamentRegistrationPicker.vue";
import TournamentTeamCreateForm from "./TournamentTeamCreateForm.vue";

type AdminSection =
	| "share"
	| "schedule"
	| "teams"
	| "members"
	| "playoffs"
	| "settings"
	| "catchUp";

const props = defineProps<{ detail: TournamentDetail }>();
const emit = defineEmits<{
	updated: [detail: TournamentDetail];
	failed: [message: string];
	showMatches: [];
}>();

const { t, te } = useI18n();
const auth = useAuthStore();
const canBrowseAccounts = computed(() => userCanBrowseAccounts(auth.user));
const router = useRouter();
const toast = useToast();
const sectionTrack = ref<HTMLElement | null>(null);
const activeSection = ref<AdminSection>("share");
const publicUrl = computed(() => buildTournamentPublicUrl(props.detail.publicUuid));
const busy = ref(false);
const deleting = ref(false);
const roundBusy = ref(false);
const catchUpBusy = ref(false);
const catchUpTeam1Id = ref(0);
const catchUpTeam2Id = ref(0);
const catchUpLane = ref(1);
const showCreateTeam = ref(false);
const showMeleeAdd = ref(false);
const createFormReset = ref(0);
const createTeamBusy = ref(false);
const present = reactive<Record<number, boolean>>({});
const teamNames = reactive<Record<number, string>>({});
const teamSeedings = reactive<Record<number, number>>({});
const fakeName = ref("");
const fakes = ref<string[]>([]);
const excluded = ref<number[]>([]);
const memberQuery = ref("");
const memberResults = ref<{ id: number; email: string }[]>([]);
const settings = reactive({
	name: "",
	description: "",
	minPlayersPerTeam: 2,
	maxPlayersPerTeam: 3,
	pointsForWin: 1,
	numberOfLanes: 8,
	excludedText: "",
	startsAt: "",
	endsAt: "",
	rules: "",
	registration: DEFAULT_TOURNAMENT_REGISTRATION as TournamentRegistration,
	slovakGroupCount: 1,
	slovakTeamsPerGroup: 8,
	slovakQualifiersPerGroup: 4,
	slovakDistribution: "fixed_seeding" as "fixed_seeding" | "random",
});

const championship = computed(() => false);
const individualRoster = computed(() => usesIndividualRoster(props.detail.format));
const superMelee = computed(() => props.detail.format === "super_melee");
const meleeRounds = computed(() => Number(props.detail.stages[0]?.settings.rounds ?? 0));
const activeMeleePlayers = computed(() =>
	props.detail.meleePlayers.filter((player) => player.withdrawn !== true),
);
const meleeMissing = computed(() =>
	individualRoster.value
		? meleePlayersMissing(activeMeleePlayers.value.length, props.detail.maxPlayersPerTeam)
		: 0,
);
const meleeByes = computed(() =>
	superMelee.value
		? meleeSittingOut(activeMeleePlayers.value.length, props.detail.maxPlayersPerTeam)
		: 0,
);
const meleeRosterOpen = computed(() => {
	if (!individualRoster.value || props.detail.status === "finished") {
		return false;
	}
	if (superMelee.value) {
		const lastDay = props.detail.days[props.detail.days.length - 1];
		return lastDay === undefined || meleeRoundScored(lastDay);
	}
	return props.detail.days.length === 0;
});
const meleeRosterStarted = computed(
	() => superMelee.value && props.detail.days.length > 0,
);
const meleePlayerIds = computed(() => activeMeleePlayers.value.map((player) => player.id));
const sortedMeleePlayers = computed(() =>
	[...activeMeleePlayers.value].sort(comparePlayersByName),
);
const sortedTeams = computed(() =>
	[...props.detail.teams]
		.map((team) => ({
			...team,
			players: [...team.players].sort(comparePlayersByName),
		}))
		.sort((left, right) => {
			const byTeam = left.name.localeCompare(right.name, "fr", { sensitivity: "base" });
			if (byTeam !== 0) {
				return byTeam;
			}
			const leftPlayer = left.players[0];
			const rightPlayer = right.players[0];
			if (!leftPlayer && !rightPlayer) {
				return 0;
			}
			if (!leftPlayer) {
				return 1;
			}
			if (!rightPlayer) {
				return -1;
			}
			return comparePlayersByName(leftPlayer, rightPlayer);
		}),
);

function comparePlayersByName(
	left: { lastName: string; firstName: string },
	right: { lastName: string; firstName: string },
): number {
	const last = left.lastName.localeCompare(right.lastName, "fr", { sensitivity: "base" });
	if (last !== 0) {
		return last;
	}
	return left.firstName.localeCompare(right.firstName, "fr", { sensitivity: "base" });
}
const sections = computed(() => {
	const items = [
		{ id: "share" as const, label: t("tournaments.admin.shareTab") },
		{ id: "schedule" as const, label: t("tournaments.admin.schedule") },
		{
			id: "teams" as const,
			label: individualRoster.value
				? t("tournaments.admin.playerList")
				: t("tournaments.admin.teams"),
		},
		{ id: "members" as const, label: t("tournaments.admin.members") },
		{ id: "playoffs" as const, label: t("tournaments.admin.playoffs") },
		{ id: "settings" as const, label: t("tournaments.admin.settings") },
		{ id: "catchUp" as const, label: t("tournaments.admin.catchUp") },
	];
	if (championship.value) {
		return items;
	}
	return items.filter(
		(item) =>
			item.id === "share" ||
			item.id === "teams" ||
			item.id === "members" ||
			item.id === "settings",
	);
});

watch(
	() => props.detail,
	(detail) => {
		for (const team of detail.teams) {
			if (present[team.id] === undefined) {
				present[team.id] = true;
			}
			teamNames[team.id] = team.customName ?? "";
			teamSeedings[team.id] = team.seeding ?? 0;
		}
		excluded.value = [...detail.excludedLaneNumbers];
		settings.name = detail.name;
		settings.description = detail.description ?? "";
		settings.minPlayersPerTeam = detail.minPlayersPerTeam;
		settings.maxPlayersPerTeam = detail.maxPlayersPerTeam;
		settings.pointsForWin = detail.pointsForWin;
		settings.numberOfLanes = detail.numberOfLanes;
		settings.excludedText = detail.excludedLaneNumbers.join(", ");
		settings.startsAt = detail.startsAt ?? "";
		settings.endsAt = detail.endsAt ?? "";
		settings.rules = detail.rules ?? "";
		settings.registration = detail.registration;
	},
	{ immediate: true },
);

watch(activeSection, () => {
	void scrollActiveSection();
});

const laneChoices = computed(() => {
	const upper = Math.max(
		props.detail.numberOfLanes + excluded.value.length + 4,
		...excluded.value,
		1,
	);
	return Array.from({ length: upper }, (_, index) => index + 1);
});
const usable = computed(() =>
	usableLaneNumbers(props.detail.numberOfLanes, excluded.value),
);
const catchUpLanes = computed(() =>
	usableLaneNumbers(
		props.detail.numberOfLanes,
		props.detail.excludedLaneNumbers,
	),
);
const canCreateCatchUp = computed(
	() =>
		!props.detail.playoffsGenerated &&
		catchUpTeam1Id.value > 0 &&
		catchUpTeam2Id.value > 0 &&
		catchUpTeam1Id.value !== catchUpTeam2Id.value &&
		catchUpLanes.value.includes(catchUpLane.value),
);

watch(
	catchUpLanes,
	(lanes) => {
		if (lanes.length > 0 && !lanes.includes(catchUpLane.value)) {
			catchUpLane.value = lanes[0];
		}
	},
	{ immediate: true },
);

const canAddTeam = computed(
	() => props.detail.status !== "finished" && props.detail.days.length === 0,
);
const championshipDays = computed(() =>
	props.detail.days.filter((day) => day.phase === "championship"),
);
const playoffsReady = computed(
	() =>
		championshipDays.value.length > 0 &&
		championshipDays.value.every((day) => day.status === "closed"),
);
const playoffMessage = computed(() => {
	if (props.detail.playoffsGenerated) {
		return t("tournaments.admin.playoffsDone");
	}
	return playoffsReady.value
		? t("tournaments.admin.playoffsReady")
		: t("tournaments.admin.playoffsWaiting");
});

function selectSection(id: AdminSection): void {
	activeSection.value = id;
}

async function scrollActiveSection(): Promise<void> {
	await nextTick();
	const active = sectionTrack.value?.querySelector<HTMLElement>(
		".coach-subsegment--active",
	);
	active?.scrollIntoView({
		inline: "center",
		block: "nearest",
		behavior: "smooth",
	});
}

function fail(error: unknown): void {
	emit("failed", tournamentErrorMessage(error, t, te));
}

function addFake(): void {
	const name = fakeName.value.trim();
	if (name !== "") {
		fakes.value.push(name);
		fakeName.value = "";
	}
}

function toggleLane(lane: number): void {
	excluded.value = excluded.value.includes(lane)
		? excluded.value.filter((item) => item !== lane)
		: [...excluded.value, lane].sort((left, right) => left - right);
}

async function createCatchUpMatch(): Promise<void> {
	if (!canCreateCatchUp.value) {
		return;
	}
	catchUpBusy.value = true;
	try {
		emit(
			"updated",
			await tournamentsService.createCatchUpMatch(props.detail.id, {
				team1Id: catchUpTeam1Id.value,
				team2Id: catchUpTeam2Id.value,
				laneNumber: catchUpLane.value,
			}),
		);
	} catch (error) {
		fail(error);
	} finally {
		catchUpBusy.value = false;
	}
}

async function finishTournament(): Promise<void> {
	roundBusy.value = true;
	try {
		emit("updated", await tournamentsService.finish(props.detail.id));
		toast.add({
			severity: "success",
			summary: t("tournaments.admin.tournamentFinished"),
			life: 2500,
		});
	} catch (error) {
		fail(error);
	} finally {
		roundBusy.value = false;
	}
}

async function generateRound(): Promise<void> {
	roundBusy.value = true;
	try {
		emit("updated", await tournamentsService.generateRound(props.detail.id));
		toast.add({
			severity: "success",
			summary: t("tournaments.admin.roundGenerated"),
			life: 2500,
		});
		emit("showMatches");
	} catch (error) {
		fail(error);
	} finally {
		roundBusy.value = false;
	}
}

async function generate(): Promise<void> {
	busy.value = true;
	try {
		emit(
			"updated",
			await tournamentsService.generateDay(props.detail.id, {
				absentTeamIds: props.detail.teams
					.filter((team) => present[team.id] === false)
					.map((team) => team.id),
				fakeTeamNames: fakes.value,
				excludedLaneNumbers: excluded.value,
			}),
		);
		fakes.value = [];
	} catch (error) {
		fail(error);
	} finally {
		busy.value = false;
	}
}

const rosterPlayerIds = computed(() =>
	props.detail.teams.flatMap((team) => team.players.map((player) => player.id)),
);

function cancelCreateTeam(): void {
	showCreateTeam.value = false;
	createFormReset.value += 1;
}

async function createTeamFromForm(payload: {
	name: string;
	players: Player[];
	seeding: number | null;
}): Promise<void> {
	createTeamBusy.value = true;
	try {
		emit(
			"updated",
			await tournamentsService.createTeam(
				props.detail.id,
				payload.name,
				payload.players.map((player) => player.id),
				individualRoster.value ? null : payload.seeding ?? 0,
			),
		);
		cancelCreateTeam();
	} catch (error) {
		fail(error);
	} finally {
		createTeamBusy.value = false;
	}
}

function meleePlayerName(player: { firstName: string; lastName: string; nickname?: string }): string {
	const name = `${player.firstName} ${player.lastName}`.trim();
	if (name !== "") {
		return name;
	}
	return player.nickname?.trim() || "";
}

async function addMeleePlayer(player: Player): Promise<void> {
	if (
		meleeRosterStarted.value &&
		!window.confirm(
			t("tournaments.admin.confirmAddMeleePlayer", { name: meleePlayerName(player) }),
		)
	) {
		return;
	}
	try {
		emit("updated", await tournamentsService.addMeleePlayer(props.detail.id, player.id));
		showMeleeAdd.value = false;
	} catch (error) {
		fail(error);
	}
}

async function removeMeleePlayer(playerId: number): Promise<void> {
	const player = activeMeleePlayers.value.find((item) => item.id === playerId);
	if (
		meleeRosterStarted.value &&
		!window.confirm(
			t("tournaments.admin.confirmRemoveMeleePlayer", {
				name: player ? meleePlayerName(player) : "",
			}),
		)
	) {
		return;
	}
	try {
		emit("updated", await tournamentsService.removeMeleePlayer(props.detail.id, playerId));
	} catch (error) {
		fail(error);
	}
}

async function addPlayer(teamId: number, playerId: number): Promise<void> {
	try {
		emit(
			"updated",
			await tournamentsService.addPlayer(props.detail.id, teamId, playerId),
		);
	} catch (error) {
		fail(error);
	}
}

async function removePlayer(teamId: number, playerId: number): Promise<void> {
	try {
		emit(
			"updated",
			await tournamentsService.removePlayer(props.detail.id, teamId, playerId),
		);
	} catch (error) {
		fail(error);
	}
}

async function saveSeeding(teamId: number): Promise<void> {
	const seeding = teamSeedings[teamId];
	if (!Number.isInteger(seeding) || seeding < 0) {
		return;
	}
	try {
		emit("updated", await tournamentsService.updateSeeding(props.detail.id, teamId, seeding));
	} catch (error) {
		fail(error);
	}
}

async function renameTeam(teamId: number): Promise<void> {
	const name = teamNames[teamId]?.trim() ?? "";
	try {
		emit(
			"updated",
			await tournamentsService.renameTeam(props.detail.id, teamId, name),
		);
	} catch (error) {
		fail(error);
	}
}

async function removeTournament(): Promise<void> {
	if (!window.confirm(t("tournaments.admin.confirmDelete", { name: props.detail.name }))) {
		return;
	}
	deleting.value = true;
	try {
		await tournamentsService.delete(props.detail.id);
		await router.push({ name: "tournaments" });
	} catch (error) {
		fail(error);
	} finally {
		deleting.value = false;
	}
}

async function removeTeam(teamId: number): Promise<void> {
	try {
		emit(
			"updated",
			await tournamentsService.deleteTeam(props.detail.id, teamId),
		);
	} catch (error) {
		fail(error);
	}
}

async function searchMembers(): Promise<void> {
	try {
		memberResults.value = await tournamentsService.searchUsers(
			memberQuery.value,
		);
	} catch (error) {
		fail(error);
	}
}

async function addMember(userId: number): Promise<void> {
	try {
		emit(
			"updated",
			await tournamentsService.addMember(props.detail.id, userId, true),
		);
		memberResults.value = [];
		memberQuery.value = "";
	} catch (error) {
		fail(error);
	}
}

async function removeMember(userId: number): Promise<void> {
	try {
		emit(
			"updated",
			await tournamentsService.removeMember(props.detail.id, userId),
		);
	} catch (error) {
		fail(error);
	}
}

async function generatePlayoffs(): Promise<void> {
	try {
		emit("updated", await tournamentsService.generatePlayoffs(props.detail.id));
	} catch (error) {
		fail(error);
	}
}

async function saveSettings(): Promise<void> {
	try {
		emit(
			"updated",
			await tournamentsService.update(props.detail.id, {
				name: settings.name.trim(),
				description: settings.description.trim() || null,
				minPlayersPerTeam: settings.minPlayersPerTeam,
				maxPlayersPerTeam: settings.maxPlayersPerTeam,
				pointsForWin: settings.pointsForWin,
				pointsForDraw: props.detail.pointsForDraw,
				drawsAllowed: false,
				numberOfLanes: settings.numberOfLanes,
				excludedLaneNumbers: parseLaneNumbers(settings.excludedText),
				startsAt: settings.startsAt || null,
				endsAt: settings.endsAt || null,
				rules: settings.rules.trim() || null,
				registration: settings.registration,
			}),
		);
	} catch (error) {
		fail(error);
	}
}
</script>

<style scoped>
.admin {
  display: grid;
  gap: var(--app-space-sm);
  min-width: 0;
}

.coach-subsegments {
  min-width: 0;
}

.coach-subsegments-track {
  display: flex;
  gap: 0.375rem;
  overflow-x: auto;
  padding: 0.125rem 0.125rem 0.25rem;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: none;
}

.coach-subsegments-track::-webkit-scrollbar {
  display: none;
}

.coach-subsegment {
  flex: 0 0 auto;
  min-height: 2rem;
  padding: 0.375rem 0.75rem;
  border: 1px solid var(--app-border);
  border-radius: 999px;
  background: var(--app-surface);
  color: var(--app-text-muted);
  font-size: 0.75rem;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
}

.coach-subsegment--active {
  border-color: var(--app-primary);
  background: var(--app-primary-soft);
  color: var(--app-primary-dark);
}

.block {
  display: grid;
  gap: var(--app-space-sm);
  padding: var(--app-space-md);
}

.native-select {
  width: 100%;
  min-height: var(--app-touch-min);
  padding: 0.5rem 0.65rem;
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius-sm);
  background: var(--app-surface);
  color: var(--app-text);
  font-size: 1rem;
}

.hint,
.label {
  margin: 0;
  color: var(--app-text-muted);
  font-size: 0.8125rem;
}

.inline,
.chip,
.check,
.member,
.player-line,
.team header {
  display: flex;
  gap: var(--app-space-sm);
  align-items: center;
  justify-content: space-between;
}

.pair {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--app-space-sm);
}

.lanes {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem 0.8rem;
}

.pick {
  min-height: var(--app-touch-min);
  text-align: left;
}

.team,
.member {
  padding-top: var(--app-space-sm);
  border-top: 1px solid var(--app-border);
}

.teams-section {
  display: grid;
  gap: var(--app-space-sm);
  min-width: 0;
}

.teams-toolbar {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--app-space-sm);
}

.teams-toolbar .hint {
  flex: 1;
  margin: 0;
}

.teams-toolbar :deep(.teams-add.p-button) {
  flex-shrink: 0;
  width: 2.75rem !important;
  height: 2.75rem !important;
  min-width: 2.75rem !important;
  min-height: 2.75rem !important;
  padding: 0 !important;
  border-radius: 50% !important;
  background: var(--app-primary) !important;
  border-color: var(--app-primary) !important;
  color: var(--app-on-primary) !important;
}

.team-create,
.team-fold,
.empty-teams {
  padding: 0;
  overflow: hidden;
}

.team-create.melee-card,
.player-list.melee-card,
.empty-teams.melee-card {
  padding: var(--app-space-md);
}

.team-create-title {
  margin: 0;
  padding: var(--app-space-sm) var(--app-space-md) 0;
  font-weight: 700;
}

.team-create-body,
.team-body {
  display: grid;
  gap: var(--app-space-sm);
  padding: var(--app-space-sm) var(--app-space-md) var(--app-space-md);
}

.team-create-actions {
  display: flex;
  justify-content: flex-end;
  gap: var(--app-space-sm);
}

.team-summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--app-space-sm);
  min-height: var(--app-touch-min);
  padding: var(--app-space-sm) var(--app-space-md);
  font-weight: 700;
  cursor: pointer;
  list-style: none;
}

.team-summary::-webkit-details-marker {
  display: none;
}

.team-summary-identity {
  display: flex;
  align-items: baseline;
  gap: 0.35rem;
  flex: 1;
  min-width: 0;
}

.team-summary-name {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.team-summary-seeding {
  flex-shrink: 0;
  font-weight: 700;
}

.team-summary-meta {
  flex-shrink: 0;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--app-text-muted);
}

.team-chevron {
  flex-shrink: 0;
  font-size: 0.75rem;
  color: var(--app-text-muted);
  transition: transform 0.15s ease;
}

.team-fold[open] .team-chevron {
  transform: rotate(180deg);
}

.team-fold[open] .team-summary {
  border-bottom: 1px solid var(--app-border);
}

.rename-row {
  display: flex;
  align-items: center;
  gap: var(--app-space-xs);
}

.player-list {
  margin: 0;
  padding: 0;
  list-style: none;
  display: grid;
  gap: 0;
}

.player-line {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 0.15rem var(--app-space-sm);
  align-items: center;
  padding: 0.5rem 0;
  border-bottom: 1px solid var(--app-border);
}

.player-line:last-child {
  border-bottom: none;
}

.player-name {
  grid-column: 1;
  font-weight: 600;
  font-size: 0.875rem;
}

.player-nick {
  grid-column: 1;
  font-size: 0.75rem;
  color: var(--app-text-muted);
}

.player-line :deep(.p-button) {
  grid-column: 2;
  grid-row: 1 / span 2;
}

.add-player {
  display: grid;
  gap: var(--app-space-xs);
  padding-top: var(--app-space-sm);
  border-top: 1px solid var(--app-border);
}

.remove-team {
  justify-self: start;
  margin-top: var(--app-space-xs);
}

.empty-teams {
  margin: 0;
  padding: var(--app-space-md);
  text-align: center;
  color: var(--app-text-muted);
}
</style>
