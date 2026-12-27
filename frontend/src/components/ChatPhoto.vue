<template>
  <div ref="frame" class="photo-frame">
    <v-dialog v-if="photo" v-model="open" :aria-label="t('chat.photo')" max-width="1050">
      <template #activator="{ props: activator }">
        <button v-bind="activator" :aria-label="t('chat.viewPhoto')" class="photo-button" type="button">
          <img alt="" :src="photo" @load="$emit('resize')">
        </button>
      </template>
      <v-card class="pa-2">
        <v-btn
          :aria-label="t('map.close')"
          class="align-self-end"
          icon="mdi-close"
          variant="text"
          @click="open = false"
        />
        <img :alt="t('chat.photo')" class="photo-full" :src="photo">
      </v-card>
    </v-dialog>
    <v-btn v-else-if="failed" prepend-icon="mdi-image-off-outline" variant="tonal" @click="load">
      {{ t('map.retry') }}
    </v-btn>
    <div v-else :aria-label="t('chat.photo')" class="photo-placeholder" role="img"><v-icon icon="mdi-image-outline" /></div>
  </div>
</template>

<script setup>
  import { onBeforeUnmount, onMounted, ref } from 'vue'
  import { privateFile } from '@/components/handover/api'
  import { useLocale } from '@/stores/locale'

  const props = defineProps({ url: { type: String, required: true } })
  defineEmits(['resize'])
  const { t } = useLocale()
  const frame = ref(null)
  const photo = ref(null)
  const failed = ref(false)
  const open = ref(false)
  const controller = new AbortController()
  let observer

  async function load () {
    failed.value = false
    try {
      photo.value = await privateFile(props.url, 'image/jpeg', null, controller.signal)
    } catch {
      if (!controller.signal.aborted) failed.value = true
    }
  }

  onMounted(() => {
    observer = new IntersectionObserver(([entry]) => {
      if (!entry.isIntersecting) return
      observer.disconnect()
      load()
    }, { rootMargin: '100px' })
    observer.observe(frame.value)
  })

  onBeforeUnmount(() => {
    observer?.disconnect()
    controller.abort()
    if (photo.value) URL.revokeObjectURL(photo.value)
  })
</script>

<style scoped>
.photo-frame { max-width: 100%; }
.photo-button { display: block; border-radius: 12px; overflow: hidden; }
.photo-button img { display: block; max-width: 100%; max-height: 260px; object-fit: contain; }
.photo-full { max-width: 100%; max-height: 78dvh; object-fit: contain; }
.photo-placeholder { display: grid; place-items: center; width: min(220px, 42vw); min-height: 100px; color: var(--er-text-muted); background: var(--er-bg-soft); border-radius: 12px; }
</style>
