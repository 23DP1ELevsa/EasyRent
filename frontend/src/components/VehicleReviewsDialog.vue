<template>
  <RentalDialog :model-value="true" :title="t('map.reviews')" width="760" @update:model-value="emit('close')">
    <div class="vehicle-reviews">
      <div class="d-flex flex-wrap justify-space-between ga-2 align-center">
        <strong>{{ vehicle.marka }} {{ vehicle.modelis }}</strong>
        <v-chip
          v-if="count"
          color="warning"
          prepend-icon="mdi-star"
          size="small"
          variant="tonal"
        >
          {{ formatRating(average) }}/5 ({{ count }})
        </v-chip>
      </div>
      <p v-if="user?.loma !== 'pakalpojumu_sniedzejs'" class="text-body-2">{{ t('trust.historyHint') }}</p>
      <ContentSkeleton v-if="loading" :count="2" :label="t('map.reviewLoading')" />
      <v-alert v-else-if="failed" type="error" variant="tonal">
        {{ t('map.messages.reviewLoadFailed') }}
        <v-btn variant="text" @click="load">{{ t('map.retry') }}</v-btn>
      </v-alert>
      <EmptyState v-else-if="reviews.length === 0" icon="mdi-comment-outline" :title="t('map.reviewEmpty')" />
      <PublicReview
        v-for="review in reviews"
        :key="review.atsauksme_id"
        :author="author(review)"
        :comment="review.komentars"
        :date="review.datums"
        :rating="Number(review.vertejums)"
      >
        <template v-if="user && Number(user.klients?.klients_id) !== Number(review.klients_id)" #actions>
          <ReportButton target="review" :target-id="review.atsauksme_id" />
          <ReportButton target="user" :target-id="review.klients?.persona?.persona_id" />
        </template>
      </PublicReview>
    </div>
    <template #footer>
      <v-btn variant="text" @click="emit('close')">{{ t('map.close') }}</v-btn>
      <v-btn v-if="!user" :to="AUTH_ROUTE" variant="tonal">{{ t('map.login') }}</v-btn>
      <v-btn v-else-if="user.loma === 'klients'" :to="history" variant="tonal" @click="emit('close')">{{ t('trust.history') }}</v-btn>
    </template>
  </RentalDialog>
</template>

<script setup>
  import { onBeforeUnmount, onMounted, ref } from 'vue'
  import { AUTH_ROUTE, PROFILE_ROUTE } from '@/router/paths'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import ContentSkeleton from './ContentSkeleton.vue'
  import EmptyState from './EmptyState.vue'
  import PublicReview from './PublicReview.vue'
  import RentalDialog from './RentalDialog.vue'
  import ReportButton from './ReportButton.vue'

  const props = defineProps({ vehicle: { type: Object, required: true }, user: { type: Object, default: null } })
  const emit = defineEmits(['close'])
  const { formatRating, t } = useLocale()
  const history = { path: PROFILE_ROUTE, query: { section: 'reservations', tab: 'history' } }
  const reviews = ref([])
  const average = ref(null)
  const count = ref(0)
  const loading = ref(true)
  const failed = ref(false)
  const controller = new AbortController()

  function author (review) {
    const person = review.klients?.persona
    return [person?.vards, person?.uzvards].filter(Boolean).join(' ')
  }

  async function load () {
    loading.value = true
    failed.value = false
    try {
      const response = await apiFetch(`/api/atsauksmes?transportlidzeklis_id=${props.vehicle.transportlidzeklis_id}`,
                                      { signal: controller.signal, cache: 'no-store' })
      if (!response.ok) throw new Error('Vehicle reviews request failed')
      const data = await response.json()
      if (controller.signal.aborted) return
      reviews.value = data.atsauksmes
      average.value = data.statistika.kopejais_vertejums
      count.value = data.statistika.kopejais_atsauksmju_skaits
    } catch {
      if (!controller.signal.aborted) failed.value = true
    } finally {
      loading.value = false
    }
  }

  onMounted(load)
  onBeforeUnmount(() => controller.abort())
</script>

<style scoped>
.vehicle-reviews { display: grid; gap: 12px; }
</style>
