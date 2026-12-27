<template>
  <IdentityDialog v-if="identityOpen" context="listing" @close="identityOpen = false" />
  <RentalDialog
    :is-mobile="isMobile"
    :model-value="isOpen"
    :return-focus="editing ? '' : returnFocus"
    :style="dialogViewportStyle"
    :title="previewing ? t('listing.preview') : editing ? copy.editVehicleTitle : copy.addVehicle"
    width="680"
    @update:model-value="close"
  >
    <v-alert
      v-if="error"
      class="mb-3"
      density="compact"
      type="error"
      variant="tonal"
    >{{ error }}</v-alert>
    <div v-if="uploadProgress !== null" class="mb-3" role="status">
      <p class="text-caption">{{ t(uploadProgress < 100 ? 'vehiclePhotos.uploading' : 'vehiclePhotos.savingUpload', { percent: uploadProgress }) }}</p>
      <v-progress-linear :aria-label="t('vehiclePhotos.uploadLabel')" color="primary" :indeterminate="uploadProgress === 100" :model-value="uploadProgress" />
    </div>
    <div v-if="isOpen" v-show="!previewing" class="vehicle-editor">
      <v-alert
        v-if="notice"
        class="editor-status mb-3"
        density="compact"
        type="info"
        variant="tonal"
      >{{ notice }}</v-alert>
      <VehicleFields v-model="form" :type-options="typeOptions" />
      <section class="editor-photos">
        <VehiclePhotos
          ref="photoEditor"
          v-if="editing"
          :key="editing.transportlidzeklis_id"
          :draft="isDraft"
          :vehicle-id="editing.transportlidzeklis_id"
          @busy="photosBusy = $event"
          @changed="emit('changed', { quiet: true })"
          @loaded="savedPhotos = $event"
        />
        <template v-else>
          <h3 class="text-subtitle-2 font-weight-bold">{{ t('vehiclePhotos.title') }}</h3>
          <p class="text-caption text-medium-emphasis mb-2">{{ t('listing.photoHint') }}</p>
          <VehiclePhotoPicker
            v-model="newPhotos"
            v-model:primary="primaryPhoto"
            v-model:processing="photosBusy"
            :disabled="saving"
            select-primary
          />
        </template>
      </section>
      <div class="editor-actions">
        <v-btn
          v-if="editing"
          color="error"
          :disabled="busy"
          variant="text"
          @click="confirmDelete = true"
        >{{ copy.delete }}</v-btn>
        <v-btn v-if="isPublished" :disabled="busy" variant="tonal" @click="save('neaktivs', { visibilityOnly: true })">{{ t('listing.hide') }}</v-btn>
        <v-btn :disabled="busy" variant="tonal" @click="openPreview">{{ t('listing.preview') }}</v-btn>
        <v-btn color="primary" :disabled="photosBusy" :loading="saving" @click="save(currentStatus)">
          {{ isDraft ? t('listing.saveDraft') : copy.save }}
        </v-btn>
      </div>
    </div>
    <template v-if="previewing">
      <RentalVehicleCard
        :available="previewAvailable"
        can-reserve
        :details="buildVehicleDetails(previewVehicle)"
        preview
        :preview-photos="previewPhotos"
        :provider="previewProvider"
        :show-details="false"
        :vehicle="previewVehicle"
      />
      <div class="editor-actions mt-4">
        <v-btn :disabled="saving" variant="tonal" @click="backToEdit">{{ t('listing.backToEdit') }}</v-btn>
        <v-btn color="primary" :loading="saving" @click="save('pieejams', { publishing: !isPublished })">
          {{ isPublished ? copy.save : currentStatus === 'neaktivs' ? t('listing.republish') : t('listing.publish') }}
        </v-btn>
      </div>
    </template>
  </RentalDialog>

  <v-dialog v-model="confirmDelete" max-width="420" :persistent="saving">
    <v-card class="rental-dialog__card">
      <v-card-title class="font-weight-bold text-wrap">{{ copy.deleteVehicleTitle }}</v-card-title>
      <v-divider />
      <v-card-text>{{ copy.deleteVehicleConfirm }}</v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn :disabled="saving" variant="text" @click="confirmDelete = false">{{ copy.cancel }}</v-btn>
        <v-btn color="error" :loading="saving" @click="deleteVehicle">{{ copy.delete }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { computed, onBeforeUnmount, ref } from 'vue'
  import { useUnsavedChanges } from '@/components/useUnsavedChanges'
  import IdentityDialog from '@/components/IdentityDialog.vue'
  import RentalDialog from '@/components/RentalDialog.vue'
  import RentalVehicleCard from '@/components/RentalVehicleCard.vue'
  import VehicleFields from '@/components/VehicleFields.vue'
  import VehiclePhotoPicker from '@/components/VehiclePhotoPicker.vue'
  import VehiclePhotos from '@/components/VehiclePhotos.vue'
  import { apiFetch, getStoredUser } from '@/services/auth'
  import { useLoadingState } from '@/stores/loading'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { localFields } from '@/utils/calendar'
  import { depositFields, depositPayload, inputCents } from '@/utils/deposit'
  import { discountRuleErrors, pricingFields, pricingPayload } from '@/utils/rentalPricing'
  import { useVehicleLabels } from '@/utils/vehicleLabels'

  const props = defineProps({
    providerId: { type: Number, required: true },
    transportItems: { type: Array, required: true },
    typeOptions: { type: Array, required: true },
    isMobile: Boolean,
    returnFocus: { type: String, default: '' },
    dialogViewportStyle: { type: Object, default: undefined },
  })
  const providerDialog = defineModel({ type: Boolean, default: false })
  const emit = defineEmits(['changed'])
  const { t } = useLocale()
  const { buildVehicleDetails, listingNotice } = useVehicleLabels()
  const { notifySuccess } = useNotifications()
  const copy = computed(() => t('map'))
  const identityOpen = ref(false)
  const previewing = ref(false)
  const saving = ref(false)
  const uploadProgress = ref(null)
  const photosBusy = ref(false)
  const error = ref('')
  const editing = ref(null)
  const newPhotos = ref([])
  const primaryPhoto = ref(0)
  const savedPhotos = ref(null)
  const photoEditor = ref(null)
  const localPhotos = ref([])
  const confirmDelete = ref(false)
  const form = ref(vehicleForm())
  const originalForm = ref(JSON.stringify(form.value))

  const isOpen = computed(() => providerDialog.value || !!editing.value)
  const confirmDiscard = useUnsavedChanges(() => isOpen.value && (newPhotos.value.length > 0 || photoEditor.value?.dirty || JSON.stringify(form.value) !== originalForm.value))
  const currentStatus = computed(() => editing.value?.statuss || 'draft')
  const isDraft = computed(() => currentStatus.value === 'draft')
  const isPublished = computed(() => currentStatus.value === 'pieejams')
  const busy = computed(() => saving.value || photosBusy.value)
  const latest = computed(() => props.transportItems.find(vehicle => vehicle.transportlidzeklis_id === editing.value?.transportlidzeklis_id) || editing.value)
  const notice = computed(() => latest.value?.moderation_hidden_at
    ? t('listing.moderated')
    : editing.value && listingNotice({
      ...form.value,
      photos_count: savedPhotos.value?.length ?? latest.value?.photos_count,
    }))

  useLoadingState(saving)
  defineExpose({ openEditVehicle })
  onBeforeUnmount(releasePreviewPhotos)

  function vehicleForm (vehicle = {}) {
    const draft = vehicle.draft_settings
    return {
      veids_id: vehicle.veids_id ?? null,
      vaditaja_apliecibas_kategorija: vehicle.vaditaja_apliecibas_kategorija ?? null,
      marka: vehicle.marka ?? '',
      modelis: vehicle.modelis ?? '',
      atrumkarba: vehicle.atrumkarba || '-',
      degvielas_veids: vehicle.degvielas_veids || '-',
      registracijas_numurs: draft?.registracijas_numurs ?? vehicle.registracijas_numurs ?? '',
      ...pricingFields({ ...vehicle, discounts: draft?.discounts ?? vehicle.discounts }),
      deposit: draft?.deposit
        ? { ...depositFields(vehicle), enabled: !!Number(draft.deposit.enabled), amount: String(draft.deposit.amount ?? ''), terms: draft.deposit.terms ?? '' }
        : depositFields(vehicle),
    }
  }

  function openEditVehicle (vehicle) {
    if (Number(vehicle.sniedzejs_id) !== Number(props.providerId) || isOpen.value) return
    editing.value = vehicle
    form.value = vehicleForm(vehicle)
    originalForm.value = JSON.stringify(form.value)
  }

  function releasePreviewPhotos () {
    for (const { url } of localPhotos.value) URL.revokeObjectURL(url)
    localPhotos.value = []
  }

  function openPreview () {
    error.value = ''
    if (!editing.value) {
      const files = [...newPhotos.value]
      const [cover] = files.splice(primaryPhoto.value, 1)
      if (cover) files.unshift(cover)
      localPhotos.value = files.map(file => ({ url: URL.createObjectURL(file) }))
    }
    previewing.value = true
  }

  function backToEdit () {
    previewing.value = false
    releasePreviewPhotos()
  }

  const previewPhotos = computed(() => editing.value ? (savedPhotos.value || []).filter(photo => photo.url) : localPhotos.value)
  const previewVehicle = computed(() => {
    const rates = pricingPayload(form.value)
    const discountErrors = discountRuleErrors(rates.discounts)
    const deposit = depositPayload(form.value.deposit)
    return {
      ...latest.value,
      ...form.value,
      ...rates,
      statuss: 'pieejams',
      registracijas_numurs: null,
      veids: { nosaukums: props.typeOptions.find(option => option.value === form.value.veids_id)?.title },
      discounts: rates.discounts.filter((_, index) => !discountErrors[index]),
      deposit_cents: deposit.enabled ? inputCents(deposit.amount) : 0,
      deposit_terms: deposit.terms,
      deductible_cents: form.value.deposit.deductible ? inputCents(form.value.deposit.deductible) : null,
      primary_photo_url: previewPhotos.value[0]?.url ?? latest.value?.primary_photo_url,
      photos_count: previewPhotos.value.length,
    }
  })
  const previewAvailable = computed(() => {
    const now = Date.now()
    if (form.value.blocked_dates.includes(localFields(now).date)) return false
    const vehicle = latest.value
    if (vehicle?.occupied_now !== undefined) return !vehicle.occupied_now && !(Date.parse(vehicle.blocked_until) > now)
    return !isPublished.value || vehicle?.available_now === true
  })
  const previewProvider = computed(() => {
    const source = latest.value || props.transportItems.find(vehicle => vehicle.sniedzejs_id === props.providerId)
    const user = getStoredUser()
    const provider = user?.pakalpojumuSniedzejs || user?.pakalpojumu_sniedzejs
    const location = source?.pickup_location || {
      address: [provider?.iela, provider?.majas_numurs].filter(Boolean).join(' '),
      city: provider?.pilseta,
      latitude: provider?.latitude,
      longitude: provider?.longitude,
    }
    const person = source?.sniedzejs?.persona || user
    return {
      name: [person?.vards, person?.uzvards].filter(Boolean).join(' ') || t('map.providerFallback'),
      address: location.address,
      city: location.city,
      pickupLocation: location,
    }
  })

  function reset () {
    backToEdit()
    providerDialog.value = false
    editing.value = null
    form.value = vehicleForm()
    originalForm.value = JSON.stringify(form.value)
    newPhotos.value = []
    savedPhotos.value = null
    primaryPhoto.value = 0
    photosBusy.value = false
    error.value = ''
    confirmDelete.value = false
  }

  async function close (open) {
    if (open || busy.value) return
    if (previewing.value) {
      backToEdit()
      return
    }
    if (await confirmDiscard()) reset()
  }

  function payload (status, publishing) {
    const { deposit, ...fields } = form.value
    if (editing.value && !isDraft.value && !fields.vaditaja_apliecibas_kategorija && status === currentStatus.value) {
      delete fields.vaditaja_apliecibas_kategorija
    }
    return {
      ...fields,
      ...pricingPayload(form.value),
      deposit: depositPayload(deposit),
      deductible: deposit.deductible.trim().replace(',', '.') || null,
      statuss: !editing.value || isDraft.value || publishing ? status : undefined,
    }
  }

  function multipart (data) {
    const body = new FormData()
    function append (key, value) {
      if (value !== null && typeof value === 'object') {
        for (const [field, entry] of Object.entries(value)) append(key + '[' + field + ']', entry)
      } else body.append(key, value ?? '')
    }
    for (const [key, value] of Object.entries(data)) append(key, value)
    for (const file of newPhotos.value) body.append('photos[]', file)
    if (newPhotos.value.length > 0) body.append('primary_photo_index', primaryPhoto.value)
    return body
  }

  async function save (status, { visibilityOnly = false, publishing = false } = {}) {
    if (busy.value) return
    if (visibilityOnly && !await confirmDiscard()) return
    if (!visibilityOnly && photoEditor.value?.dirty && !await photoEditor.value.confirmDiscard()) return
    saving.value = true
    error.value = ''
    try {
      const data = visibilityOnly ? { statuss: status } : payload(status, publishing)
      const id = editing.value?.transportlidzeklis_id
      const onUploadProgress = !id && newPhotos.value.length > 0
        ? percent => {
          uploadProgress.value = percent
        }
        : undefined
      if (onUploadProgress) uploadProgress.value = 0
      const response = await apiFetch(id ? '/api/transport/' + id : '/api/transport', id
        ? { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) }
        : { method: 'POST', body: multipart(data), onUploadProgress })
      if (!response.ok) {
        const result = await response.json().catch(() => null)
        if (result?.code === 'identity_required') {
          identityOpen.value = true
          return
        }
        error.value = response.status < 500 && result?.message ? result.message : copy.value.messages.saveFailed
        return
      }
      let message = 'listing.saved'
      if (publishing) message = 'listing.publishedSaved'
      else if (visibilityOnly) message = 'listing.hiddenSaved'
      else if (status === 'draft') message = 'listing.draftSaved'
      reset()
      notifySuccess(t(message))
      emit('changed')
    } catch {
      error.value = copy.value.messages.saveError
    } finally {
      saving.value = false
      uploadProgress.value = null
    }
  }

  async function deleteVehicle () {
    if (saving.value) return
    saving.value = true
    error.value = ''
    try {
      const response = await apiFetch('/api/transport/' + editing.value.transportlidzeklis_id, { method: 'DELETE' })
      const result = await response.json().catch(() => null)
      if (!response.ok) {
        error.value = response.status < 500 && result?.message ? result.message : copy.value.messages.deleteVehicleFailed
        return
      }
      reset()
      notifySuccess(result?.message || copy.value.messages.vehicleDeleted)
      emit('changed')
    } catch {
      error.value = copy.value.messages.deleteVehicleError
    } finally {
      confirmDelete.value = false
      saving.value = false
    }
  }
</script>

<style scoped>
.vehicle-editor { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 20px; align-items: start; }
.vehicle-editor :deep(.v-input) { min-width: 0; }
.vehicle-editor :deep(.pricing), .editor-status, .editor-photos, .editor-actions { grid-column: 1 / -1; }
.editor-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; padding-top: 16px; }
.editor-actions .v-btn { min-height: 44px; height: auto; max-width: 100%; }
.editor-actions :deep(.v-btn__content) { white-space: normal; }
@media (max-width: 699px) {
  .vehicle-editor { grid-template-columns: minmax(0, 1fr); }
  .editor-actions .v-btn { flex: 1 1 auto; }
}
</style>
