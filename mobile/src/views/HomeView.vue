<template>
  <AppPage>
    <section v-if="draft" class="resume-card app-card">
      <h3 class="resume-title">{{ t('matches.resume.title') }}</h3>
      <p class="resume-message">{{ t('matches.resume.message') }}</p>
      <p class="resume-score">
        {{ t('matches.resume.score', { scoreA: currentScore.scoreA, scoreB: currentScore.scoreB }) }}
      </p>
      <div class="resume-actions">
        <Button :label="t('matches.resume.continue')" icon="pi pi-play" @click="resume" />
        <Button
          :label="t('matches.resume.abandon')"
          severity="secondary"
          outlined
          @click="abandonDialog = true"
        />
      </div>
    </section>

    <Dialog
      v-model:visible="abandonDialog"
      :modal="true"
      :header="t('matches.resume.abandonTitle')"
      class="abandon-dialog"
    >
      <div class="abandon-content">
        <p>{{ t('matches.resume.abandonMessage') }}</p>
        <div class="abandon-actions">
          <Button
            :label="t('matches.resume.abandonCancel')"
            severity="secondary"
            outlined
            @click="abandonDialog = false"
          />
          <Button
            :label="t('matches.resume.abandonConfirm')"
            severity="danger"
            icon="pi pi-trash"
            @click="confirmAbandon"
          />
        </div>
      </div>
    </Dialog>

    <div class="welcome-card app-card">
      <div class="brand-row">
        <AppLogo size="sm" />
        <div>
          <h2 class="app-section-title">{{ t('app.title') }}</h2>
          <p class="app-section-subtitle">{{ t('home.welcome') }}</p>
        </div>
      </div>
      <p v-if="auth.user" class="connected">{{ t('home.connectedAs', { email: auth.user.email }) }}</p>
      <div v-if="auth.user && auth.user.emailVerified === false" class="verify-banner">
        <p>{{ t('auth.verify.banner') }}</p>
        <Button
          :label="t('auth.verify.resend')"
          size="small"
          outlined
          :disabled="auth.loading"
          @click="onResendVerification"
        />
        <Message v-if="verifyNotice" :severity="verifyNoticeSeverity">{{ verifyNotice }}</Message>
      </div>
    </div>

    <AppUpdateRecommendedBanner />

    <section class="primary-actions">
      <button
        v-if="todayTournaments.length > 0"
        type="button"
        class="player-day-cta"
        data-cy="home-player-day"
        @click="goPlayerDay"
      >
        <span class="player-day-cta-icon" aria-hidden="true">
          <i class="pi pi-flag" />
          <span class="player-day-badge">{{ todayTournaments.length > 1 ? todayTournaments.length : '!' }}</span>
        </span>
        <span class="player-day-cta-text">
          <strong>{{ t('home.actions.playerDay') }}</strong>
          <small>{{ playerDayHint }}</small>
        </span>
        <i class="pi pi-chevron-right player-day-cta-arrow" aria-hidden="true" />
      </button>
      <button type="button" class="new-match-cta" data-cy="home-new-match" @click="goNewMatch">
        <span class="new-match-cta-icon" aria-hidden="true">
          <i class="pi pi-plus" />
        </span>
        <span class="new-match-cta-text">
          <strong>{{ t('home.actions.newMatch') }}</strong>
          <small>{{ t('matches.create.subtitle') }}</small>
        </span>
        <i class="pi pi-chevron-right new-match-cta-arrow" aria-hidden="true" />
      </button>
    </section>

    <section class="quick-section">
      <h3 class="section-label">{{ t('home.quickActions') }}</h3>
      <div class="quick-grid">
        <button type="button" class="quick-item app-card" @click="goShooting">
          <i class="pi pi-bullseye" aria-hidden="true" />
          <span>{{ t('home.actions.shooting') }}</span>
        </button>
        <button type="button" class="quick-item app-card" @click="goTraining">
          <i class="pi pi-flag" aria-hidden="true" />
          <span>{{ t('home.actions.training') }}</span>
        </button>
        <button
          v-if="ownPlayerId !== null"
          type="button"
          class="quick-item app-card"
          data-cy="home-my-record"
          @click="goMyRecord"
        >
          <i class="pi pi-trophy" aria-hidden="true" />
          <span>{{ t('home.actions.myRecord') }}</span>
        </button>
        <button type="button" class="quick-item app-card" @click="goGuidelines">
          <i class="pi pi-book" aria-hidden="true" />
          <span>{{ t('doc.title') }}</span>
        </button>
        <button
          v-if="pendingValidationCount > 0"
          type="button"
          class="quick-item app-card quick-item--validation"
          @click="goPendingValidation"
        >
          <span class="quick-icon-wrap">
            <i class="pi pi-question-circle" aria-hidden="true" />
            <span class="pending-badge">{{ pendingValidationCount }}</span>
          </span>
          <span>{{ t('validation.menu') }}</span>
        </button>
        <button type="button" class="quick-item app-card" @click="goSettings">
          <i class="pi pi-cog" aria-hidden="true" />
          <span>{{ t('home.actions.settings') }}</span>
        </button>
        <button
          v-if="isAdmin"
          type="button"
          class="quick-item app-card"
          @click="goAdmin"
        >
          <i class="pi pi-shield" aria-hidden="true" />
          <span>{{ t('home.actions.admin') }}</span>
        </button>
        <button type="button" class="quick-item app-card" @click="toggleLanguageMenu">
          <i class="pi pi-language" aria-hidden="true" />
          <span>{{ t('home.language') }} · {{ currentLanguage }}</span>
        </button>
        <button type="button" class="quick-item app-card quick-item--danger" @click="onLogout">
          <i class="pi pi-sign-out" aria-hidden="true" />
          <span>{{ t('home.actions.logout') }}</span>
        </button>
      </div>
      <Menu ref="languageMenu" :model="languageItems" popup />
    </section>
  </AppPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import Menu from 'primevue/menu'
