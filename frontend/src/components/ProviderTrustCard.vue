<template>
  <div class="trust-card">
    <ProviderAvatar :name="profile.name" :src="profile.photo_url" />
    <div class="trust-card__text">
      <strong>{{ profile.name }}</strong>
      <ProviderVerificationBadge :status="profile.verification_status" />
      <p class="trust-card__metrics">
        <span v-if="profile.average_rating !== null">
          <v-icon color="warning" icon="mdi-star" size="16" />
          {{ t('trust.rating') }} {{ formatRating(profile.average_rating) }}/5
        </span>
        <span v-else>{{ t('trust.noRating') }}</span>
        <span>{{ t('trust.reviews') }} {{ number.format(profile.review_count) }}</span>
        <span>{{ t('trust.completed') }} {{ number.format(profile.completed_rentals) }}</span>
        <span v-if="profile.average_reply_seconds != null">{{ t('trust.replyTime') }} · {{ formatReplyTime(profile.average_reply_seconds, getIntlLocale()) }}</span>
      </p>
    </div>
    <v-btn
      v-if="route.path !== destination.path"
      append-icon="mdi-arrow-right"
      color="primary"
      :to="destination"
      variant="text"
    >
      {{ t('trust.profile') }}
    </v-btn>
    <v-btn v-else color="primary" variant="text" @click="emit('profile')">{{ t('trust.profile') }}</v-btn>
  </div>
</template>

<script setup>
  import { computed } from 'vue'
  import { useRoute } from 'vue-router'
  import { companyFromCatalog } from '@/router/catalogHistory'
  import { buildCompanyRoute, MAP_ROUTE } from '@/router/paths'
  import { useLocale } from '@/stores/locale'
  import { formatReplyTime } from '@/utils/trust'
  import ProviderAvatar from './ProviderAvatar.vue'
  import ProviderVerificationBadge from './ProviderVerificationBadge.vue'

  const props = defineProps({ profile: { type: Object, required: true } })
  const emit = defineEmits(['profile'])
  const route = useRoute()
  const { formatRating, getIntlLocale, t } = useLocale()
  const number = computed(() => new Intl.NumberFormat(getIntlLocale()))
  const destination = computed(() => route.path === MAP_ROUTE
    ? companyFromCatalog(props.profile.id)
    : { path: buildCompanyRoute(props.profile.id) })
</script>

<style scoped>
.trust-card { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: 6px 12px; padding: 12px; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-lg); background: var(--er-bg-soft); }
.trust-card__text { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; overflow-wrap: anywhere; }
.trust-card__metrics { display: flex; flex-wrap: wrap; gap: 2px 12px; width: 100%; color: var(--er-text-muted); font-size: .8rem; }
.trust-card .v-btn { grid-column: 2; justify-self: start; margin-inline-start: -8px; }
</style>
