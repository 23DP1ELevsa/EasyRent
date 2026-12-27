<template>
  <v-btn prepend-icon="mdi-star-outline" variant="tonal" @click="open">
    {{ t(review ? 'map.reviewEditOwn' : 'map.reviewAdd') }}
  </v-btn>
  <v-dialog max-width="520" :model-value="shown" :persistent="saving" @update:model-value="close">
    <v-card>
      <v-form @submit.prevent="submit">
        <v-card-title>{{ t(review ? 'map.reviewEditOwn' : 'map.reviewAdd') }}</v-card-title>
        <v-card-text class="d-flex flex-column ga-3">
          <v-alert v-if="error" type="error" variant="tonal">{{ error }}</v-alert>
          <div>
            <div :id="labelId">{{ t('trust.rating') }}</div>
            <v-rating v-model="rating" active-color="warning" :aria-labelledby="labelId" />
          </div>
          <v-textarea
            v-model="comment"
            counter="2000"
            :label="t('map.reviewComment')"
            maxlength="2000"
            rows="3"
            variant="outlined"
          />
        </v-card-text>
        <v-card-actions class="justify-end flex-wrap">
          <v-btn :disabled="saving" variant="text" @click="close">{{ t('identity.cancel') }}</v-btn>
          <v-btn
            color="primary"
            :disabled="!rating"
            :loading="saving"
            type="submit"
            variant="tonal"
          >
            {{ t(review ? 'map.reviewSaveChanges' : 'map.reviewAdd') }}
          </v-btn>
        </v-card-actions>
      </v-form>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { computed, ref, useId, watch } from 'vue'
  import { useUnsavedChanges } from '@/components/useUnsavedChanges'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'

  const props = defineProps({ booking: { type: Object, required: true } })
  const emit = defineEmits(['changed'])
  const { t } = useLocale()
  const { notifySuccess } = useNotifications()
  const labelId = useId()
  const saved = ref(null)
  const review = computed(() => saved.value ?? props.booking.review)
  const shown = ref(false)
  const saving = ref(false)
  const error = ref('')
  const rating = ref(0)
  const comment = ref('')
  watch(() => props.booking.review, () => {
    saved.value = null
  })

  const confirmDiscard = useUnsavedChanges(() => shown.value
    && (rating.value !== Number(review.value?.vertejums || 0) || comment.value !== (review.value?.komentars || '')))

  function open () {
    rating.value = Number(review.value?.vertejums || 0)
    comment.value = review.value?.komentars || ''
    error.value = ''
    shown.value = true
  }

  async function close () {
    if (!saving.value && await confirmDiscard()) shown.value = false
  }

  async function submit () {
    if (saving.value || !rating.value) return
    error.value = ''
    saving.value = true
    try {
      const id = review.value?.atsauksme_id
      const response = await apiFetch(id ? `/api/atsauksmes/${id}` : '/api/atsauksmes', {
        method: id ? 'PUT' : 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          rezervacija_id: props.booking.rezervacija_id,
          vertejums: rating.value,
          komentars: comment.value.trim() || null,
        }),
      })
      const data = await response.json()
      if (!response.ok) {
        error.value = data.message || t('map.messages.reviewSaveFailed')
        return
      }
      saved.value = data.atsauksme
      shown.value = false
      notifySuccess(data.message)
      emit('changed')
    } catch {
      error.value = t('map.messages.reviewSaveError')
    } finally {
      saving.value = false
    }
  }
</script>
