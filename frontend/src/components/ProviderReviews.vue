<template>
  <section id="provider-reviews" aria-labelledby="provider-review-heading" class="provider-reviews">
    <h2 id="provider-review-heading">{{ t('trust.reviews') }}</h2>
    <ContentSkeleton v-if="loading && reviews.length === 0" :count="2" :label="t('map.reviewLoading')" />
    <EmptyState v-else-if="reviews.length === 0 && !error" icon="mdi-comment-outline" :title="t('trust.noReviews')" />
    <PublicReview
      v-for="review in reviews"
      :key="review.id"
      :author="review.author"
      :comment="review.comment"
      :date="review.published_on"
      :rating="review.rating"
    >
      <template v-if="canReport" #actions>
        <ReportButton target="review" :target-id="review.id" />
      </template>
    </PublicReview>
    <v-alert v-if="error" type="error" variant="tonal">
      {{ t('map.messages.reviewLoadFailed') }}
      <v-btn variant="text" @click="load()">{{ t('map.retry') }}</v-btn>
    </v-alert>
    <v-btn
      v-else-if="hasMore"
      class="align-self-start"
      :loading="loading"
      variant="tonal"
      @click="load()"
    >
      {{ t('trust.loadMore') }}
    </v-btn>
  </section>
</template>

<script setup>
  import { onBeforeUnmount, onMounted, ref } from 'vue'
  import { apiFetch } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import ContentSkeleton from './ContentSkeleton.vue'
  import EmptyState from './EmptyState.vue'
  import PublicReview from './PublicReview.vue'
  import ReportButton from './ReportButton.vue'

  const props = defineProps({ providerId: { type: Number, required: true }, canReport: Boolean })
  const { t } = useLocale()
  const reviews = ref([])
  const loading = ref(true)
  const error = ref(false)
  const hasMore = ref(false)
  const controller = new AbortController()
  let page = 1

  async function load () {
    loading.value = true
    error.value = false
    try {
      const response = await apiFetch(`/api/providers/${props.providerId}/reviews?page=${page}`, { signal: controller.signal, cache: 'no-store' })
      if (!response.ok) throw new Error('Provider reviews request failed')
      const data = await response.json()
      if (controller.signal.aborted) return
      reviews.value.push(...data.reviews.filter(review => !reviews.value.some(item => item.id === review.id)))
      hasMore.value = data.has_more
      page++
    } catch {
      if (!controller.signal.aborted) error.value = true
    } finally {
      loading.value = false
    }
  }

  onMounted(load)
  onBeforeUnmount(() => controller.abort())
</script>

<style scoped>
.provider-reviews { display: flex; flex-direction: column; gap: 12px; margin-block-start: 40px; scroll-margin-top: 100px; }
h2 { font-family: var(--er-display-font); font-size: clamp(1.45rem, 3vw, 1.875rem); font-weight: 900; }
</style>