import Message from 'primevue/message'
import { useI18n } from 'vue-i18n'
import { useLocaleSwitcher } from '../composables/useLocaleSwitcher'
import { useRouter } from 'vue-router'
import AppPage from '../components/layout/AppPage.vue'
import AppLogo from '../components/layout/AppLogo.vue'
import AppUpdateRecommendedBanner from '../components/AppUpdateRecommendedBanner.vue'
import { draftScore, useMatchDraftResume } from '../composables/useMatchDraftResume'
import { useIsAdmin } from '../composables/useIsAdmin'
import { useOwnPlayerId } from '../composables/useOwnPlayerId'
import { useAuthStore } from '../stores/auth'
import { matchesService } from '../services/matches'
import { tournamentsService } from '../services/tournaments'
import type { PlayerTournamentDaySummary } from '../dto/tournament/PlayerTournamentDayResponse'

const { t } = useI18n()
const { currentLanguage, languageItems } = useLocaleSwitcher()
const router = useRouter()
const auth = useAuthStore()
const isAdmin = useIsAdmin()
const ownPlayerId = useOwnPlayerId()
const { draft, resume, abandon } = useMatchDraftResume()
const verifyNotice = ref('')
const verifyNoticeSeverity = ref<'success' | 'error'>('success')
const abandonDialog = ref(false)

const pendingValidationCount = computed(() => auth.user?.pendingValidationCount ?? 0)
const todayTournaments = ref<PlayerTournamentDaySummary[]>([])
const playerDayHint = computed(() => {
  if (todayTournaments.value.length === 1) {
    return todayTournaments.value[0].name
  }
  return t('home.playerDayMany', { count: todayTournaments.value.length })
})

const currentScore = computed(() => {
  if (!draft.value) return { scoreA: 0, scoreB: 0 }
  return draftScore(draft.value)
})

/** The draft is the only copy of an ongoing match: losing it must be explicit. */
function confirmAbandon(): void {
  abandon()
  abandonDialog.value = false
}

