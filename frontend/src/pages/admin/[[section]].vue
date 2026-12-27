<template>
  <v-layout class="admin-layout">
    <v-navigation-drawer
      class="admin-sidebar"
      :model-value="mdAndUp || drawer"
      :permanent="mdAndUp"
      :temporary="!mdAndUp"
      width="252"
      @update:model-value="value => { if (!mdAndUp) drawer = value }"
    >
      <div class="admin-brand">
        <RouterLink aria-label="EasyRent" :to="ADMIN_ROUTE"><BrandLogo /></RouterLink>
        <span>{{ label('administration') }}</span>
      </div>
      <v-list :aria-label="label('navigation')" class="admin-navigation" density="comfortable" nav>
        <v-list-item
          v-for="(entry, key) in sections"
          :key="key"
          :active="section === key"
          :prepend-icon="entry.icon"
          rounded="lg"
          :title="label(key)"
          :to="sectionPath(key)"
          @click="closeMobileDrawer"
        />
      </v-list>
      <template #append>
        <div class="admin-sidebar__footer">
          <v-list-item prepend-icon="mdi-arrow-top-right" rounded="lg" :title="label('publicSite')" :to="HOME_ROUTE" />
        </div>
      </template>
    </v-navigation-drawer>

    <v-app-bar class="admin-bar" elevation="0" height="64">
      <v-btn
        v-if="!mdAndUp"
        :aria-expanded="drawer"
        :aria-label="label('navigation')"
        icon="mdi-menu"
        @click="drawer = !drawer"
      />
      <div class="admin-bar__section"><v-icon :icon="definition.icon" size="18" />{{ label(section) }}</div>
      <v-spacer />
      <NotificationCenter admin />
      <AppPreferences />
      <v-btn :aria-label="t('app.auth.logout')" icon="mdi-logout" size="small" @click="logout" />
    </v-app-bar>

    <v-main id="page-start" class="admin-main" tabindex="-1">
      <div class="admin-content">
        <header class="admin-content__header">
          <div class="d-flex align-center ga-2">
            <h1>{{ label(section) }}</h1>
            <v-btn
              v-if="!definition.editor"
              :aria-label="t('claims.refresh')"
              icon="mdi-refresh"
              :loading="loading"
              size="small"
              variant="text"
              @click="refresh"
            />
          </div>
          <v-btn-toggle
            v-if="section === 'dashboard'"
            v-model="days"
            :aria-label="label('period')"
            color="primary"
            density="compact"
            divided
            mandatory
            variant="outlined"
          >
            <v-btn v-for="range in [7, 30, 90]" :key="range" :value="range">{{ label('days', { count: range }) }}</v-btn>
          </v-btn-toggle>
          <v-btn v-if="section === 'categories'" color="primary" prepend-icon="mdi-plus" @click="openCategory()">{{ label('newCategory') }}</v-btn>
        </header>

        <v-alert v-if="error" class="mb-4" type="error" variant="tonal">
          {{ error }}
          <v-btn size="small" variant="text" @click="refresh">{{ label('retry') }}</v-btn>
        </v-alert>
        <v-alert
          v-if="success"
          class="mb-4"
          closable
          type="success"
          variant="tonal"
          @click:close="success = ''"
        >{{ success }}</v-alert>

        <template v-if="section === 'dashboard'">
          <v-progress-linear v-if="loading && dashboard" color="primary" indeterminate />
          <v-skeleton-loader v-if="loading && !dashboard" :aria-label="label('loading')" type="card, card" />
          <AdminDashboard v-else-if="dashboard && !error" :aria-busy="loading" :data="dashboard" />
        </template>

        <AdminFaq v-else-if="section === 'faq'" />
        <AdminContentPages v-else-if="section === 'content'" />

        <section v-else :aria-label="label(section)" class="admin-table-panel">
          <div class="admin-filters">
            <v-btn
              v-if="!mdAndUp"
              :aria-expanded="expanded"
              prepend-icon="mdi-filter-outline"
              size="small"
              @click="expanded = !expanded"
            >
              {{ label('filters') }} · {{ filterCount }}
            </v-btn>
            <v-text-field
              v-model="filters.q"
              clearable
              density="compact"
              hide-details
              :label="label('search')"
              prepend-inner-icon="mdi-magnify"
              variant="outlined"
            />
            <v-chip v-if="filters.record" closable @click:close="delete filters.record">{{ label('record') }} #{{ filters.record }}</v-chip>
            <template v-for="filter in visibleFilters" :key="filter.key">
              <v-select
                v-if="filter.options"
                v-model="filters[filter.key]"
                clearable
                density="compact"
                hide-details
                :items="choices(filter.options)"
                :label="label(filter.label)"
                variant="outlined"
              />
              <DateField
                v-else-if="filter.type === 'date'"
                v-model="filters[filter.key]"
                clearable
                density="compact"
                hide-details
                :label="label(filter.label)"
                variant="outlined"
              />
              <v-text-field
                v-else
                v-model="filters[filter.key]"
                clearable
                density="compact"
                hide-details
                :label="label(filter.label)"
                :min="filter.type === 'number' ? 1 : undefined"
                :type="filter.type"
                variant="outlined"
              />
            </template>
            <v-btn
              :aria-label="label('reset')"
              icon="mdi-filter-off-outline"
              size="small"
              :title="label('reset')"
              variant="text"
              @click="clearFilters"
            />
          </div>

          <div class="table-tools">
            <span>{{ label('results') }} · {{ number(total) }}</span>
            <v-select
              v-if="!mdAndUp"
              density="compact"
              hide-details
              :items="sortOptions"
              :label="label('sort')"
              :model-value="sortKey"
              variant="outlined"
              @update:model-value="sortBy"
            />
            <v-btn
              v-if="!mdAndUp"
              :aria-label="label('sort')"
              :icon="direction === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down'"
              size="small"
              variant="tonal"
              @click="sortBy(sortKey || definition.id)"
            />
          </div>
          <v-progress-linear v-if="loading && rows.length" :aria-label="label('loading')" color="primary" indeterminate />
          <v-table
            v-if="rows.length > 0 || loading"
            :aria-busy="loading"
            :aria-label="label(section)"
            class="records-table"
            density="compact"
          >
            <thead>
              <tr>
                <th v-for="column in definition.columns" :key="column.key" :aria-sort="sortAria(column)" scope="col">
                  <button v-if="column.sort" class="sort-button" type="button" @click="sortBy(column.sort)">
                    {{ label(column.label) }}
                    <v-icon :icon="sortKey === column.sort ? (direction === 'asc' ? 'mdi-arrow-up' : 'mdi-arrow-down') : 'mdi-unfold-more-horizontal'" size="15" />
                  </button>
                  <span v-else>{{ label(column.label) }}</span>
                </th>
                <th scope="col">{{ label('action') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="loading && !rows.length">
                <td :colspan="definition.columns.length + 1" class="pa-2"><ContentSkeleton :count="5" :label="label('loading')" /></td>
              </tr>
              <tr v-for="row in rows" :key="row[definition.id]">
                <td v-for="column in definition.columns" :key="column.key" :data-label="label(column.label)">
                  <v-chip v-if="section === 'claims' && row.priority_at && column.key === 'rezervacija_id'" color="warning" size="small">{{ t('claims.urgent') }}</v-chip>
                  <v-chip v-if="['state', 'lifecycle'].includes(column.format)" :color="stateColor(column.read(row))" size="small" variant="tonal">
                    {{ format(column.read(row), column.format) }}
                  </v-chip>
                  <span v-else class="record-cell" :title="String(format(column.read(row), column.format))">{{ format(column.read(row), column.format) }}</span>
                </td>
                <td><v-btn
                  :aria-label="`${label('openDetails')} #${row[definition.id]}`"
                  color="primary"
                  size="small"
                  variant="text"
                  @click="openDetails(row)"
                >{{ label('openDetails') }}</v-btn></td>
              </tr>
            </tbody>
          </v-table>
          <EmptyState v-else-if="!error" :title="label('empty')">
            <v-btn v-if="Object.values(filters).some(Boolean)" variant="text" @click="clearFilters()">{{ label('reset') }}</v-btn>
          </EmptyState>
          <div class="admin-pagination">
            <v-select
              v-model="perPage"
              density="compact"
              hide-details
              :items="[10, 25, 50, 100]"
              :label="label('rowCount')"
              variant="outlined"
            />
            <span>{{ label('tablePage', { page, total: lastPage }) }}</span>
            <v-pagination v-model="page" density="compact" :length="lastPage" :total-visible="4" />
          </div>
        </section>
      </div>
    </v-main>

    <v-dialog :model-value="detailOpen" :fullscreen="xs" :max-width="820" scrollable @update:model-value="closeDetail">
      <v-card v-if="selected">
        <v-card-title>{{ label('details') }} · #{{ selected[definition.id] }}</v-card-title>
        <v-card-text>
          <v-alert v-if="detailError" type="error" variant="tonal">{{ detailError }}</v-alert>
          <v-skeleton-loader v-if="detailLoading" :aria-label="label('loading')" type="article" />
          <AdminRecordDetails
            v-else-if="!detailError"
            :details="details"
            :row="selected"
            :section="section"
            @changed="depositChanged"
            @restriction-page="loadDetails"
            @revoke="openRevoke"
          />
        </v-card-text>
        <v-card-actions class="flex-wrap">
          <v-btn v-if="section === 'users' && !selected.removed_at && !detailError" color="warning" variant="tonal" @click="openRestriction()">{{ label('restrict') }}</v-btn>
          <v-btn v-if="section === 'categories'" color="primary" @click="openCategory(selected)">{{ label('editCategory') }}</v-btn>
          <v-btn v-if="section === 'categories'" color="warning" variant="tonal" @click="openAvailability">{{ label(selected.deactivated_at ? 'restore' : 'deactivate') }}</v-btn>
          <v-btn v-if="section === 'vehicles' || section === 'reviews'" color="warning" variant="tonal" @click="openVisibility">{{ label(selected.moderation_hidden_at ? 'restore' : 'hide') }}</v-btn>
          <v-btn v-if="section === 'reports' && openReport && !detailLoading && !detailError" color="primary" variant="tonal" @click="openDecision">{{ label('decide') }}</v-btn>
          <v-btn
            v-if="section === 'reports' && selected.objekta_veids === 'message' && details?.target?.sender && !details.target.sender.deleted_at"
            color="warning"
            variant="tonal"
            @click="openRestriction(details.target.sender.persona_id, messagingRestriction, selected.iemesls)"
          >{{ label('restrictMessageSender') }}</v-btn>
          <v-spacer />
          <v-btn @click="closeDetail()">{{ label('close') }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-dialog :max-width="540" :model-value="Boolean(change)" :persistent="saving" @update:model-value="closeChange">
      <v-card v-if="change">
        <v-form @submit.prevent="submitChange">
          <v-card-title>{{ label(change.title) }}<span v-if="change.id"> · #{{ change.id }}</span></v-card-title>
          <v-card-text class="d-grid">
            <v-alert v-if="changeError" class="mb-3" type="error" variant="tonal">{{ changeError }}</v-alert>
            <template v-if="change.kind === 'restriction'">
              <v-select v-model="change.data.veids" :items="choices(restrictionTypes)" :label="label('restrictionType')" variant="outlined" />
              <v-select
                v-model="change.data.iemesla_kods"
                clearable
                :items="choices(allReportReasons)"
                :label="label('reasonCategory')"
                variant="outlined"
              />
              <v-select v-model="change.data.duration" :items="choices(durations)" :label="label('duration')" variant="outlined" />
              <template v-if="change.data.duration === 'custom'">
                <DateField v-model="change.date" :label="label('end')" required variant="outlined" />
                <TimeField v-model="change.time" :label="t('map.endTime') + ' · ' + zone" required variant="outlined" />
                <v-checkbox v-if="repeated(change)" v-model="change.late" :label="t('rental.second')" />
              </template>
            </template>
            <template v-if="change.kind === 'category'">
              <v-text-field
                v-model="change.data.nosaukums"
                :label="label('categoryName')"
                maxlength="50"
                required
                variant="outlined"
              />
              <v-text-field v-model="change.data.tips" :label="label('slug')" maxlength="50" variant="outlined" />
            </template>
            <v-select
              v-if="change.kind === 'report'"
              v-model="change.data.statuss"
              :items="choices(change.options)"
              :label="label('status')"
              variant="outlined"
            />
            <v-textarea
              v-model="change.data.iemesls"
              :label="label(change.kind === 'report' ? 'decision' : 'reason')"
              maxlength="2000"
              required
              rows="3"
              variant="outlined"
            />
          </v-card-text>
          <v-card-actions class="justify-end">
            <v-btn :disabled="saving" variant="text" @click="closeChange()">{{ label('cancel') }}</v-btn>
            <v-btn
              color="primary"
              :disabled="!change.data.iemesls.trim()"
              :loading="saving"
              type="submit"
              variant="flat"
            >{{ label('confirm') }}</v-btn>
          </v-card-actions>
        </v-form>
      </v-card>
    </v-dialog>
  </v-layout>
</template>

<script setup>
  import { computed, onUnmounted, ref, watch } from 'vue'
  import { useRoute, useRouter } from 'vue-router'
  import { useDisplay } from 'vuetify'
  import AdminDashboard from '@/admin/AdminDashboard.vue'
  import AdminContentPages from '@/admin/AdminContentPages.vue'
  import AdminFaq from '@/admin/AdminFaq.vue'
  import AdminRecordDetails from '@/admin/AdminRecordDetails.vue'
  import { stateColor, useAdminFormat } from '@/admin/format'
  import { allReportReasons, durations, messagingRestriction, restrictionTypes, sectionPath, sections } from '@/admin/sections'
  import AppPreferences from '@/components/AppPreferences.vue'
  import BrandLogo from '@/components/BrandLogo.vue'
  import ContentSkeleton from '@/components/ContentSkeleton.vue'
  import EmptyState from '@/components/EmptyState.vue'
  import { confirmUnsavedChanges, finishLogoutNavigation, useUnsavedChanges } from '@/components/useUnsavedChanges'
  import DateField from '@/components/DateField.vue'
  import NotificationCenter from '@/components/NotificationCenter.vue'
  import TimeField from '@/components/TimeField.vue'
  import { ADMIN_ROUTE, AUTH_ROUTE, HOME_ROUTE } from '@/router/paths'
  import { apiFetch, logoutRequest } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { instant, repeated, zone } from '@/utils/calendar'

  const route = useRoute()
  const router = useRouter()
  const { mdAndUp, xs } = useDisplay()
  const { t, locale } = useLocale()
  const { label, status, format, number } = useAdminFormat()
  const drawer = ref(false)
  const section = computed(() => Object.hasOwn(sections, route.params.section) ? route.params.section : 'dashboard')
  const definition = computed(() => sections[section.value])
  const days = ref(30)
  const filters = ref({})
  const expanded = ref(false)
  const total = ref(0)
  const visibleFilters = computed(() => mdAndUp.value || expanded.value ? definition.value.filters ?? [] : [])
  const filterCount = computed(() => Object.entries(filters.value).filter(([key, value]) => key !== 'q' && value != null && value !== '').length)
  const sortOptions = computed(() => (definition.value.columns ?? []).filter(c => c.sort).map(c => ({ title: label(c.label), value: c.sort })))
  const sortKey = ref(null)
  const direction = ref('desc')
  const perPage = ref(25)
  const page = ref(1)
  const lastPage = ref(1)
  const loading = ref(true)
  const error = ref('')
  const success = ref('')
  const dashboard = ref(null)
  const rows = ref([])
  const selected = ref(null)
  const details = ref(null)
  const detailOpen = ref(false)
  const detailLoading = ref(false)
  const detailError = ref('')
  const change = ref(null)
  const saving = ref(false)
  const changeError = ref('')
  const savedChange = ref('')
  const changeFields = () => JSON.stringify([change.value?.data, change.value?.date, change.value?.time, change.value?.late])
  const confirmChangeDiscard = useUnsavedChanges(() => Boolean(change.value) && changeFields() !== savedChange.value, {
    leaves: (to, from) => to.fullPath !== from.fullPath,
  })

  async function closeDetail (open) {
    if (!open && await confirmUnsavedChanges()) detailOpen.value = false
  }

  async function closeChange (open) {
    if (!open && !saving.value && await confirmChangeDiscard()) change.value = null
  }
  let listRequest, detailRequest, timer
  let linkedRecord

  const openReport = computed(() => ['jauns', 'izskatisana'].includes(selected.value?.statuss))
  function choices (options) {
    return options.map(option => typeof option === 'object'
      ? { title: option.label ? label(option.label) : status(option.key), value: option.value }
      : { title: typeof option === 'number' ? String(option) : status(option), value: option })
  }

  watch([section, () => route.query], () => {
    detailRequest?.abort()
    detailOpen.value = false
    change.value = null
    rows.value = []
    dashboard.value = null
    success.value = ''
    total.value = 0
    detailLoading.value = false
    selected.value = null
    sortKey.value = section.value === 'claims' ? null : definition.value.id ?? null
    direction.value = 'desc'
    linkedRecord = route.query.record || (section.value === 'claims' ? route.query.claim : null)
    expanded.value = false
    clearFilters(route.query)
  }, { immediate: true })

  watch([filters, sortKey, direction, perPage], () => {
    page.value = 1
    queueRefresh()
  }, { deep: true })
  watch([page, days, locale], queueRefresh)
  onUnmounted(() => {
    clearTimeout(timer)
    listRequest?.abort()
    detailRequest?.abort()
  })

  function clearFilters (query = {}) {
    if (query !== route.query) linkedRecord = null
    const allowed = ['q', 'record', ...(definition.value.filters ?? []).map(filter => filter.key)]
    filters.value = Object.fromEntries(allowed.filter(key => typeof query[key] === 'string').map(key => [key, query[key]]))
    if (linkedRecord) filters.value.record = linkedRecord
    if (section.value === 'reports' && Object.keys(filters.value).length === 0 && query === route.query) filters.value.status = 'open'
    page.value = 1
    queueRefresh(0)
  }

  function queueRefresh (wait = 160) {
    clearTimeout(timer)
    listRequest?.abort()
    if (definition.value.editor) {
      error.value = ''
      loading.value = false
      return
    }
    loading.value = true
    timer = setTimeout(refresh, typeof wait === 'number' ? wait : 160)
  }

  async function json (path, options) {
    const response = await apiFetch(`/api/admin/${path}`, { cache: 'no-store', ...options })
    const data = await response.json()
    if (!response.ok) throw new Error(Object.values(data.errors ?? {})[0]?.[0] || data.message || label('error'))
    return data
  }

  async function refresh () {
    clearTimeout(timer)
    listRequest?.abort()
    const controller = new AbortController()
    listRequest = controller
    const current = section.value
    loading.value = true
    error.value = ''
    try {
      const query = new URLSearchParams()
      if (current === 'dashboard') {
        query.set('days', days.value)
      } else {
        for (const [key, value] of Object.entries(filters.value)) {
          if (value !== null && value !== undefined && String(value).trim()) query.set(key, String(value).trim())
        }
        query.set('page', page.value)
        query.set('per_page', perPage.value)
        query.set('direction', direction.value)
        if (sortKey.value) query.set('sort', sortKey.value)
      }
      const data = await json(`${current}?${query}`, { signal: controller.signal })
      if (controller.signal.aborted) return
      if (current === 'dashboard') {
        dashboard.value = data
      } else {
        total.value = data.total ?? data.data.length
        lastPage.value = Math.max(1, data.last_page)
        if (page.value > lastPage.value) page.value = lastPage.value
        rows.value = data.data
        if (linkedRecord) {
          const row = rows.value.find(item => String(item[definition.value.id]) === linkedRecord)
          linkedRecord = null
          if (row) openDetails(row)
        }
      }
    } catch (error_) {
      if (!controller.signal.aborted) {
        error.value = error_ instanceof TypeError || error_ instanceof SyntaxError ? label('error') : error_.message
        rows.value = []
      }
    } finally {
      if (listRequest === controller && !controller.signal.aborted) loading.value = false
    }
  }

  function sortAria (column) {
    if (!column.sort) return undefined
    return sortKey.value === column.sort ? (direction.value === 'asc' ? 'ascending' : 'descending') : 'none'
  }

  function sortBy (key) {
    direction.value = sortKey.value === key && direction.value === 'asc' ? 'desc' : 'asc'
    sortKey.value = key
  }

  function closeMobileDrawer () {
    if (!mdAndUp.value) drawer.value = false
  }

  async function logout () {
    if (!await confirmUnsavedChanges()) return
    if (await logoutRequest()) await finishLogoutNavigation(router, AUTH_ROUTE, true)
  }

  function depositChanged (record) {
    if (record && selected.value?.rezervacija_id === record.rezervacija_id) Object.assign(selected.value, record)
    else detailOpen.value = false
    refresh()
  }

  function openDetails (row) {
    selected.value = row
    details.value = null
    detailError.value = ''
    detailOpen.value = true
    loadDetails()
  }

  async function loadDetails (restrictionPage = 1) {
    if (!['users', 'vehicles', 'reports', 'bookings', 'deposits', 'payments'].includes(section.value)) return
    detailRequest?.abort()
    const controller = new AbortController()
    detailRequest = controller
    const current = section.value
    detailLoading.value = true
    detailError.value = ''
    try {
      const suffix = current === 'users' ? '?restriction_page=' + restrictionPage : (current === 'payments' ? '/details' : '')
      const data = await json(`${current}/${selected.value[definition.value.id]}${suffix}`, { signal: controller.signal })
      if (controller.signal.aborted) return
      details.value = data
      selected.value = data.user ?? data.report ?? data
    } catch (error_) {
      if (!controller.signal.aborted) detailError.value = error_ instanceof TypeError ? label('error') : error_.message
    } finally {
      if (detailRequest === controller) detailLoading.value = false
    }
  }

  function prepareChange (title, kind, path, method, data = {}, id = selected.value?.[definition.value.id]) {
    changeError.value = ''
    change.value = { title, kind, path, method, data: { iemesls: '', ...data }, id }
    savedChange.value = changeFields()
  }

  function openRestriction (personaId = selected.value.persona_id, type = restrictionTypes[0], reason = null) {
    prepareChange('restrict', 'restriction', `users/${personaId}/restrictions`, 'POST',
      { veids: type, iemesla_kods: reason, duration: '7d' }, personaId)
  }

  function openRevoke (row) {
    prepareChange('revoke', 'revoke', `users/${selected.value.persona_id}/restrictions/${row.ierobezojums_id}`, 'PATCH', {}, row.ierobezojums_id)
  }

  function openCategory (row) {
    const data = { nosaukums: row?.nosaukums ?? '', tips: row?.tips ?? '' }
    prepareChange(row ? 'editCategory' : 'newCategory', 'category', row ? `categories/${row.veids_id}` : 'categories', row ? 'PUT' : 'POST', data, row ? row.veids_id : null)
  }

  function openAvailability () {
    const row = selected.value
    const active = Boolean(row.deactivated_at)
    prepareChange(active ? 'restore' : 'deactivate', 'availability', `categories/${row.veids_id}/availability`, 'PATCH', { active })
  }

  function openVisibility () {
    const row = selected.value
    const hidden = !row.moderation_hidden_at
    prepareChange(hidden ? 'hide' : 'restore', 'visibility', `${section.value}/${row[definition.value.id]}/visibility`, 'PATCH', { hidden })
  }

  function openDecision () {
    const options = selected.value.statuss === 'jauns' ? ['izskatisana', 'atrisinats', 'noraidits'] : ['atrisinats', 'noraidits']
    prepareChange('decide', 'report', `reports/${selected.value.zinojums_id}`, 'PATCH', { statuss: options[0] })
    change.value.options = options
  }

  async function submitChange () {
    if (!change.value || saving.value || !change.value.data.iemesls.trim()) return
    const { path, method, data } = change.value
    saving.value = true
    changeError.value = ''
    try {
      const payload = { ...data }
      if (data.duration === 'custom') {
        const end = instant(change.value)
        if (!end || end <= new Date()) throw new Error(t('booking.invalidPeriod'))
        payload.beigu_laiks = end.toISOString().replace(/\.\d{3}Z$/, '+00:00')
      }
      await json(path, { method, body: JSON.stringify(payload), headers: { 'Content-Type': 'application/json' } })
      change.value = null
      detailOpen.value = false
      success.value = label('saved')
      await refresh()
    } catch (error_) {
      changeError.value = error_ instanceof TypeError || error_ instanceof RangeError ? label('saveError') : error_.message
    } finally {
      saving.value = false
    }
  }
</script>

<style scoped>
.admin-layout { min-height: 100dvh; background: var(--er-bg); color: var(--er-text); }
.admin-sidebar { background: var(--er-night); color: var(--er-night-text); border-color: var(--er-night-border); }
.admin-brand { display: grid; gap: 8px; padding: 21px 20px 20px; border-bottom: 1px solid var(--er-night-border); }
.admin-brand a { justify-self: start; color: inherit; text-decoration: none; }
.admin-brand > span { color: var(--er-night-muted); font-size: .75rem; font-weight: 700; }
.admin-navigation { background: transparent !important; color: var(--er-night-text) !important; border: 0; border-radius: 0; padding: 12px; }
.admin-navigation :deep(.v-list-item) { margin-bottom: 3px; min-height: 40px; }
.admin-navigation :deep(.v-list-item--active) { background: rgb(58 174 120 / 24%); color: #d8ffe9; }
.admin-navigation :deep(.v-list-item-title), .admin-sidebar__footer :deep(.v-list-item-title) { white-space: normal; font-size: .83rem; line-height: 1.25; font-weight: 680; }
.admin-sidebar__footer { padding: 12px; border-top: 1px solid var(--er-night-border); }
.admin-bar { background: rgb(var(--v-theme-surface)); border-bottom: 1px solid var(--er-stroke); padding-inline: 12px; }
.admin-bar__section { display: flex; align-items: center; gap: 8px; font-size: .83rem; color: var(--er-text-muted); font-weight: 750; margin-inline-start: 10px; min-width: 0; }
.admin-main { min-width: 0; }
.admin-content { padding: clamp(14px, 2vw, 28px); max-width: 1680px; margin-inline: auto; min-width: 0; }
.admin-content__header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-bottom: 19px; }
h1 { font: 760 clamp(1.25rem, 2.5vw, 1.9rem)/1.1 var(--er-display-font); letter-spacing: -.035em; }
.admin-table-panel { min-width: 0; max-width: 100%; border: 1px solid var(--er-stroke); border-radius: 16px; background: rgb(var(--v-theme-surface)); overflow: hidden; }
.admin-filters { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; padding: 13px; }
.admin-filters > .v-input { flex: 1 1 190px; max-width: 246px; }
.admin-pagination { display: flex; justify-content: end; align-items: center; flex-wrap: wrap; gap: 6px 13px; padding: 10px 13px; color: var(--er-text-muted); font-size: .76rem; }
.admin-pagination .v-input { max-width: 152px; }
.records-table { border-block: 1px solid var(--er-stroke); }
.records-table thead { background: var(--er-bg-soft); }
.records-table :deep(th) { font-size: .77rem; font-weight: 780; white-space: nowrap; }
.records-table :deep(td) { font-size: .8rem; }
.records-table :deep(:is(th,td)) { padding-inline: 11px !important; }
.admin-filters :deep(.v-label), .table-tools :deep(.v-label), .admin-pagination :deep(.v-label) { color: var(--er-text-muted); opacity: 1; }
.record-cell { display: block; min-width: max-content; max-width: 240px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.record-cell[title] { min-width: 0; }
.sort-button { display: flex; align-items: center; gap: 5px; min-height: 40px; font: inherit; color: inherit; }
.table-tools { display: flex; align-items: center; gap: 12px; padding: 0 14px 12px; color: var(--er-text-muted); font-size: .79rem; }
.table-tools .v-input { min-width: 0; }
.admin-filters > .v-input { min-width: 0; }
.records-table :deep(th:last-child), .records-table :deep(td:last-child) { position: sticky; right: 0; z-index: 1; background: rgb(var(--v-theme-surface)); box-shadow: -1px 0 var(--er-stroke); }
.records-table :deep(th:last-child) { background: var(--er-bg-soft); }
.records-table :deep(tr:hover td) { background: var(--er-bg-soft); }
@media (max-width: 959px) {
  .records-table :deep(thead) { display: none; }
  .records-table :deep(table) { display: block; }
  .records-table :deep(tbody) { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 10px; padding: 10px; background: var(--er-bg-soft); }
  .records-table :deep(tbody tr) { display: flex; flex-direction: column; min-width: 0; padding: 12px; border-radius: 12px; background: rgb(var(--v-theme-surface)); }
  .records-table :deep(tbody tr td) { height: auto !important; min-height: 30px; border: 0 !important; padding: 4px 0 !important; display: flex; justify-content: space-between; align-items: center; gap: 10px; text-align: right; overflow-wrap: anywhere; }
  .records-table :deep(td::before) { content: attr(data-label); text-align: left; color: var(--er-text-muted); font-size: .76rem; flex: 0 1 43%; }
  .records-table :deep(td:last-child) { position: static; box-shadow: none; margin-top: auto; }
  .records-table :deep(.v-chip) { white-space: normal; height: auto; min-height: 24px; max-width: 60%; }
  .admin-filters > .v-input { max-width: none; flex-basis: 155px; }
  .admin-pagination { justify-content: center; }
  .admin-bar__section { overflow: hidden; white-space: nowrap; }
  .record-cell[title] { max-width: 60%; }
}
@media (max-width: 600px) {
  .admin-bar__section { display: none; }
  .admin-content__header { gap: 10px; margin-bottom: 12px; }
  .admin-content__header .v-btn-toggle { width: 100%; }
  .admin-content__header .v-btn-toggle :deep(.v-btn) { flex: 1; padding-inline: 5px; font-size: .75rem; }
  .admin-filters > .v-btn:last-child { order: -1; margin-inline-start: auto; }
  .admin-filters > .v-btn:first-child { order: -2; }
  .admin-filters > .v-input { flex-basis: 100%; }
}
</style>
