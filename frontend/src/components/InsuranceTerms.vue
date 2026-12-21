<template>
  <section class="insurance" :class="{ compact }">
    <details v-if="!compact && specified" :open="expanded">
      <summary>
        <span class="heading">
          <v-icon icon="mdi-shield-outline" size="19" />
          <strong>{{ copy.title }}</strong>
          <v-icon class="chevron" icon="mdi-chevron-down" size="18" />
        </span>
        <span class="policies">
          <span v-for="line in policies" :key="line">{{ line }}</span>
          <b v-if="terms.deductible != null">{{ copy.deductible }} · {{ formatPrice(terms.deductible) }}</b>
        </span>
        <span v-if="warning" class="warning" role="status">
          <v-icon icon="mdi-alert-outline" size="16" /> {{ warning }}
        </span>
      </summary>
      <dl>
        <div v-if="terms.insurer"><dt>{{ copy.insurer }}</dt><dd>{{ terms.insurer }}</dd></div>
        <div><dt>{{ copy.valid_until }}</dt><dd>{{ terms.valid_until ? formatDate(terms.valid_until) : copy.unknown }}</dd></div>
        <template v-for="key in descriptions" :key="key">
          <div v-if="terms[key]"><dt>{{ copy[key] }}</dt><dd>{{ terms[key] }}</dd></div>
        </template>
      </dl>
      <p v-if="snapshot">{{ copy.saved }}</p>
      <p>{{ copy.source }}</p>
    </details>
    <div v-else class="heading">
      <v-icon icon="mdi-shield-outline" size="17" />
      <span>{{ copy.title }} · {{ specified ? policies.join(' · ') : copy.unknown }}</span>
    </div>
  </section>
</template>

<script setup>
  import { computed } from 'vue'
  import { useLocale } from '@/stores/locale'
  import { formatDate, localFields } from '@/utils/calendar'
  import { descriptions, hasTerms } from '@/utils/insurance'

  const props = defineProps({ terms: Object, expanded: Boolean, compact: Boolean, snapshot: Boolean })
  const { t, formatPrice } = useLocale()
  const copy = computed(() => t('insurance'))
  const specified = computed(() => hasTerms(props.terms))
  const expired = computed(() => props.terms?.validity === 'expired' || (!props.snapshot
    && props.terms?.valid_until && props.terms.valid_until < localFields(Date.now()).date))
  const warning = computed(() => {
    if (expired.value) return copy.value.expired
    return props.terms?.validity === 'ends_early' ? copy.value.ends_early : ''
  })
  const policies = computed(() => ['octa', 'kasko'].map(key => {
    const status = props.terms[key] || 'unknown'
    const label = expired.value && status === 'yes' ? copy.value.expired : copy.value[status]
    return key.toUpperCase() + ' — ' + label
  }))
</script>

<style scoped>
.insurance { min-width: 0; padding: 12px 14px; border-radius: var(--er-radius-md); border: 1px solid var(--er-stroke); color: var(--er-text); background: var(--er-panel-soft); font-size: .85rem; line-height: 1.5; overflow-wrap: anywhere; }
.compact { padding: 0; border: 0; color: var(--er-text-muted); background: none; font-size: .8rem; }
summary { display: grid; gap: 6px; cursor: pointer; list-style: none; }
summary::-webkit-details-marker { display: none; }
.heading { display: flex; align-items: center; gap: 7px; }
.heading strong { font-size: .94rem; }
.chevron { margin-left: auto; }
details[open] .chevron { transform: rotate(180deg); }
.policies { display: flex; flex-wrap: wrap; gap: 3px 14px; }
.policies b { color: var(--er-primary-strong); }
.warning { font-weight: 700; background: rgba(var(--v-theme-warning), .15); padding: 6px 9px; border-radius: 8px; }
dl { margin-block: 10px; padding-top: 10px; border-top: 1px solid var(--er-stroke); display: grid; gap: 8px; }
dt, p { color: var(--er-text-muted); font-size: .79rem; }
dt { font-weight: 700; }
dd { white-space: pre-line; }
</style>
