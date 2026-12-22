<template>
  <ProfileLayout
    v-if="rolePending || persona"
    :active="section"
    :sections="sections"
    :setup="setup"
    :user="rolePending || persona"
  >
    <template #action>
      <v-btn
        v-if="section === 'overview' && client"
        color="primary"
        prepend-icon="mdi-magnify"
        rounded="pill"
        :to="MAP_ROUTE"
      >{{ t('dashboard.search') }}</v-btn>
      <v-btn
        v-if="section === 'vehicles' && manager"
        color="primary"
        prepend-icon="mdi-plus"
        rounded="pill"
        @click="manager.add()"
      >{{ t('dashboard.add') }}</v-btn>
    </template>
    <GoogleRole v-if="rolePending" />
    <ProfilePersonalData v-else-if="setup || section === 'personal'" v-model="persona" />
    <IdentityVerification v-else-if="section === 'identity'" class="account-panel surface" />
    <ProfileSecurity v-else-if="section === 'security'" v-model="persona" />
    <template v-else-if="client || provider">
      <v-alert v-if="error" type="error" variant="tonal">
        {{ t(error) }} <v-btn variant="text" @click="retry">{{ t('map.retry') }}</v-btn>
      </v-alert>
      <v-alert v-else-if="provider && !providerId" type="error" variant="tonal">{{ t('map.messages.providerMissing') }}</v-alert>
      <v-skeleton-loader v-else-if="loading || paying" type="article, list-item-two-line" />
      <template v-else>
        <v-alert
          v-for="notice in notices"
          :key="notice.id"
          class="mb-3"
          type="warning"
          variant="tonal"
        >
          #{{ notice.id }} · {{ notice.message }}
          <v-btn class="ms-1" size="small" :to="{ query: notice.query }" variant="text">{{ t('deposit.open') }}</v-btn>
        </v-alert>
        <ProfileOverview
          v-if="section === 'overview'"
          :groups="groups"
          :identity="persona.identity"
          :provider="provider"
          :vehicles="vehicles"
          @add="manager.add()"
          @resume="resume"
          @sync="bookings.refresh"
        />
        <ProfileReservations
          v-if="section === 'reservations'"
          :groups="groups"
          :provider="provider"
          @resume="resume"
          @sync="bookings.refresh"
        />
        <PaymentHistory v-if="client && section === 'payments'" :bookings="reservations" />
        <ProviderStatistics v-if="provider && section === 'statistics'" :groups="groups" :vehicles="vehicles" />
        <ProviderVehicles
          v-if="provider && ['overview', 'vehicles', 'calendar'].includes(section)"
          ref="manager"
          :provider-id="providerId"
          :section="section"
          :vehicles="vehicles"
          @calendar="flow.openCalendar($event, vehicles)"
          @changed="fleet.reload"
        />
      </template>
    </template>
    <KeepAlive>
      <FavoritesSection
        v-if="client && section === 'favorites'"
        :booking-active="flow?.active"
        @calendar="flow.openCalendar($event)"
        @reserve="flow.open($event)"
      />
    </KeepAlive>
    <BookingFlow
      v-if="!setup && (client || provider)"
      ref="flow"
      :owner="provider"
      @changed="fleet.reload"
    />
  </ProfileLayout>
</template>

