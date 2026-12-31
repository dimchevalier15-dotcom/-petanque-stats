<template>
  <aside v-if="visible" class="invite app-card" data-cy="tournament-account-invite">
    <span class="invite-icon" aria-hidden="true"><i class="pi pi-user-plus" /></span>
    <div class="invite-body">
      <p class="invite-title">{{ t('tournaments.public.invite.title') }}</p>
      <p class="invite-text">{{ t('tournaments.public.invite.text') }}</p>
      <div class="invite-actions">
        <RouterLink class="invite-primary" :to="{ name: 'register', query }">
          {{ t('tournaments.public.invite.register') }}
        </RouterLink>
        <RouterLink class="invite-secondary" :to="{ name: 'login', query }">
          {{ t('tournaments.public.invite.login') }}
        </RouterLink>
      </div>
    </div>
    <button
      type="button"
      class="invite-close"
      :aria-label="t('tournaments.public.invite.dismiss')"
      @click="dismiss"
    >
      <i class="pi pi-times" aria-hidden="true" />
    </button>
  </aside>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { useI18n } from "vue-i18n";
import { RouterLink, useRoute } from "vue-router";
import { useAuthStore } from "../../stores/auth";

const DISMISS_KEY = "tournament_account_invite_dismissed_at";
// Closed means left alone for a week, not forever.
const DISMISS_MS = 7 * 24 * 60 * 60 * 1000;

const { t } = useI18n();
const route = useRoute();
const auth = useAuthStore();

const dismissed = ref(
	Date.now() - Number(localStorage.getItem(DISMISS_KEY) ?? 0) < DISMISS_MS,
);
const visible = computed(() => !auth.isAuthenticated && !dismissed.value);
// Brings the spectator back to this tournament once signed in.
const query = computed(() => ({ redirect: route.fullPath }));

function dismiss(): void {
	localStorage.setItem(DISMISS_KEY, String(Date.now()));
	dismissed.value = true;
}
</script>

<style scoped>
.invite {
  display: flex;
  align-items: flex-start;
  gap: var(--app-space-sm);
  margin-bottom: var(--app-space-sm);
  padding: var(--app-space-sm) var(--app-space-sm) var(--app-space-sm) var(--app-space-md);
}

.invite-icon {
  padding-top: 0.125rem;
  color: var(--p-primary-color);
}

.invite-body {
  flex: 1;
  min-width: 0;
}

.invite-title,
.invite-text {
  margin: 0;
  line-height: 1.4;
}

.invite-title {
  font-size: 0.875rem;
  font-weight: 700;
}

.invite-text {
  font-size: 0.8125rem;
  color: var(--app-text-muted);
}

.invite-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  column-gap: var(--app-space-md);
  margin-top: var(--app-space-xs);
  font-size: 0.8125rem;
  font-weight: 600;
}

.invite-actions a {
  display: inline-flex;
  align-items: center;
  min-height: 2.25rem;
  text-decoration: none;
}

.invite-primary {
  padding: 0 0.875rem;
  border-radius: 999px;
  background: var(--p-primary-color);
  color: var(--p-primary-contrast-color);
}

.invite-secondary {
  color: var(--p-primary-color);
}

.invite-close {
  width: 2rem;
  height: 2rem;
  border: 0;
  background: none;
  color: var(--app-text-muted);
  cursor: pointer;
}
</style>
