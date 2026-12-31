<template>
  <AppPage>
    <PageHeader :title="t('admin.tournamentAdmins.title')" :back-to="{ name: 'adminHome' }" />

    <section class="form-card app-card">
      <p class="hint">{{ t('admin.tournamentAdmins.hint') }}</p>

      <label class="app-field">
        <span>{{ t('admin.tournamentAdmins.fields.tournament') }}</span>
        <TournamentNameAutocomplete
          :placeholder="t('admin.tournamentAdmins.placeholders.tournament')"
          :empty-label="t('admin.tournamentAdmins.emptyTournament')"
          @select="onTournamentSelect"
        />
        <p v-if="tournament" class="selection">{{ tournament.name }}</p>
      </label>

      <label class="app-field">
        <span>{{ t('admin.tournamentAdmins.fields.user') }}</span>
        <TournamentUserAutocomplete
          :placeholder="t('tournaments.fields.adminSearch')"
          :empty-label="t('tournaments.createFlow.adminEmpty')"
          @select="onUserSelect"
        />
        <p v-if="user" class="selection">{{ user.email }}</p>
      </label>

      <Message v-if="formError" severity="error">{{ formError }}</Message>
      <Message v-if="successMessage" severity="success">{{ successMessage }}</Message>

      <Button
        type="button"
        class="w-full"
        :label="t('admin.tournamentAdmins.actions.grant')"
        :loading="submitting"
        :disabled="!tournament || !user"
        @click="grantAdmin"
      />
    </section>
  </AppPage>
</template>

<script setup lang="ts">
import Button from 'primevue/button'
import Message from 'primevue/message'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppPage from '../components/layout/AppPage.vue'
import PageHeader from '../components/layout/PageHeader.vue'
import TournamentNameAutocomplete from '../components/tournament/TournamentNameAutocomplete.vue'
import TournamentUserAutocomplete from '../components/tournament/TournamentUserAutocomplete.vue'
import type { TournamentSearchResponse } from '../dto/tournament/TournamentSearchResponse'
import type { TournamentUserSearchResponse } from '../dto/tournament/TournamentUserSearchResponse'
import { tournamentsService } from '../services/tournaments'
import { tournamentErrorMessage } from '../utils/tournamentError'

const { t, te } = useI18n()

const tournament = ref<TournamentSearchResponse | null>(null)
const user = ref<TournamentUserSearchResponse | null>(null)
const submitting = ref(false)
const formError = ref('')
const successMessage = ref('')

function onTournamentSelect(value: TournamentSearchResponse): void {
	tournament.value = value
	formError.value = ''
	successMessage.value = ''
}

function onUserSelect(value: TournamentUserSearchResponse): void {
	user.value = value
	formError.value = ''
	successMessage.value = ''
}

async function grantAdmin(): Promise<void> {
	if (!tournament.value || !user.value) {
		return
	}
	formError.value = ''
	successMessage.value = ''
	submitting.value = true
	try {
		await tournamentsService.addMember(tournament.value.id, user.value.id, true)
		successMessage.value = t('admin.tournamentAdmins.success', {
			email: user.value.email,
			tournament: tournament.value.name,
		})
		user.value = null
	} catch (error) {
		formError.value = tournamentErrorMessage(error, t, te)
	} finally {
		submitting.value = false
	}
}
</script>

<style scoped>
.form-card {
  padding: var(--app-space-lg);
  display: grid;
  gap: var(--app-space-md);
}

.hint {
  margin: 0;
  font-size: 0.875rem;
  color: var(--app-text-muted);
  line-height: 1.45;
}

.selection {
  margin: 0;
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--app-primary);
}

.w-full {
  width: 100%;
}
</style>