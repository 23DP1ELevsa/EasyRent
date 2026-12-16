<template>
  <div class="payment-time">
    <span>{{ t('payment.left') }}</span>
    <strong :class="time.color" role="timer">{{ time.text }}</strong>
  </div>
</template>

<script setup>
  import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { remainingTime } from '@/utils/paymentTime'

  const props = defineProps({ deadline: { type: Number, required: true } })
  const emit = defineEmits(['sync', 'elapsed'])
  const { t } = useLocale()
  const time = ref(remainingTime(props.deadline))
  let timer
  let nextSync = 0

  function sync () {
    if (document.hidden) return
    nextSync = performance.now() + 30_000
    emit('sync')
  }

  function tick () {
    const previous = time.value.seconds
    const current = remainingTime(props.deadline)
    if (current.seconds !== previous) time.value = current
    if (time.value.seconds === 0 && previous > 0) {
      emit('elapsed')
      sync()
    } else if (performance.now() >= nextSync && !document.hidden) sync()
  }

  function resume () {
    if (document.hidden) return
    nextSync = 0
    tick()
  }

  watch(() => props.deadline, () => {
    nextSync = performance.now() + 30_000
    tick()
  }, { immediate: true })
  onMounted(() => {
    timer = setInterval(tick, 250)
    document.addEventListener('visibilitychange', resume)
    window.addEventListener('pageshow', resume)
    window.addEventListener('online', resume)
  })
  onBeforeUnmount(() => {
    clearInterval(timer)
    document.removeEventListener('visibilitychange', resume)
    window.removeEventListener('pageshow', resume)
    window.removeEventListener('online', resume)
  })
</script>

<style scoped>
.payment-time { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 12px; font-size: .88rem; font-weight: 700; }
strong { font-size: 1.4em; font-variant-numeric: tabular-nums; letter-spacing: .04em; }
</style>
