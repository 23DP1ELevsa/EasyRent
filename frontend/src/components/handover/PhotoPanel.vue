<template>
  <div class="photo-panel">
    <div v-if="editable" class="photo-form">
      <div class="photo-counter">
        <b>{{ h.photos }}</b>
        <span>{{ ownCount }} / {{ limit }}</span>
      </div>
      <v-select
        v-model="category"
        :disabled="busy"
        hide-details
        :items="state.schema.categories.map(value => ({ value, title: photoTitle(value) }))"
        :label="h.category"
        variant="outlined"
      />
      <small v-if="category === 'dashboard'">{{ h.dashboardHint }}</small>
      <div v-if="ownCount < limit || replace" class="photo-actions">
        <v-btn color="primary" :disabled="busy" prepend-icon="mdi-camera-outline" @click="camera.click()">{{ h.capture }}</v-btn>
        <v-btn
          color="primary"
          :disabled="busy"
          prepend-icon="mdi-image-outline"
          variant="tonal"
          @click="files.click()"
        >{{ h.gallery }}</v-btn>
      </div>
      <p v-else>{{ h.photoLimit }}</p>
      <input
        ref="camera"
        accept="image/*"
        capture="environment"
        hidden
        type="file"
        @change="choose"
      >
      <input
        ref="files"
        :accept="VEHICLE_PHOTO_ACCEPT"
        hidden
        type="file"
        @change="choose"
      >
      <p v-if="failure" class="text-error" role="alert">{{ failure }}</p>
      <v-btn v-if="replace" :disabled="busy" variant="text" @click="closePreview">{{ t('identity.cancel') }}</v-btn>
    </div>

    <small>{{ h.unverified }}</small>
    <p v-if="photos.length === 0 && !editable">{{ h.noPhotos }}</p>
    <div class="gallery">
      <figure v-for="photo in photos" :key="photo.id">
        <button v-if="images[photo.id]" class="thumb" type="button" @click="zoom = photo">
          <img :alt="photo.description || h[photo.category]" :src="images[photo.id]">
          <v-icon icon="mdi-magnify-plus-outline" />
        </button>
        <v-alert v-else-if="images[photo.id] === false" density="compact" type="error" variant="tonal">
          {{ h.failed }} <v-btn variant="text" @click="load(photo)">{{ t('rental.retry') }}</v-btn>
        </v-alert>
        <v-skeleton-loader v-else type="image" />
        <figcaption>
          <b>{{ h[photo.category] }}</b>
          <small>{{ t('signing.' + photo.role) }}</small>
          <p v-if="photo.location">{{ photo.location }}</p>
          <p v-if="photo.description">{{ photo.description }}</p>
          <div v-if="editable && photo.role === state.role" class="photo-actions">
            <v-btn
              color="primary"
              :disabled="busy"
              size="small"
              variant="text"
              @click="replacing(photo)"
            >{{ h.replace }}</v-btn>
            <v-btn
              color="error"
              :disabled="busy"
              size="small"
              variant="text"
              @click="remove(photo)"
            >{{ h.remove }}</v-btn>
          </div>
        </figcaption>
      </figure>
    </div>
    <v-dialog v-if="zoom" max-width="1050" model-value @update:model-value="zoom = null">
      <v-card>
        <v-btn
          :aria-label="t('map.close')"
          class="align-self-end"
          icon="mdi-close"
          variant="text"
          @click="zoom = null"
        />
        <div class="detail-scroll">
          <button
            :aria-label="h.preview"
            class="zoom"
            :class="{ enlarged }"
            type="button"
            @click="enlarged = !enlarged"
          >
            <img :alt="photoTitle(zoom.category)" :src="images[zoom.id]">
          </button>
        </div>
        <v-card-text class="photo-detail">
          {{ [h[zoom.category], zoom.location, zoom.description].filter(Boolean).join(' · ') }}
          <small>SHA-256 · {{ zoom.sha256 }}</small>
        </v-card-text>
      </v-card>
    </v-dialog>
    <v-dialog
      v-if="preview"
      max-width="540"
      model-value
      :persistent="busy"
      scrollable
      @update:model-value="closePreview"
    >
      <v-card class="photo-preview">
        <v-card-text>
          <h3>{{ photoTitle(category) }}</h3>
          <img :alt="h[category]" :src="preview">
          <v-text-field
            v-if="category === 'damage'"
            v-model="location"
            :disabled="busy"
            hide-details
            :label="h.where + ' *'"
            maxlength="120"
            variant="outlined"
          />
          <v-textarea
            v-model="description"
            :disabled="busy"
            hide-details
            :label="h.description + (category === 'damage' ? ' *' : '')"
            maxlength="350"
            rows="2"
            variant="outlined"
          />
          <p v-if="failure" class="text-error" role="alert">{{ failure }}</p>
          <div v-if="progress !== null" role="status">
            {{ h.upload }} · {{ progress }}%
            <v-progress-linear color="primary" :model-value="progress" />
          </div>
        </v-card-text>
        <v-card-actions>
          <v-btn :disabled="busy" variant="text" @click="closePreview">{{ t('identity.cancel') }}</v-btn>
          <v-btn
            color="primary"
            :disabled="incomplete"
            :loading="busy"
            variant="flat"
            @click="upload"
          >{{ replace ? h.replace : h.upload }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
  import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
  import { prepareVehiclePhoto, VEHICLE_PHOTO_ACCEPT } from '@/utils/vehiclePhotoUpload'
  import { useUnsavedChanges } from '../useUnsavedChanges'
  import { privateFile } from './api'
  import { useHandoverLocale } from './locale'

  const props = defineProps({
    state: { type: Object, required: true },
    base: { type: String, required: true },
    change: { type: Function, default: null },
    editable: Boolean,
    busy: Boolean,
  })
  const { t, h } = useHandoverLocale()
  const photos = computed(() => props.state.inspection?.photos || [])
  const ownCount = computed(() => photos.value.filter(p => p.role === props.state.role).length)
  const limit = props.state.role === 'iznomatajs' ? 12 : 8
  const camera = ref(null)
  const files = ref(null)
  const category = ref(props.state.role === 'nomnieks' ? 'damage' : props.state.schema.categories[0])
  const location = ref('')
  const description = ref('')
  const progress = ref(null)
  const preview = ref('')
  const confirmDiscard = useUnsavedChanges(() => Boolean(preview.value))
  async function closePreview () {
    if (!props.busy && await confirmDiscard()) reset()
  }
  const replace = ref(null)
  const zoom = ref(null)
  const enlarged = ref(false)
  watch(zoom, () => {
    enlarged.value = false
  })
  const photoTitle = key => key === 'damage' ? h.value.damagePhoto : h.value[key]
  const failure = ref('')
  const images = reactive({})
  const lifetime = new AbortController()
  const incomplete = computed(() => category.value === 'damage' && (!description.value.trim() || !location.value.trim()))
  let file

  async function load (photo) {
    images[photo.id] = null
    try {
      images[photo.id] = await privateFile(props.base + '/foto/' + photo.id, 'image/jpeg', photo.sha256, lifetime.signal)
    } catch {
      images[photo.id] = false
    }
  }

  watch(photos, list => {
    for (const id of Object.keys(images)) {
      if (list.some(p => String(p.id) === id)) continue
      URL.revokeObjectURL(images[id])
      delete images[id]
    }
    for (const photo of list) {
      if (!(photo.id in images)) load(photo)
    }
  }, { immediate: true })

  function reset () {
    if (preview.value) URL.revokeObjectURL(preview.value)
    preview.value = ''
    file = null
    replace.value = null
    location.value = ''
    description.value = ''
    failure.value = ''
    progress.value = null
  }

  function replacing (photo) {
    reset()
    replace.value = photo.id
    category.value = photo.category
    description.value = photo.description || ''
    location.value = photo.location || ''
    files.value.closest('.photo-panel').scrollIntoView({ block: 'start' })
  }

  async function choose (event) {
    const selected = event.target.files[0]
    event.target.value = ''
    if (!selected) return
    failure.value = ''
    try {
      file = await prepareVehiclePhoto(selected, { maxSide: 2048, maxBytes: 2 * 1024 ** 2, qualities: [0.94, 0.9, 0.85, 0.8] })
      if (!lifetime.signal.aborted) preview.value = URL.createObjectURL(file)
    } catch {
      failure.value = h.value.photoError
    }
  }

  async function upload () {
    if (incomplete.value || !file) return
    const data = new FormData()
    data.set('file', file)
    data.set('category', category.value)
    if (replace.value) data.set('id', replace.value)
    if (category.value === 'damage') data.set('location', location.value)
    data.set('description', description.value)
    progress.value = 0
    const success = await props.change('upload', data, value => {
      progress.value = value
    })
    if (!success) {
      failure.value = h.value.failed
      progress.value = null
      return
    }
    if (!replace.value && category.value !== 'damage') {
      const taken = new Set(photos.value.filter(p => p.role === props.state.role).map(p => p.category))
      category.value = props.state.schema.categories.find(key => !taken.has(key)) || category.value
    }
    reset()
  }

  async function remove (photo) {
    if (window.confirm(h.value.remove + ' · ' + h.value[photo.category] + '?')) {
      reset()
      await props.change('remove', { id: photo.id })
    }
  }

  onBeforeUnmount(() => {
    lifetime.abort()
    reset()
    for (const url of Object.values(images)) if (url) URL.revokeObjectURL(url)
  })
</script>

<style scoped>
.photo-panel, .photo-form, .photo-preview .v-card-text { display:grid; grid-template-columns:minmax(0,1fr); gap:12px; }
.photo-form, figure { background:var(--er-bg-soft); border-radius:var(--er-radius-md); }
.photo-form, figcaption { padding:14px; }
.photo-counter, .photo-actions { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:6px; }
.photo-actions > * { flex:1 1 auto; }
.photo-actions .v-btn { min-height:40px; }
.gallery { display:grid; gap:12px; grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr)); }
figure { margin:0; overflow:hidden; }
.thumb { position:relative; width:100%; display:block; }
.thumb i { position:absolute; right:8px; bottom:8px; border-radius:50%; padding:16px; background:#162533aa; color:white; }
img { display:block; width:100%; object-fit:contain; }
.thumb img { height:180px; background:#111c25; }
.detail-scroll { overflow:auto; max-height:66dvh; }
.zoom { width:100%; cursor:zoom-in; }
.zoom img { max-height:65dvh; }
.zoom.enlarged { width:max-content; cursor:zoom-out; }
.zoom.enlarged img { width:auto; max-height:none; max-width:none; }
.photo-preview img { max-height:32dvh; }
.photo-preview .v-card-actions { flex-wrap:wrap; justify-content:space-evenly; }
small { display:block; color:var(--er-text-muted); }
.photo-detail, figcaption { overflow-wrap:anywhere; }
</style>
