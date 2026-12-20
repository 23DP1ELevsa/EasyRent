<template>
  <v-alert
    v-if="profileIncomplete"
    class="profile-setup-notice"
    color="primary"
    icon="mdi-account-alert-outline"
    :title="copy.setup.title"
    variant="tonal"
  >
    <p>{{ copy.setup.intro }}</p>
    <p v-if="missingLabels.length > 0" class="mt-2">{{ t('profile.setup.missing', { fields: missingLabels.join(', ') }) }}</p>
  </v-alert>
  <v-form ref="formRef" class="surface profile-details account-panel" :disabled="busy" @submit.prevent="updateProfile">
    <section v-for="[title, fields] in groups" :key="title">
      <h2>{{ title }}</h2>
      <div class="fields">
        <v-text-field
          v-for="field in fields"
          :key="field"
          v-model="form[field]"
          :class="{ wide: field === 'lietotajvards' }"
          density="comfortable"
          :error-messages="fieldErrors[field]"
          :hint="field === 'epasts' && !canEnterEmail ? copy.hints.emailLocked : undefined"
          :label="fieldLabel(field, labelKeys[field])"
          :persistent-hint="field === 'epasts'"
          :placeholder="placeholders[field]"
          :readonly="field === 'epasts' && !canEnterEmail"
          :rules="rules[field]"
          :type="field === 'epasts' ? 'email' : field === 'kontakttalrunis' ? 'tel' : 'text'"
          variant="outlined"
          @update:model-value="delete fieldErrors[field]"
        />
      </div>
    </section>
    <p v-if="geocodeLoading">{{ copy.hints.geocodeLoading }}</p>
    <p v-if="geocodeError" class="text-error" role="alert">{{ geocodeError }}</p>
    <div class="d-flex ga-2 flex-wrap">
      <v-btn
        color="primary"
        :disabled="!profileIncomplete && !dirty"
        :loading="busy"
        prepend-icon="mdi-check"
        rounded="pill"
        type="submit"
      >
        {{ profileIncomplete ? copy.setup.saveAndContinue : copy.actions.save }}
      </v-btn>
      <v-btn v-if="!profileIncomplete" :disabled="busy || !dirty" variant="text" @click="reset">{{ t('common.cancel') }}</v-btn>
    </div>
  </v-form>
