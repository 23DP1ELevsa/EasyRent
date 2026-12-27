<template>
  <div class="assistant-page">
    <v-btn class="assistant-back" prepend-icon="mdi-arrow-left" :to="MAP_ROUTE" variant="text">{{ copy.catalogue }}</v-btn>
    <section aria-labelledby="assistant-title" class="assistant-chat">
      <header class="assistant-header">
        <div class="assistant-heading">
          <v-icon class="assistant-icon" icon="mdi-creation-outline" size="25" />
          <h1 id="assistant-title">{{ copy.title }}</h1>
        </div>
        <v-btn prepend-icon="mdi-plus" rounded="pill" variant="outlined" @click="reset">{{ copy.startOver }}</v-btn>
      </header>

      <div ref="transcript" :aria-label="copy.title" class="assistant-transcript" role="log">
        <p class="assistant-bubble">{{ copy.intro }}</p>
        <div v-if="messages.length === 0" class="assistant-examples">
          <button v-for="example in copy.examples" :key="example" type="button" @click="useExample(example)">{{ example }}</button>
        </div>
        <p
          v-for="(message, index) in messages"
          :key="index"
          class="assistant-bubble"
          :class="{ 'assistant-bubble--mine': message.mine }"
          :lang="message.language"
        >{{ message.text }}</p>
      </div>

      <div v-if="proposal" class="assistant-proposal">
        <dl aria-live="polite">
          <div v-for="[key, value] in criteria(proposal)" :key="key">
            <dt>{{ copy.fields[key] }}</dt>
            <dd>{{ value }}</dd>
          </div>
        </dl>
        <v-btn
          color="primary"
          :disabled="!!pending"
          prepend-icon="mdi-magnify"
          rounded="pill"
          @click="send('search')"
        >{{ copy.search }}</v-btn>
      </div>
      <p v-if="pending" class="assistant-status" role="status">{{ pending === 'search' ? copy.searching : copy.thinking }}</p>
      <v-alert
        v-if="error"
        class="assistant-error"
        density="compact"
        role="alert"
        type="warning"
        variant="tonal"
      >
        {{ copy.errors[error] || copy.errors.generic }}
      </v-alert>
      <form class="assistant-form" @submit.prevent="send('message')">
        <v-textarea
          ref="input"
          v-model="draft"
          :aria-label="copy.input"
          auto-grow
          counter
          :label="copy.input"
          :max-rows="5"
          :maxlength="messageLimit"
          :rows="2"
          variant="outlined"
        />
        <p>{{ copy.privacy }}</p>
        <v-btn
          color="primary"
          :disabled="!!pending || !draft.trim()"
          prepend-icon="mdi-send-outline"
          rounded="pill"
          type="submit"
        >{{ copy.send }}</v-btn>
      </form>
    </section>

    <section v-if="results?.matches.length" aria-labelledby="assistant-results" class="assistant-results">
      <div class="assistant-results-header">
        <h2 id="assistant-results">{{ copy.results }}</h2>
        <v-btn
          v-if="comparedVehicleIds.length > 0"
          id="assistant-comparison"
          color="primary"
          prepend-icon="mdi-compare-horizontal"
          rounded="pill"
          variant="outlined"
          @click="openComparison"
        >{{ t('selection.compare') }}</v-btn>
      </div>
      <p class="assistant-quote-hint">{{ copy.quoteHint }}</p>
      <div class="assistant-grid">
        <div v-for="{ vehicle, quote } in results.matches" :key="vehicle.transportlidzeklis_id" class="assistant-result">
          <RentalVehicleCard
            available
            :can-reserve="canReserve"
            dated
            :details="buildVehicleDetails(vehicle)"
            :show-location="false"
            :show-reviews="false"
            :vehicle="vehicle"
            @details="openListing(vehicle, 'details')"
            @reserve="openListing(vehicle, 'reserve')"
          />
          <div class="assistant-explanation">
            <h4>{{ copy.why }}</h4>
            <p>{{ vehicle.pickup_location?.city ? t('rentalAssistant.availableIn', { city: vehicle.pickup_location.city }) : copy.available }}</p>
            <p v-if="reason(vehicle)">{{ reason(vehicle) }}</p>
            <dl class="assistant-quote">
              <div><dt>{{ copy.rental }}</dt><dd>{{ formatPrice(quote.rental_total) }}</dd></div>
              <div v-if="quote.discount_percent"><dt>{{ copy.discount }}</dt><dd>{{ quote.discount_percent }}%</dd></div>
              <div><dt>{{ copy.deposit }}</dt><dd>{{ formatPrice(quote.deposit_cents / 100) }}</dd></div>
              <div><dt>{{ copy.total }}</dt><dd>{{ formatPrice(quote.total) }}</dd></div>
            </dl>
            <v-btn
              block
              color="primary"
              prepend-icon="mdi-calendar-month-outline"
              rounded="pill"
              :to="listingRoute(vehicle, 'calendar')"
              variant="tonal"
            >{{ t('calendar.public') }}</v-btn>
          </div>
        </div>
      </div>
    </section>
    <VehicleComparison
      v-if="comparisonLoaded"
      v-model="comparisonOpen"
      :can-reserve="canReserve"
      :mobile="smAndDown"
      return-focus="#assistant-comparison"
    />
  </div>
