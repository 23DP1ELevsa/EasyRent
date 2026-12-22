<template>
  <IdentityDialog v-if="identityOpen" context="listing" @close="identityOpen = false" />
  <DiscardChanges ref="discardChanges" />
  <RentalDialog
    :is-mobile="isMobile"
    :model-value="providerDialog"
    :return-focus="returnFocus"
    :style="dialogViewportStyle"
    :title="copy.addVehicle"
    width="680"
    @update:model-value="closeProvider"
  >
    <div class="provider-panel">
      <v-form @submit.prevent="submitVehicle">
        <VehicleFields v-model="newVehicle" :type-options="typeOptions" />
        <section class="provider-photos mb-3">
          <h3 class="text-subtitle-2 font-weight-bold">{{ t('vehiclePhotos.title') }}</h3>
          <p class="text-caption text-medium-emphasis mb-2">{{ t('vehiclePhotos.hint') }}</p>
          <VehiclePhotoPicker
            v-model="newPhotos"
            v-model:primary="newPrimaryPhoto"
            v-model:processing="processingNewPhotos"
            :disabled="providerLoading"
            select-primary
          />
        </section>
        <v-btn
          block
          class="mt-2"
          color="primary"
          :disabled="newPhotos.length === 0 || processingNewPhotos || !!pricingError(newVehicle) || !newVehicle.vaditaja_apliecibas_kategorija"
          :loading="providerLoading"
          rounded="pill"
          type="submit"
        >
          {{ copy.save }}
        </v-btn>
      </v-form>
    </div>
  </RentalDialog>
  <v-dialog :fullscreen="isMobile" max-width="580" :model-value="editDialog" @update:model-value="closeEdit">
    <v-card class="rental-dialog__card">
      <v-card-title class="font-weight-bold text-wrap">{{ copy.editVehicleTitle }}</v-card-title>
      <v-divider />
      <v-card-text class="pa-4">
        <v-alert
          v-if="editNotice"
          class="mb-3"
          density="compact"
          type="info"
          variant="tonal"
        >{{ editNotice }}</v-alert>
        <VehicleFields v-model="editVehicle" :type-options="typeOptions" />
        <VehiclePhotos v-if="editDialog && editVehicle.transportlidzeklis_id" :key="editVehicle.transportlidzeklis_id" :vehicle-id="editVehicle.transportlidzeklis_id" @changed="emit('changed', { quiet: true })" />
      </v-card-text>
      <v-card-actions class="px-4 pb-4">
        <v-btn
          color="error"
          :disabled="editLoading"
          :loading="deleteVehicleLoading"
          variant="tonal"
          @click="deleteVehicle"
        >
          {{ copy.delete }}
        </v-btn>
        <v-spacer />
        <v-btn variant="text" @click="closeEdit">{{ copy.cancel }}</v-btn>
        <v-btn color="primary" :disabled="deleteVehicleLoading || !!pricingError(editVehicle)" :loading="editLoading" @click="saveVehicle">{{ copy.save }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>

  <v-dialog v-model="deleteVehicleDialog" max-width="420" persistent>
    <v-card class="rental-dialog__card">
      <v-card-title class="font-weight-bold text-wrap">{{ copy.deleteVehicleTitle }}</v-card-title>
      <v-divider />
      <v-card-text class="pa-4">
        <div class="text-body-2">{{ copy.deleteVehicleConfirm }}</div>
        <div v-if="editVehicle?.marka || editVehicle?.modelis" class="text-caption opacity-70 mt-2">
          {{ editVehicle.marka }} {{ editVehicle.modelis }}
        </div>
      </v-card-text>
      <v-card-actions class="px-4 pb-4">
        <v-spacer />
        <v-btn :disabled="deleteVehicleLoading" variant="text" @click="cancelDeleteVehicle">{{ copy.cancel }}</v-btn>
        <v-btn color="error" :loading="deleteVehicleLoading" @click="confirmDeleteVehicle">{{ copy.delete }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { computed, nextTick, ref, toRefs, watch } from 'vue'
  import DiscardChanges from '@/components/DiscardChanges.vue'
  import IdentityDialog from '@/components/IdentityDialog.vue'
  import RentalDialog from '@/components/RentalDialog.vue'
  import VehicleFields from '@/components/VehicleFields.vue'
  import VehiclePhotoPicker from '@/components/VehiclePhotoPicker.vue'
  import VehiclePhotos from '@/components/VehiclePhotos.vue'
  import { apiFetch, getStoredUser } from '@/services/auth'
  import { useLoadingState } from '@/stores/loading'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { depositError, depositFields, depositPayload } from '@/utils/deposit'
  import { pricingError, pricingFields, pricingPayload } from '@/utils/rentalPricing'
  import { useVehicleLabels } from '@/utils/vehicleLabels'

  const props = defineProps({
    providerId: { type: Number, required: true },
    transportItems: { type: Array, required: true },
    typeOptions: { type: Array, required: true },
    isMobile: Boolean,
    returnFocus: { type: String, default: '' },
    dialogViewportStyle: { type: Object, default: undefined },
  })
  const { providerId, transportItems } = toRefs(props)
  const providerDialog = defineModel({ type: Boolean, default: false })
  const emit = defineEmits(['changed'])
  const { t } = useLocale()
  const { listingNotice } = useVehicleLabels()
  const { notifySuccess, notifyError } = useNotifications()
  const copy = computed(() => t('map'))
  const identityOpen = ref(false)
  const providerLoading = ref(false)
  const providerError = ref('')
  const providerSuccess = ref('')
  const editDialog = ref(false)
  const editLoading = ref(false)
  const editError = ref('')
  const editVehicle = ref({})
  const deleteVehicleLoading = ref(false)
  const deleteVehicleDialog = ref(false)
  useLoadingState(providerLoading, editLoading, deleteVehicleLoading)
  defineExpose({ openEditVehicle })

  watch(providerError, value => {
    if (value) notifyError(value)
  })

  watch(providerSuccess, value => {
    if (value) notifySuccess(value)
  })

  watch(editError, value => {
    if (value) notifyError(value)
  })

  function blankVehicle () {
    return {
      veids_id: null,
      vaditaja_apliecibas_kategorija: null,
      marka: '',
      modelis: '',
      atrumkarba: '-',
      degvielas_veids: '-',
      registracijas_numurs: '',
      ...pricingFields(),
      deposit: depositFields(),
      statuss: 'pieejams',
    }
  }
  const newVehicle = ref(blankVehicle())
  const newPhotos = ref([])
  const newPrimaryPhoto = ref(0)
  const processingNewPhotos = ref(false)
  const discardChanges = ref(null)
  let originalEdit

  function closeProvider () {
    if (providerLoading.value || processingNewPhotos.value) return
    if (newPhotos.value.length > 0 || JSON.stringify(newVehicle.value) !== JSON.stringify(blankVehicle())) {
      discardChanges.value.request(() => {
        newVehicle.value = blankVehicle()
        newPhotos.value = []
        newPrimaryPhoto.value = 0
        providerDialog.value = false
      })
    } else providerDialog.value = false
  }

  function closeForm (dialog, form, original, busy) {
    if (busy.value) return
    if (JSON.stringify(form.value) === original) {
      dialog.value = false
      return
    }
    discardChanges.value.request(() => {
      form.value = JSON.parse(original)
      dialog.value = false
    })
  }

  function closeEdit () {
    closeForm(editDialog, editVehicle, originalEdit, editLoading)
  }

  const originalVehicleStatus = ref(null)
  const editNotice = computed(() => listingNotice({
    ...editVehicle.value,
    photos_count: transportItems.value.find(vehicle => vehicle.transportlidzeklis_id === editVehicle.value.transportlidzeklis_id)?.photos_count,
  }))

  function openEditVehicle (vehicle) {
    if (vehicle.sniedzejs_id !== providerId.value) return
    editVehicle.value = {
      transportlidzeklis_id: vehicle.transportlidzeklis_id,
      veids_id: vehicle.veids_id,
      vaditaja_apliecibas_kategorija: vehicle.vaditaja_apliecibas_kategorija ?? null,
      marka: vehicle.marka,
      modelis: vehicle.modelis,
      atrumkarba: vehicle.atrumkarba || '-',
      degvielas_veids: vehicle.degvielas_veids || '-',
      ...pricingFields(vehicle),
      deposit: depositFields(vehicle),
      statuss: vehicle.statuss,
      registracijas_numurs: vehicle.registracijas_numurs,
    }
    originalEdit = JSON.stringify(editVehicle.value)
    originalVehicleStatus.value = vehicle.statuss
    editError.value = ''
    editDialog.value = true
  }

  async function saveVehicle () {
    const error = pricingError(editVehicle.value) || depositError(editVehicle.value.deposit)
    if (error) {
      editError.value = t(error)
      return
    }
    const category = editVehicle.value.vaditaja_apliecibas_kategorija
    const unpublishing = editVehicle.value.statuss === 'neaktivs' && originalVehicleStatus.value !== 'neaktivs'
    if (!category && !unpublishing) {
      editError.value = t('vehicleLicence.required')
      return
    }
    editLoading.value = true
    editError.value = ''
    try {
      const response = await apiFetch(`/api/transport/${editVehicle.value.transportlidzeklis_id}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          veids_id: editVehicle.value.veids_id,
          vaditaja_apliecibas_kategorija: category || undefined,
          marka: editVehicle.value.marka,
          modelis: editVehicle.value.modelis,
          atrumkarba: editVehicle.value.atrumkarba,
          degvielas_veids: editVehicle.value.degvielas_veids,
          ...pricingPayload(editVehicle.value),
          deposit: depositPayload(editVehicle.value.deposit),
          deductible: editVehicle.value.deposit.deductible.trim().replace(',', '.') || null,
          statuss: editVehicle.value.statuss,
          registracijas_numurs: editVehicle.value.registracijas_numurs,
        }),
      })
      const result = await response.json()
      if (!response.ok) {
        editError.value = result?.message || copy.value.messages.saveFailed
        return
      }
      editDialog.value = false
      emit('changed')
    } catch {
      editError.value = copy.value.messages.saveError
    } finally {
      editLoading.value = false
    }
  }

  async function deleteVehicle () {
    editDialog.value = false
    nextTick().then(() => {
      deleteVehicleDialog.value = true
    })
  }

  function cancelDeleteVehicle () {
    deleteVehicleDialog.value = false
    nextTick().then(() => {
      editDialog.value = true
    })
  }

  async function confirmDeleteVehicle () {
    if (!editVehicle.value.transportlidzeklis_id || !providerId.value) {
      editError.value = copy.value.messages.providerMissing
      return
    }

    deleteVehicleDialog.value = false
    deleteVehicleLoading.value = true
    editError.value = ''

    try {
      const response = await apiFetch(`/api/transport/${editVehicle.value.transportlidzeklis_id}`, {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json' },
      })

      const result = await response.json()
      if (!response.ok) {
        editError.value = result?.message || copy.value.messages.deleteVehicleFailed
        nextTick().then(() => {
          editDialog.value = true
        })
        return
      }

      editDialog.value = false
      notifySuccess(result?.message || copy.value.messages.vehicleDeleted)
      emit('changed')
    } catch {
      editError.value = copy.value.messages.deleteVehicleError
      nextTick().then(() => {
        editDialog.value = true
      })
    } finally {
      deleteVehicleLoading.value = false
    }
  }

  async function submitVehicle () {
    const error = pricingError(newVehicle.value) || depositError(newVehicle.value.deposit)
    if (error) {
      providerError.value = t(error)
      return
    }
    if (providerLoading.value || processingNewPhotos.value || newPhotos.value.length === 0 || !newVehicle.value.vaditaja_apliecibas_kategorija) return
    const identity = getStoredUser()?.identity
    if (identity?.is_demo && identity.status !== 'verified') {
      identityOpen.value = true
      return
    }
    providerLoading.value = true
    providerError.value = ''
    providerSuccess.value = ''

    if (!providerId.value) {
      providerError.value = copy.value.messages.providerMissing
      providerLoading.value = false
      return
    }

    try {
      const body = new FormData()
      const { deposit, papildu_tarifi, ...listing } = { ...newVehicle.value, ...pricingPayload(newVehicle.value) }
      for (const [field, entry] of Object.entries(papildu_tarifi)) body.append(`papildu_tarifi[${field}]`, entry)
      for (const [field, entry] of Object.entries(depositPayload(deposit))) body.append(`deposit[${field}]`, entry)
      body.append('deductible', deposit.deductible.trim().replace(',', '.'))
      for (const [key, value] of Object.entries(listing)) {
        if (key === 'blocked_dates') {
          for (const date of value) body.append('blocked_dates[]', date)
        } else if (key === 'discounts') {
          for (const [index, rule] of value.entries()) {
            for (const [field, entry] of Object.entries(rule)) body.append(`discounts[${index}][${field}]`, entry)
          }
        } else body.append(key, value ?? '')
      }
      for (const file of newPhotos.value) body.append('photos[]', file)
      body.append('primary_photo_index', newPrimaryPhoto.value)

      const response = await apiFetch('/api/transport', { method: 'POST', body })

      if (!response.ok) {
        const result = await response.json().catch(() => null)
        if (result?.code === 'identity_required') {
          identityOpen.value = true
          return
        }
        providerError.value = response.status < 500 && result?.message ? result.message : copy.value.messages.addVehicleFailed
        return
      }

      providerDialog.value = false
      providerSuccess.value = copy.value.messages.vehicleAdded
      newVehicle.value = blankVehicle()
      newPhotos.value = []
      newPrimaryPhoto.value = 0
      emit('changed')
    } catch {
      providerError.value = copy.value.messages.addVehicleError
    } finally {
      providerLoading.value = false
    }
  }
</script>

<style scoped>
.provider-panel :deep(.v-form) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 20px; align-items: start; }
.provider-panel :deep(.pricing), .provider-photos, .provider-panel :deep(.v-form > .v-btn) { grid-column: 1 / -1; }
.provider-panel :deep(.v-form > .v-btn) { min-height: 44px; }
.provider-panel :deep(.v-input) { min-width: 0; }
@media (max-width: 699px) { .provider-panel :deep(.v-form) { grid-template-columns: minmax(0, 1fr); } }
.rental-dialog__card :deep(.v-card-actions) { flex-wrap: wrap; border-top: 1px solid var(--er-stroke); background: var(--er-panel-soft); padding-bottom: max(16px, env(safe-area-inset-bottom)) !important; }
.rental-dialog__card :deep(.v-btn) { min-height: 44px; height: auto; max-width: 100%; }
.rental-dialog__card :deep(.v-btn__content) { white-space: normal; }
@media (max-width: 520px) {
  .rental-dialog__card :deep(.v-card-actions .v-btn) { flex: 1 1 auto; }
  .rental-dialog__card :deep(.v-spacer) { display: none; }
}
</style>