</template>
<script setup>
  import { computed, onBeforeUnmount, ref } from 'vue'
  import { onBeforeRouteLeave, onBeforeRouteUpdate } from 'vue-router'
  import { getStoredUser } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useProfileUpdate } from './useProfileUpdate'

  const persona = defineModel({ type: Object, required: true })
  const { t } = useLocale()
  const { loading, fieldErrors, save } = useProfileUpdate(persona)
  const profileIncomplete = computed(() => persona.value?.profile_completed === false)
  const canEnterEmail = computed(() => profileIncomplete.value && !persona.value.epasts)
  const copy = computed(() => t('profile'))
  const formRef = ref(null)
  const geocodeLoading = ref(false)
  const geocodeError = ref('')
  const busy = computed(() => loading.value || geocodeLoading.value)
  const loma = computed(() => persona.value.loma)
  const initialProviderAddress = ref({})
  const initialProviderCoords = ref({})
  const form = ref({})
  const original = ref('')
  const dirty = computed(() => JSON.stringify(form.value) !== original.value)
  const placeholders = { kontakttalrunis: '+371 26123456', latitude: '56.9496', longitude: '24.1052' }

  function reset () {
    const userData = persona.value
    form.value = { epasts: userData.epasts || '' }
    form.value.vards = userData.vards || ''
    form.value.uzvards = userData.uzvards || ''
    form.value.kontakttalrunis = userData.kontakttalrunis || ''

    if (userData.loma === 'klients' && userData.klients) {
      form.value.lietotajvards = userData.klients.lietotajvards || ''
    } else if (userData.loma === 'pakalpojumu_sniedzejs') {
      const sniedzejs = userData.pakalpojumuSniedzejs || userData.pakalpojumu_sniedzejs || null
      if (sniedzejs) {
        form.value.registracijas_numurs = sniedzejs.registracijas_numurs || ''
        form.value.iela = sniedzejs.iela || ''
        form.value.majas_numurs = sniedzejs.majas_numurs || ''
        form.value.dzivokla_numurs = sniedzejs.dzivokla_numurs || ''
        form.value.pilseta = sniedzejs.pilseta || ''
        form.value.pasta_indekss = sniedzejs.pasta_indekss || ''
        form.value.latitude = sniedzejs.latitude ?? ''
        form.value.longitude = sniedzejs.longitude ?? ''
        initialProviderAddress.value = {
          iela: form.value.iela,
          majas_numurs: form.value.majas_numurs,
          dzivokla_numurs: form.value.dzivokla_numurs,
          pilseta: form.value.pilseta,
          pasta_indekss: form.value.pasta_indekss,
        }
        initialProviderCoords.value = {
          latitude: form.value.latitude,
          longitude: form.value.longitude,
        }
      }
    }
    original.value = JSON.stringify(form.value)
    fieldErrors.value = {}
    geocodeError.value = ''
    formRef.value?.resetValidation()
  }
  reset()

  function confirmLeave () {
    return profileIncomplete.value || !dirty.value || !getStoredUser() || window.confirm(t('app.discardPrompt'))
  }
  function beforeUnload (event) {
    if (dirty.value && !profileIncomplete.value) {
      event.preventDefault()
      event.returnValue = true
    }
  }
  function beforeLogout (event) {
    if (!confirmLeave()) event.preventDefault()
  }
  onBeforeRouteLeave(confirmLeave)
  onBeforeRouteUpdate((to, from) => to.query.section === from.query.section || confirmLeave())
  window.addEventListener('beforeunload', beforeUnload)
  window.addEventListener('before-logout', beforeLogout)
  onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', beforeUnload)
    window.removeEventListener('before-logout', beforeLogout)
  })

  const labelKeys = {
    vards: 'firstName',
    uzvards: 'lastName',
    dzivokla_numurs: 'apartmentNumber',
    latitude: 'latitude',
    longitude: 'longitude',
    epasts: 'email',
    kontakttalrunis: 'phone',
    lietotajvards: 'username',
    registracijas_numurs: 'registrationNumber',
    iela: 'street',
    majas_numurs: 'houseNumber',
    pilseta: 'city',
    pasta_indekss: 'postalCode',
  }
  const missingLabels = computed(() => (persona.value?.profile_missing_fields || [])
    .filter(field => !String(form.value[field] ?? '').trim())
    .map(field => copy.value.fields[labelKeys[field]])
    .filter(Boolean))

  function fieldLabel (field, key) {
    const label = copy.value.fields[key]
    return profileIncomplete.value && !['uzvards', 'dzivokla_numurs'].includes(field) && (field !== 'epasts' || canEnterEmail.value) ? `${label} *` : label
  }

  const requiredRule = value => !!String(value ?? '').trim() || t('common.required')
  const validEmailRule = value => /.+@.+\..+/.test(value || '') || t('auth.messages.emailInvalid')

  function profileRules (rules) {
    return profileIncomplete.value ? [requiredRule, ...rules] : rules
  }
  // Formas validācijas noteikumi pa laukiem.
  const nameRules = [
    v => !!v || copy.value.validation.firstNameRequired,
    v => (profileIncomplete.value && v === persona.value?.vards)
      || (v && v.trim().length >= 2)
      || copy.value.validation.firstNameMin,
  ]

  const phoneRules = [
    v => !v || (v && v.length >= 6) || copy.value.validation.phoneMin,
    v => !v || (v && v.length <= 20) || copy.value.validation.phoneMax,
    v => !v || /^\+?[0-9 \-()]+$/.test(v) || copy.value.validation.phoneInvalid,
  ]

  const usernameRules = [
    v => !!v || copy.value.validation.usernameRequired,
    v => (v && v.length >= 3) || copy.value.validation.usernameMin,
  ]

  const regNumRules = [
    v => !v || (v && v.length > 0) || copy.value.validation.regNumRequired,
  ]

  const streetRules = [
    v => !v || (v && v.length > 0) || copy.value.validation.streetRequired,
  ]

  const houseNumberRules = [
    v => !v || (v && v.length > 0) || copy.value.validation.houseRequired,
  ]

  const cityRules = [
    v => !v || (v && v.length > 0) || copy.value.validation.cityRequired,
  ]

  const postalCodeRules = [
    v => !v || (v && v.length > 0) || copy.value.validation.postalRequired,
  ]
  const groups = computed(() => [
    [copy.value.sections.basic, ['vards', 'uzvards']],
    [t('dashboard.contact'), ['epasts', 'kontakttalrunis']],
    loma.value === 'klients'
      ? [copy.value.sections.client, ['lietotajvards']]
      : [copy.value.sections.provider, [
        'registracijas_numurs', 'iela', 'majas_numurs', 'dzivokla_numurs', 'pilseta', 'pasta_indekss',
        ...profileIncomplete.value ? [] : ['latitude', 'longitude'],
      ]],
  ])
  const coordinate = max => value => value === '' || Math.abs(Number(value)) <= max || t('dashboard.coordinate', { max })
  const rules = computed(() => ({
    vards: nameRules,
    epasts: canEnterEmail.value ? [requiredRule, validEmailRule] : [],
    kontakttalrunis: profileRules(phoneRules),
    lietotajvards: usernameRules,
    registracijas_numurs: profileRules(regNumRules),
    iela: profileRules(streetRules),
    majas_numurs: profileRules(houseNumberRules),
    pilseta: profileRules(cityRules),
    pasta_indekss: profileRules(postalCodeRules),
    latitude: [coordinate(90)],
    longitude: [coordinate(180)],
  }))

  function buildFullAddress () {
    const parts = [
      form.value.iela,
      form.value.majas_numurs,
      form.value.pilseta,
      form.value.pasta_indekss,
      'Latvia',
    ].filter(part => part && String(part).trim().length > 0)
    return parts.join(', ')
  }

  function hasMinimalAddress () {
    return Boolean(form.value.iela && form.value.pilseta)
  }

  function isProviderAddressChanged () {
    return [
      ['iela', form.value.iela, initialProviderAddress.value.iela],
      ['majas_numurs', form.value.majas_numurs, initialProviderAddress.value.majas_numurs],
      ['dzivokla_numurs', form.value.dzivokla_numurs, initialProviderAddress.value.dzivokla_numurs],
      ['pilseta', form.value.pilseta, initialProviderAddress.value.pilseta],
      ['pasta_indekss', form.value.pasta_indekss, initialProviderAddress.value.pasta_indekss],
    ].some(([, current, original]) => String(current ?? '').trim() !== String(original ?? '').trim())
  }

  function areProviderCoordsChanged () {
    return [
      ['latitude', form.value.latitude, initialProviderCoords.value.latitude],
      ['longitude', form.value.longitude, initialProviderCoords.value.longitude],
    ].some(([, current, original]) => String(current ?? '').trim() !== String(original ?? '').trim())
  }

  async function geocodeCoordinates (address) {
    if (!address) return null
    const controller = new AbortController()
    const timeout = setTimeout(() => controller.abort(), 6000)
    geocodeLoading.value = true
    geocodeError.value = ''
    try {
      const url = `https://nominatim.openstreetmap.org/search?format=json&limit=1&q=${encodeURIComponent(address)}`
      const response = await fetch(url, { signal: controller.signal })
      const data = await response.json()
      if (!Array.isArray(data) || data.length === 0) return null
      const result = data[0]
      return {
        lat: result?.lat ? Number(result.lat) : null,
        lng: result?.lon ? Number(result.lon) : null,
      }
    } catch {
      return null
    } finally {
      clearTimeout(timeout)
      geocodeLoading.value = false
    }
  }

  async function updateProfile () {
    if (busy.value || (!profileIncomplete.value && !dirty.value)) return
    fieldErrors.value = {}
    if (!(await formRef.value.validate()).valid) return
    const wasIncomplete = profileIncomplete.value
    const updateData = {}
    if (canEnterEmail.value) updateData.epasts = form.value.epasts
    if (form.value.vards) updateData.vards = form.value.vards
    if (form.value.uzvards) updateData.uzvards = form.value.uzvards
    if (form.value.kontakttalrunis) updateData.kontakttalrunis = form.value.kontakttalrunis

    if (loma.value === 'klients' && form.value.lietotajvards) {
      updateData.lietotajvards = form.value.lietotajvards
    } else if (loma.value === 'pakalpojumu_sniedzejs') {
      if (form.value.registracijas_numurs) updateData.registracijas_numurs = form.value.registracijas_numurs
      if (form.value.iela) updateData.iela = form.value.iela
      if (form.value.majas_numurs) updateData.majas_numurs = form.value.majas_numurs
      if (form.value.pilseta) updateData.pilseta = form.value.pilseta
      if (form.value.pasta_indekss) updateData.pasta_indekss = form.value.pasta_indekss
      const apartmentNumber = String(form.value.dzivokla_numurs ?? '').trim()
      const initialApartmentNumber = String(initialProviderAddress.value.dzivokla_numurs ?? '').trim()
      if (apartmentNumber !== initialApartmentNumber) {
        updateData.dzivokla_numurs = apartmentNumber || null
      }
      const addressChanged = isProviderAddressChanged()
      const coordsChanged = areProviderCoordsChanged()
      const needsCoords = form.value.latitude === '' || form.value.longitude === ''
      const shouldGeocode = (needsCoords || addressChanged) && !coordsChanged
      if (shouldGeocode) {
        if (hasMinimalAddress()) {
          const address = buildFullAddress()
          const coords = await geocodeCoordinates(address)
          if (coords && coords.lat !== null && coords.lng !== null) {
            form.value.latitude = coords.lat
            form.value.longitude = coords.lng
            geocodeError.value = ''
          } else if (address && !wasIncomplete) {
            geocodeError.value = copy.value.editErrors.geocodeFailed
            return
          }
        } else {
          geocodeError.value = copy.value.editErrors.geocodeAddress
          return
        }
      }
      if (form.value.latitude !== '') updateData.latitude = Number(form.value.latitude)
      if (form.value.longitude !== '') updateData.longitude = Number(form.value.longitude)
    }
    if (await save(updateData)) reset()
  }
</script>

<style scoped>
.fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px 16px; margin-top: 16px; }
.wide { grid-column: 1 / -1; }
section + section { margin-top: 12px; }
@media (max-width: 650px) { .fields { grid-template-columns: minmax(0, 1fr); } }
</style>
