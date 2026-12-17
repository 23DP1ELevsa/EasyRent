<template>
  <section :aria-busy="busy" class="stripe-form">
    <h3>{{ t('payment.method') }}</h3>
    <div :inert="busy || disabled">
      <div ref="expressHost" aria-label="Google Pay" :class="{ unavailable: !googlePay }" />
      <div class="card-label">
        <v-icon icon="mdi-credit-card-outline" size="20" />
        {{ t('payment.card') }}
      </div>
      <v-progress-linear v-if="!ready && !loadError" color="primary" indeterminate />
      <div ref="cardHost" />
    </div>
    <v-alert
      v-if="error"
      density="compact"
      role="alert"
      type="error"
      variant="tonal"
    >
      {{ error }}
      <v-btn v-if="loadError" size="small" variant="text" @click="emit('retry')">{{ t('rental.retry') }}</v-btn>
    </v-alert>
    <v-btn
      v-if="intent.status === 'requires_action'"
      block
      :disabled="busy || disabled || !ready"
      variant="outlined"
      @click="confirm(null, true)"
    >{{ t('payment.authenticate') }}</v-btn>
    <v-btn
      block
      class="pay"
      color="primary"
      :disabled="!ready || disabled || busy"
      :loading="busy"
      size="large"
      variant="flat"
      @click="confirm()"
    >{{ t('payment.pay') }}</v-btn>
  </section>
</template>

<script setup>
  import { loadStripe } from '@stripe/stripe-js/pure'
  import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
  import { useTheme } from 'vuetify'
  import { useLocale } from '@/stores/locale'

  const props = defineProps({
    intent: { type: Object, required: true },
    returnUrl: { type: String, required: true },
    deadline: { type: Number, required: true },
    disabled: Boolean,
  })
  const emit = defineEmits(['busy', 'verify', 'retry'])
  const { t, locale } = useLocale()
  const theme = useTheme()
  const cardHost = ref(null)
  const expressHost = ref(null)
  const googlePay = ref(false)
  const ready = ref(false)
  const busy = ref(false)
  const loadError = ref(false)
  const error = ref(props.intent.failed ? t('payment.failed') : '')
  let stripe, elements, card, express, disposed = false

  function appearance () {
    const { dark, colors } = theme.current.value
    return {
      theme: dark ? 'night' : 'stripe',
      variables: {
        colorPrimary: colors.primary, colorBackground: colors.surface, colorText: colors.accent,
        colorDanger: colors.error, borderRadius: '10px', fontFamily: 'system-ui, sans-serif',
      },
    }
  }

  function unavailable () {
    loadError.value = true
    error.value = t('payment.syncError')
  }

  onMounted(async () => {
    try {
      if (!props.intent.publishable_key?.startsWith('pk_test_')) return unavailable()
      stripe = await loadStripe(props.intent.publishable_key, { locale: locale.value })
      if (disposed) return
      elements = stripe.elements({ clientSecret: props.intent.client_secret, locale: locale.value, appearance: appearance() })
      card = elements.create('payment', { wallets: { applePay: 'never', googlePay: 'never', link: 'never' } })
      card.on('ready', () => {
        ready.value = true
      })
      card.on('loaderror', unavailable)
      card.mount(cardHost.value)
      express = elements.create('expressCheckout', {
        paymentMethods: {
          googlePay: 'auto', applePay: 'never', link: 'never', paypal: 'never', klarna: 'never', amazonPay: 'never',
        },
      })
      express.on('ready', event => {
        googlePay.value = !!event.availablePaymentMethods?.googlePay
      })
      express.on('loaderror', () => {
        googlePay.value = false
      })
      express.on('confirm', event => confirm(event))
      express.mount(expressHost.value)
    } catch {
      unavailable()
    }
  })

  watch([() => theme.current.value.dark, locale], () => elements?.update({ appearance: appearance(), locale: locale.value }))
  onBeforeUnmount(() => {
    disposed = true
    card?.destroy()
    express?.destroy()
  })

  async function confirm (event, resume = false) {
    if (busy.value || props.disabled || performance.now() >= props.deadline) {
      event?.paymentFailed()
      return
    }
    busy.value = true
    emit('busy', true)
    error.value = ''
    let verify = false
    try {
      const validation = resume ? {} : await elements.submit()
      if (validation.error) {
        error.value = validation.error.message || t('payment.failed')
        event?.paymentFailed()
        return
      }
      if (performance.now() >= props.deadline || disposed) {
        event?.paymentFailed()
        verify = true
        return
      }
      const result = resume
        ? await stripe.handleNextAction({ clientSecret: props.intent.client_secret })
        : await stripe.confirmPayment({
          elements, confirmParams: { return_url: props.returnUrl }, redirect: 'if_required',
        })
      if (result.error) {
        event?.paymentFailed()
        const customerError = ['card_error', 'validation_error'].includes(result.error.type)
        error.value = customerError && result.error.message ? result.error.message : t('payment.failed')
        verify = !customerError
      } else {
        verify = true
      }
    } catch {
      verify = true
    } finally {
      busy.value = false
      emit('busy', false)
      if (verify && !disposed) emit('verify')
    }
  }
</script>

<style scoped>
.stripe-form { display: grid; min-width: 0; gap: 14px; align-content: start; }
.card-label { display: flex; align-items: center; gap: 8px; margin-bottom: 12px; font-size: .92rem; font-weight: 700; }
[aria-label="Google Pay"]:not(.unavailable) { margin-bottom: 16px; }
.unavailable { height: 0; overflow: hidden; visibility: hidden; }
</style>