<script setup>
  import { computed, onUnmounted, ref, watch } from 'vue'
  import { useRoute } from 'vue-router'
  import BookingFlow from '@/components/BookingFlow.vue'
  import { claimStatus } from '@/components/claims/claims'
  import FavoritesSection from '@/components/FavoritesSection.vue'
  import IdentityVerification from '@/components/IdentityVerification.vue'
  import PaymentHistory from '@/components/PaymentHistory.vue'
  import GoogleRole from '@/components/profile/GoogleRole.vue'
  import ProfileLayout from '@/components/profile/ProfileLayout.vue'
  import ProfileOverview from '@/components/profile/ProfileOverview.vue'
  import ProfilePersonalData from '@/components/profile/ProfilePersonalData.vue'
  import ProfileReservations from '@/components/profile/ProfileReservations.vue'
  import ProfileSecurity from '@/components/profile/ProfileSecurity.vue'
  import ProviderStatistics from '@/components/profile/ProviderStatistics.vue'
  import ProviderVehicles from '@/components/profile/ProviderVehicles.vue'
  import { profileSections } from '@/components/profile/sections'
  import { useAccountData } from '@/components/profile/useAccountData'
  import { MAP_ROUTE } from '@/router/paths'
  import { getStoredUser, googlePending } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { paymentIdFromQuery } from '@/utils/paymentTime'

  const { t } = useLocale()
  const route = useRoute()
  const persona = ref(getStoredUser())
  const flow = ref(null)
  const manager = ref(null)
  const rolePending = computed(() => googlePending.value?.purpose === 'role' ? googlePending.value : null)
  const setup = computed(() => !!rolePending.value || persona.value?.profile_completed === false)
  const client = computed(() => persona.value?.loma === 'klients')
  const provider = computed(() => persona.value?.loma === 'pakalpojumu_sniedzejs')
  const providerId = computed(() => provider.value && (persona.value.pakalpojumuSniedzejs || persona.value.pakalpojumu_sniedzejs)?.sniedzejs_id)
  const sections = computed(() => profileSections(provider.value, persona.value?.identity?.is_demo === true))
  const section = computed(() => {
    if (!persona.value || setup.value) return 'setup'
    if (route.query.delete_google) return 'security'
    if (route.hash === '#profile-reservations' && !route.query.section) return 'reservations'
    return sections.value.find(([key]) => key === route.query.section)?.[0] || 'overview'
  })
  const paying = computed(() => client.value && !!paymentIdFromQuery(route.query.payment))
  const { groups, bookings, fleet, loading, error, retry } = useAccountData(section, providerId, paying)
  const reservations = bookings.data
  const { notifyInfo } = useNotifications()
  watch(reservations, items => {
    if (!items || !persona.value) return
    const key = 'easy-rent-notice-' + persona.value.persona_id
    const last = Number(localStorage.getItem(key) || 0)
    let newest = last
    for (const item of items) {
      const notice = item.rental_notice
      if (!notice || notice.id <= last) continue
      newest = Math.max(newest, notice.id)
      if (notice.event === 'conflict' && !item.return_conflict) continue
      if (notice.event === 'overdue' && item.returned_at) continue
      notifyInfo('#' + item.rezervacija_id + ' · ' + notice.message)
    }
    if (newest > last) localStorage.setItem(key, String(newest))
  })
  const notices = computed(() => {
    if (!['overview', 'reservations', 'payments'].includes(section.value)) return []
    return ['active', 'history'].flatMap(tab => groups.value[tab]
      .map(item => {
        const id = item.rezervacija_id
        let message = ''
        if (item.return_conflict) message = t('calendar.returnConflict')
        else if (item.claim && item.claim.statuss !== 'completed') message = t('claims.' + item.claim.kind) + ' · ' + t('claims.' + claimStatus(item))
        else if (!item.claim && client.value && item.deposit?.statuss === 'requested') message = t('deposit.notice', { id })
        else if (item.deposit?.statuss === 'refund_failed') message = t('deposit.refund_failed')
        else if (item.faktiskais_sakums && !item.returned_at && Date.parse(item.beigu_laiks) <= Date.now()) message = t('calendar.overdue')
        return { id, message, query: { section: 'reservations', tab, booking: id } }
      })
      .filter(notice => notice.message))
  })
  const vehicles = computed(() => fleet.data.value || [])
  function resume (id, cancel) {
    if (client.value) flow.value.resume(id, cancel)
  }
  function updateIdentity ({ detail }) {
    if (detail && detail.persona_id === persona.value?.persona_id) persona.value.identity = detail.identity
  }
  window.addEventListener('user-updated', updateIdentity)
  onUnmounted(() => window.removeEventListener('user-updated', updateIdentity))
  watch(() => route.fullPath, () => {
    persona.value = getStoredUser()
  })
</script>