</template>

<script setup>
  import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
  import { useRouter } from 'vue-router'
  import { useDisplay } from 'vuetify'
  import RentalVehicleCard from '@/components/RentalVehicleCard.vue'
  import assistantCopy from '@/lang/rentalAssistant'
  import { loadComponent } from '@/pwa/state'
  import { MAP_ROUTE, vehicleActionRoute } from '@/router/paths'
  import { apiFetch, getStoredUser } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { comparedVehicleIds, comparisonPeriod } from '@/stores/vehicleSelection'
  import { useVehicleLabels } from '@/utils/vehicleLabels'

  const { t, locale, formatPrice, formatRating } = useLocale()
  const { smAndDown } = useDisplay()
  const { attributeLabel, buildVehicleDetails, licenceLabel, typeLabel } = useVehicleLabels()
  const router = useRouter()
  const copy = computed(() => assistantCopy[locale.value])
  const user = shallowRef(getStoredUser())
  const canReserve = computed(() => !user.value || user.value.loma === 'klients')
  const messageLimit = 800
  const input = ref(null)
  const transcript = ref(null)
  const draft = ref('')
  const messages = ref([])
  const pending = ref('')
  const error = ref('')
  const conversation = ref(null)
  const proposal = shallowRef(null)
  const results = shallowRef(null)
  const comparisonOpen = ref(false)
  const comparisonLoaded = ref(false)
  const VehicleComparison = loadComponent(() => import('@/components/VehicleComparison.vue'), () => {
    comparisonOpen.value = false
    comparisonLoaded.value = false
  })
  let request

  function useExample (example) {
    draft.value = example.trim()
    input.value?.focus()
  }

  function reset () {
    request?.abort()
    request = undefined
    pending.value = ''
    error.value = ''
    conversation.value = null
    proposal.value = null
    results.value = null
    comparisonOpen.value = false
    messages.value = []
    draft.value = ''
    input.value?.focus()
  }

  function updateUser () {
    const next = getStoredUser()
    if (next?.persona_id !== user.value?.persona_id) reset()
    user.value = next
  }

  onMounted(() => {
    window.addEventListener('user-updated', updateUser)
    window.addEventListener('user-logged-out', updateUser)
  })
  onBeforeUnmount(() => {
    request?.abort()
    window.removeEventListener('user-updated', updateUser)
    window.removeEventListener('user-logged-out', updateUser)
  })

  async function send (action) {
    const message = draft.value.trim()
    if (pending.value || (action === 'message' && !message) || (action === 'search' && !proposal.value)) return

    const controller = new AbortController()
    request = controller
    pending.value = action
    error.value = ''
    try {
      const response = await apiFetch('/api/rental-assistant', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        signal: controller.signal,
        singleAttempt: true,
        body: JSON.stringify({ action, conversation: conversation.value, ...(action === 'message' ? { message } : {}) }),
      })
      const data = await response.json().catch(() => ({}))
      if (request !== controller) return
      if (!response.ok) {
        error.value = data.code || (response.status === 429 ? 'rate_limited' : 'generic')
        return
      }

      if (action === 'message') {
        messages.value.push({ text: message, mine: true })
        if (draft.value.trim() === message) draft.value = ''
      }
      conversation.value = data.conversation
      proposal.value = data.kind === 'confirm' ? data : null
      if (data.kind === 'results' || data.kind === 'no_matches') results.value = data
      const reply = assistantCopy[data.language] || copy.value
      const text = {
        confirm: reply.confirm,
        question: reply.questions[data.question],
        results: reply.found,
        no_matches: reply.empty,
      }[data.kind]
      messages.value = [...messages.value, { text, language: data.language }].slice(-28)
      await nextTick()
      if (transcript.value) transcript.value.scrollTop = transcript.value.scrollHeight
    } catch {
      if (request === controller) error.value = 'generic'
    } finally {
      if (request === controller) {
        request = undefined
        pending.value = ''
      }
    }
  }

  function criteria ({ filters, type_label: type }) {
    const values = {
      city: filters.city === 'ANY' ? copy.value.anyCity : filters.city,
      start: filters.start?.replace('T', ' '),
      end: filters.end?.replace('T', ' '),
      type_id: type && typeLabel(type),
      licences: filters.licences?.map(category => licenceLabel(category)).join(', '),
      budget_cents: filters.budget_cents != null && `${formatPrice(filters.budget_cents / 100)} · ${copy.value.budgets[filters.budget_basis]}`,
      gearbox: filters.gearbox && attributeLabel(filters.gearbox),
      fuel: filters.fuel && attributeLabel(filters.fuel),
      vehicle_name: filters.vehicle_name,
      min_rating: filters.min_rating && formatRating(filters.min_rating),
      min_discount: filters.min_discount && `${filters.min_discount}%`,
      max_deposit_cents: filters.max_deposit_cents != null && formatPrice(filters.max_deposit_cents / 100),
      sort: copy.value.sorts[filters.sort],
    }
    return Object.entries(values).filter(([, value]) => value)
  }

  function reason (vehicle) {
    const { filters } = results.value
    return [
      filters.type_id && typeLabel(vehicle.veids?.nosaukums),
      filters.licences?.length && licenceLabel(vehicle.vaditaja_apliecibas_kategorija),
      filters.gearbox && attributeLabel(vehicle.atrumkarba),
      filters.fuel && attributeLabel(vehicle.degvielas_veids),
      Number(vehicle.atsauksmju_skaits) > 0 && `★ ${formatRating(vehicle.videjais_vertejums)}`,
    ].filter(Boolean).join(' · ')
  }

  function listingRoute (vehicle, action) {
    return vehicleActionRoute(vehicle.transportlidzeklis_id, action, action === 'details' ? null : results.value.period)
  }

  function openListing (vehicle, action) {
    router.push(listingRoute(vehicle, action))
  }

  function openComparison () {
    comparisonPeriod.value = results.value.period
    comparisonLoaded.value = true
    comparisonOpen.value = true
  }