function goShooting(): void {
  router.push({ name: 'shootingHome' })
}
function goTraining(): void {
  router.push({ name: 'trainingHome' })
}
function goMyRecord(): void {
  router.push({ name: 'playerRecord', params: { id: ownPlayerId.value } })
}
function goSettings(): void {
  router.push({ name: 'settings' })
}
function goPendingValidation(): void {
  router.push({ name: 'pendingValidation' })
}
function goAdmin(): void {
  router.push({ name: 'adminHome' })
}
function goNewMatch(): void {
  router.push({ name: 'newMatch' })
}
function goPlayerDay(): void {
  if (todayTournaments.value.length === 1) {
    router.push({ name: 'tournamentPlayerDay', params: { id: todayTournaments.value[0].id } })
    return
  }
  router.push({ name: 'tournamentDayChoice' })
}
function goGuidelines(): void {
  router.push({ name: 'guidelines' })
}

function onLogout(): void {
  auth.logout()
  router.push({ name: 'login' })
}

async function onResendVerification(): Promise<void> {
  verifyNotice.value = ''
  const ok = await auth.resendVerification()
  if (ok) {
    verifyNoticeSeverity.value = 'success'
    verifyNotice.value = t('auth.verify.resent')
    return
  }
  verifyNoticeSeverity.value = 'error'
  verifyNotice.value = auth.lastError ? t(auth.lastError) : t('auth.errors.generic')
}

const languageMenu = ref()

function toggleLanguageMenu(event: Event) {
  languageMenu.value.toggle(event)
}

async function refreshPendingCount(): Promise<void> {
  if (!auth.user?.playerId) {
    return
  }
  try {
    const count = await matchesService.getPendingValidationCount()
    if (auth.user) {
      auth.user = { ...auth.user, pendingValidationCount: count }
    }
  } catch {
    // Non-blocking: badge falls back to last known count from /auth/me
  }
}

async function refreshTodayTournaments(): Promise<void> {
  try {
    todayTournaments.value = await tournamentsService.listToday()
  } catch {
    todayTournaments.value = []
  }
}

onMounted(() => {
  void refreshPendingCount()
  void refreshTodayTournaments()
})
</script>

<style scoped>
.welcome-card {
  padding: var(--app-space-lg);
  display: grid;
  gap: var(--app-space-sm);
}

.brand-row {
  display: flex;
  align-items: center;
  gap: var(--app-space-md);
}

.connected {
  margin: 0;
  font-size: 0.875rem;
  color: var(--app-text-muted);
}

.verify-banner {
  display: grid;
  gap: var(--app-space-sm);
  margin-top: var(--app-space-sm);
}

.verify-banner p {
  margin: 0;
  font-size: 0.875rem;
}

.section-label {
  margin: 0 0 var(--app-space-sm);
  font-size: 0.8125rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--app-text-subtle);
}

.primary-actions {
  margin-bottom: var(--app-space-md);
  display: grid;
  gap: var(--app-space-sm);
}

.player-day-cta {
  width: 100%;
  display: flex;
  align-items: center;
  gap: var(--app-space-md);
  padding: var(--app-space-md) var(--app-space-lg);
  border: none;
  border-radius: var(--app-radius);
  background: linear-gradient(160deg, #c2410c, #9a3412);
  color: #fff;
  box-shadow: var(--app-shadow-md);
  cursor: pointer;
  font: inherit;
  text-align: left;
  transition: transform 0.12s ease, box-shadow 0.12s ease;
}

.player-day-cta:active {
  transform: scale(0.99);
}

.player-day-cta-icon {
  position: relative;
  width: 2.75rem;
  height: 2.75rem;
  flex: 0 0 2.75rem;
  display: grid;
  place-items: center;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.18);
}

.player-day-cta-icon i {
  font-size: 1.25rem;
  font-weight: 700;
}

.player-day-badge {
  position: absolute;
  top: -0.3rem;
  right: -0.35rem;
  min-width: 1.2rem;
  height: 1.2rem;
  padding: 0 0.28rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 999px;
  background: #dc2626;
  color: #fff;
  font-size: 0.7rem;
  font-weight: 800;
  line-height: 1;
  box-shadow: 0 0 0 2px #9a3412;
  animation: player-day-pulse 1.6s ease-in-out infinite;
}

