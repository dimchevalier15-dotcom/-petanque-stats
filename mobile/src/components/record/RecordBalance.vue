<template>
  <span class="balance">
    <span class="won">{{ t("playerRecord.balanceWon", { count: won }) }}</span>
    <span class="separator"> / </span>
    <span class="lost">{{ t("playerRecord.balanceLost", { count: lost }) }}</span>
  </span>
</template>

<script setup lang="ts">
import { useI18n } from "vue-i18n";

defineProps<{ won: number; lost: number }>();

const { t } = useI18n();
</script>

<style scoped>
.balance {
  font-size: 0.75rem;
  font-weight: 700;
  white-space: nowrap;
}

.won {
  color: var(--app-success-text);
}

.lost {
  color: var(--app-danger-text);
}

.separator {
  color: var(--app-text-subtle);
  white-space: pre;
}
</style>
