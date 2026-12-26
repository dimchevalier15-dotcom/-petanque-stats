<template>
  <header ref="header" class="page-header">
    <div class="leading">
      <Button
        v-if="showBack"
        icon="pi pi-arrow-left"
        text
        rounded
        class="back-btn"
        :aria-label="t('nav.back')"
        @click="onBack"
      />
    </div>
    <div class="titles">
      <h1 class="title">{{ title }}</h1>
      <p v-if="subtitle" class="subtitle">{{ subtitle }}</p>
    </div>
    <div class="trailing">
      <slot name="actions" />
    </div>
  </header>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter, type RouteLocationRaw } from 'vue-router'
import Button from 'primevue/button'

const props = withDefaults(
  defineProps<{
    title: string
    subtitle?: string
    showBack?: boolean
    backTo?: RouteLocationRaw
  }>(),
  { showBack: true },
)

const { t } = useI18n()
const router = useRouter()

// Lets other sticky elements sit right below this header, whatever its height.
const header = ref<HTMLElement | null>(null)
const HEIGHT_VAR = '--app-page-header-offset'
let observer: ResizeObserver | undefined

onMounted(() => {
  const element = header.value
  if (!element) {
    return
  }
  observer = new ResizeObserver(() => {
    document.documentElement.style.setProperty(HEIGHT_VAR, `${element.offsetHeight}px`)
  })
  observer.observe(element)
})

onBeforeUnmount(() => {
  observer?.disconnect()
  document.documentElement.style.removeProperty(HEIGHT_VAR)
})

function onBack() {
  if (props.backTo) {
    router.push(props.backTo)
    return
  }
  router.back()
}
</script>

<style scoped>
.page-header {
  position: sticky;
  top: 0;
  z-index: 20;
  display: grid;
  grid-template-columns: 2.5rem 1fr 2.5rem;
  align-items: center;
  gap: var(--app-space-sm);
  min-height: var(--app-header-h);
  padding: var(--app-space-sm) var(--app-space-lg);
  background: var(--app-header-bg);
  color: var(--app-header-text);
  border-bottom: 1px solid var(--app-border);
}

.leading,
.trailing {
  display: flex;
  align-items: center;
}

.titles {
  min-width: 0;
  text-align: center;
}

.title {
  margin: 0;
  font-size: 1rem;
  font-weight: 700;
  letter-spacing: -0.01em;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.subtitle {
  margin: 0.125rem 0 0;
  font-size: 0.75rem;
  color: var(--app-header-muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.back-btn {
  color: var(--app-header-text);
}
</style>