@keyframes player-day-pulse {
  0%,
  100% {
    transform: scale(1);
  }
  50% {
    transform: scale(1.12);
  }
}

.player-day-cta-text {
  flex: 1;
  min-width: 0;
  display: grid;
  gap: 0.125rem;
}

.player-day-cta-text strong {
  font-size: 1.0625rem;
  font-weight: 800;
  letter-spacing: -0.01em;
}

.player-day-cta-text small {
  font-size: 0.8125rem;
  font-weight: 500;
  opacity: 0.92;
  line-height: 1.3;
}

.player-day-cta-arrow {
  flex: 0 0 auto;
  font-size: 0.875rem;
  opacity: 0.85;
}

.new-match-cta {
  width: 100%;
  display: flex;
  align-items: center;
  gap: var(--app-space-md);
  padding: var(--app-space-md) var(--app-space-lg);
  border: none;
  border-radius: var(--app-radius);
  background: linear-gradient(160deg, var(--app-primary), var(--app-primary-dark));
  color: var(--app-on-primary);
  box-shadow: var(--app-shadow-md);
  cursor: pointer;
  font: inherit;
  text-align: left;
  transition: transform 0.12s ease, box-shadow 0.12s ease;
}

.new-match-cta:active {
  transform: scale(0.99);
}

.new-match-cta-icon {
  width: 2.75rem;
  height: 2.75rem;
  flex: 0 0 2.75rem;
  display: grid;
  place-items: center;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.18);
}

.new-match-cta-icon i {
  font-size: 1.25rem;
  font-weight: 700;
}

.new-match-cta-text {
  flex: 1;
  min-width: 0;
  display: grid;
  gap: 0.125rem;
}

.new-match-cta-text strong {
  font-size: 1.0625rem;
  font-weight: 800;
  letter-spacing: -0.01em;
}

.new-match-cta-text small {
  font-size: 0.8125rem;
  font-weight: 500;
  opacity: 0.9;
  line-height: 1.3;
}

.new-match-cta-arrow {
  flex: 0 0 auto;
  font-size: 0.875rem;
  opacity: 0.85;
}

.quick-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--app-space-sm);
}

.quick-item {
  min-height: 5.5rem;
  padding: var(--app-space-md);
  display: grid;
  gap: var(--app-space-sm);
  justify-items: center;
  align-content: center;
  text-align: center;
  border: none;
  cursor: pointer;
  font: inherit;
  color: var(--app-text);
  transition: transform 0.12s ease, box-shadow 0.12s ease;
}

.quick-item i {
  font-size: 1.25rem;
  color: var(--app-primary);
}

.quick-item span {
  font-size: 0.8125rem;
  font-weight: 600;
  line-height: 1.25;
}

.quick-item:active {
  transform: scale(0.98);
}

.quick-item--danger i {
  color: #c24141;
}

.quick-item--validation .quick-icon-wrap {
  position: relative;
  display: inline-grid;
}

.pending-badge {
  position: absolute;
  top: -0.35rem;
  right: -0.55rem;
  min-width: 1.125rem;
  height: 1.125rem;
  padding: 0 0.25rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 999px;
  background: #dc2626;
  color: #fff;
  font-size: 0.625rem;
  font-weight: 700;
  line-height: 1;
}

.resume-card {
  padding: var(--app-space-md);
  display: grid;
  gap: var(--app-space-sm);
  margin-bottom: var(--app-space-sm);
  border: 1px solid var(--app-primary-border, #86efac);
  background: var(--app-primary-soft, #ecfdf3);
}

.resume-title {
  margin: 0;
  font-size: 1rem;
  font-weight: 700;
}

.resume-message {
  margin: 0;
  font-size: 0.875rem;
  color: var(--app-text-muted);
}

.resume-score {
  margin: 0;
  font-size: 1.25rem;
  font-weight: 800;
  letter-spacing: -0.02em;
}

.resume-actions {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--app-space-sm);
}

.abandon-content {
  display: grid;
  gap: var(--app-space-md);
}

.abandon-content p {
  margin: 0;
  line-height: 1.45;
  color: var(--app-text-muted);
}

.abandon-actions {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--app-space-sm);
}
</style>
