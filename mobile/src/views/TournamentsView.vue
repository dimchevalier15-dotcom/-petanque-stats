<template>
  <AppPage>
    <PageHeader :title="t('tournaments.title')" :subtitle="t('tournaments.subtitle')" :show-back="false" />

    <Button
      v-if="canCreate"
      class="create-tournament-btn w-full"
      @click="router.push({ name: 'tournamentCreate' })"
    >
      <i class="pi pi-plus create-tournament-btn-icon" aria-hidden="true" />
      <span class="create-tournament-btn-text">{{ t('tournaments.create') }}</span>
    </Button>

    <p v-if="loading" class="app-section-subtitle">{{ t('tournaments.loading') }}</p>
    <Message v-else-if="error" severity="error">{{ error }}</Message>
    <p v-else-if="tournaments.length === 0" class="empty app-card">{{ t('tournaments.empty') }}</p>

    <button
      v-for="tournament in tournaments"
      :key="tournament.id"
      type="button"
      class="tournament-card app-card"
      @click="router.push({ name: 'tournamentDetail', params: { id: tournament.id } })"
    >
      <span class="tournament-name">{{ tournament.name }}</span>
      <span class="tournament-meta">
        <span class="status">{{ t(`tournaments.status.${tournament.status}`) }}</span>
        <span v-if="period(tournament)">{{ period(tournament) }}</span>
      </span>
      <i class="pi pi-chevron-right" aria-hidden="true" />
    </button>
  </AppPage>
</template>

<script setup lang="ts">
import Button from "primevue/button";
import Message from "primevue/message";
import { computed, onMounted, ref } from "vue";
import { useI18n } from "vue-i18n";
import { useRouter } from "vue-router";
import AppPage from "../components/layout/AppPage.vue";
import PageHeader from "../components/layout/PageHeader.vue";
import type { TournamentSummary } from "../models/TournamentSummary";
import { userCanCreateTournaments } from "../models/UserRole";
import { tournamentsService } from "../services/tournaments";
import { useAuthStore } from "../stores/auth";
import { tournamentErrorMessage } from "../utils/tournamentError";

const { t, te } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const canCreate = computed(() => userCanCreateTournaments(auth.user));
const tournaments = ref<TournamentSummary[]>([]);
const loading = ref(true);
const error = ref("");

onMounted(async () => {
	try {
		tournaments.value = await tournamentsService.list();
	} catch (caught) {
		error.value = tournamentErrorMessage(caught, t, te);
	} finally {
		loading.value = false;
	}
});

function period(tournament: TournamentSummary): string {
	if (tournament.startsAt && tournament.endsAt) {
		return `${tournament.startsAt} – ${tournament.endsAt}`;
	}
	return tournament.startsAt ?? tournament.endsAt ?? "";
}
</script>

<style scoped>
.create-tournament-btn:deep(.p-button) {
  text-decoration: none;
}

.create-tournament-btn-icon {
  text-decoration: none;
}

.create-tournament-btn-text {
  text-decoration: underline;
  text-underline-offset: 0.15em;
}

.empty {
  margin: 0;
  padding: var(--app-space-md);
}

.tournament-card {
  display: grid;
  grid-template-columns: 1fr auto;
  grid-template-areas: 'name chevron' 'meta chevron';
  gap: 0.25rem var(--app-space-sm);
  align-items: center;
  width: 100%;
  padding: var(--app-space-md);
  text-align: left;
  color: inherit;
  cursor: pointer;
}

.tournament-name {
  grid-area: name;
  font-weight: 700;
}

.tournament-meta {
  grid-area: meta;
  display: flex;
  flex-wrap: wrap;
  gap: var(--app-space-sm);
  color: var(--app-text-muted);
  font-size: 0.8125rem;
}

.status {
  color: var(--app-primary);
  font-weight: 700;
}

.tournament-card i {
  grid-area: chevron;
  color: var(--app-text-subtle);
}
</style>
