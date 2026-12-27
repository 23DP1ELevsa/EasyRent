<template>
  <article class="public-review surface">
    <div class="public-review__heading">
      <strong>{{ author || t('profile.roles.client') }}</strong>
      <time v-if="date" :datetime="date.slice(0, 10)">{{ formatDate(date) }}</time>
    </div>
    <div class="public-review__rating">
      <v-rating
        active-color="warning"
        aria-hidden="true"
        :model-value="rating"
        readonly
        size="small"
      />
      <span>{{ t('trust.rating') }} {{ rating }}/5</span>
    </div>
    <p v-if="comment">{{ comment }}</p>
    <div v-if="$slots.actions"><slot name="actions" /></div>
  </article>
</template>

<script setup>
  import { useLocale } from '@/stores/locale'
  import { formatDate } from '@/utils/calendar'

  defineProps({
    author: { type: String, default: null },
    comment: { type: String, default: null },
    date: { type: String, default: null },
    rating: { type: Number, required: true },
  })
  const { t } = useLocale()
</script>

<style scoped>
.public-review { padding: clamp(12px, 2vw, 18px); overflow-wrap: anywhere; }
.public-review__heading, .public-review__rating { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; }
.public-review__heading { justify-content: space-between; }
.public-review time, .public-review__rating span { color: var(--er-text-muted); font-size: .82rem; }
.public-review p { white-space: pre-wrap; margin-block: 4px; }
</style>
