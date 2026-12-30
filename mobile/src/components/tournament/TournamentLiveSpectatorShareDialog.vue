<template>
  <Dialog
    :visible="visible"
    modal
    :header="t('tournaments.matchActions.followLiveDialogTitle')"
    :dismissable-mask="true"
    class="live-spectator-share-dialog"
    @update:visible="$emit('update:visible', $event)"
  >
    <p class="live-spectator-share-hint">{{ t('tournaments.matchActions.followLiveDialogHint') }}</p>
    <InputText v-if="url" :model-value="url" readonly class="live-spectator-share-url" />
    <a
      v-if="qrDataUrl && url"
      class="live-spectator-share-qr"
      :href="url"
      target="_blank"
      rel="noopener noreferrer"
      :aria-label="t('tournaments.matchActions.followLiveQrAria')"
    >
      <img
        :src="qrDataUrl"
        width="176"
        height="176"
        alt=""
        aria-hidden="true"
      />
      <span class="live-spectator-share-qr-caption">{{ t('tournaments.matchActions.followLiveQrCaption') }}</span>
    </a>
  </Dialog>
</template>

<script setup lang="ts">
import QRCode from 'qrcode'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
  visible: boolean
  url: string
}>()

defineEmits<{
  'update:visible': [value: boolean]
}>()

const { t } = useI18n()
const qrDataUrl = ref<string | null>(null)

watch(
  () => props.url,
  async (url) => {
    if (!url) {
      qrDataUrl.value = null
      return
    }
    try {
      qrDataUrl.value = await QRCode.toDataURL(url, {
        width: 176,
        margin: 1,
        color: { dark: '#0f172a', light: '#ffffff' },
      })
    } catch {
      qrDataUrl.value = null
    }
  },
  { immediate: true },
)
</script>

<style scoped>
.live-spectator-share-hint {
  margin: 0 0 var(--app-space-sm);
  font-size: 0.875rem;
  line-height: 1.45;
  color: var(--app-text-muted);
}

.live-spectator-share-url {
  width: 100%;
  font-size: 0.75rem;
  margin-bottom: var(--app-space-md);
}

.live-spectator-share-qr {
  display: grid;
  justify-items: center;
  gap: 0.35rem;
  margin: 0 auto;
  width: fit-content;
  padding: 0.5rem;
  border-radius: var(--app-radius-lg);
  background: #fff;
  border: 1px solid var(--app-border);
  text-decoration: none;
}

.live-spectator-share-qr img {
  display: block;
}

.live-spectator-share-qr-caption {
  font-size: 0.75rem;
  font-weight: 700;
  color: var(--app-text-muted);
}
</style>