</script>

<style scoped>
.assistant-page { max-width: 1220px; margin-inline: auto; padding: 18px clamp(14px, 4vw, 42px) 48px; color: var(--er-text); }
.assistant-back { margin-bottom: 12px; }
.assistant-chat { max-width: 790px; margin-inline: auto; overflow: hidden; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-lg); background: var(--er-surface); }
.assistant-header, .assistant-results-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
.assistant-header { padding: clamp(14px, 3vw, 24px); border-bottom: 1px solid var(--er-stroke); }
.assistant-heading { display: flex; align-items: center; gap: 12px; }
.assistant-heading h1 { font-family: var(--er-display-font, 'Archivo', sans-serif); font-size: clamp(1.45rem, 3.2vw, 2rem); }
.assistant-icon { color: var(--er-primary-strong); }
.assistant-transcript { display: flex; flex-direction: column; align-items: flex-start; gap: 12px; max-height: 48vh; overflow-y: auto; padding: clamp(14px, 3vw, 24px); overscroll-behavior: contain; }
.assistant-bubble { max-width: min(100%, 590px); padding: 11px 15px; border-radius: var(--er-radius-md); background: var(--er-bg-soft); overflow-wrap: anywhere; white-space: pre-wrap; }
.assistant-bubble--mine { align-self: flex-end; background: var(--er-primary-soft); color: var(--er-text); }
.assistant-examples { display: flex; flex-wrap: wrap; gap: 8px; }
.assistant-examples button { padding: 8px 12px; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-sm); color: var(--er-text-muted); text-align: start; font-size: .85rem; }
.assistant-examples button:hover { color: var(--er-primary-strong); border-color: var(--er-primary-strong); }
.assistant-form, .assistant-proposal { margin: 0 clamp(14px, 3vw, 24px) clamp(14px, 3vw, 24px); }
.assistant-form { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 5px 12px; }
.assistant-form :deep(.v-input) { grid-column: 1 / -1; }
.assistant-form p, .assistant-status { font-size: .82rem; color: var(--er-text-muted); }
.assistant-status, .assistant-error { margin: 0 clamp(14px, 3vw, 24px) 12px; }
.assistant-proposal { padding: 14px; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-md); }
.assistant-proposal dl { display: flex; flex-wrap: wrap; gap: 8px 22px; margin-bottom: 14px; }
.assistant-proposal dl div { min-width: 0; overflow-wrap: anywhere; }
.assistant-proposal dt { font-size: .76rem; color: var(--er-text-muted); }
.assistant-proposal dd { font-weight: 700; }
.assistant-results { margin-top: 32px; }
.assistant-quote-hint { margin: 7px 0 16px; color: var(--er-text-muted); font-size: .88rem; }
.assistant-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 265px), 1fr)); gap: 14px; align-items: stretch; }
.assistant-result { display: flex; flex-direction: column; gap: 10px; min-width: 0; }
.assistant-result > :first-child { flex: 1; }
.assistant-explanation { padding: 13px; border: 1px solid var(--er-stroke); border-radius: var(--er-radius-md); background: var(--er-surface); font-size: .875rem; }
.assistant-explanation p { margin-top: 3px; color: var(--er-text-muted); }
.assistant-quote { margin: 12px 0; }
.assistant-quote div { display: flex; justify-content: space-between; gap: 8px; }
.assistant-quote div:last-child { margin-top: 5px; padding-top: 5px; border-top: 1px solid var(--er-stroke); font-weight: 750; }
.assistant-quote dd { text-align: end; }
@media (max-width: 480px) {
  .assistant-form { display: flex; flex-direction: column; align-items: stretch; gap: 8px; }
  .assistant-form .v-btn { align-self: flex-end; }
}
</style>
