<template>
  <div class="profile-content" :class="{ home, setup }">
    <aside class="account-side">
      <header class="identity">
        <v-avatar color="primary" size="48" variant="tonal">{{ initials }}</v-avatar>
        <div>
          <strong class="profile-name">{{ name }}</strong>
          <p v-if="user.loma" class="profile-role">{{ t(user.loma === 'klients' ? 'profile.roles.client' : 'profile.roles.provider') }}</p>
          <p v-if="setup" class="profile-email">{{ user.epasts }}</p>
        </div>
      </header>
      <nav v-if="!setup" :aria-label="t('app.auth.profile')">
        <RouterLink
          v-for="[key, icon, label] in sections"
          :key="key"
          :aria-current="active === key ? 'page' : undefined"
          :class="{ selected: active === key }"
          :data-section="key"
          :to="sectionLink(route, key)"
        >
          <v-icon :icon="icon" size="21" />{{ t(label) }}<v-icon class="chevron" icon="mdi-chevron-right" size="18" />
        </RouterLink>
      </nav>
      <button class="profile-hero__logout" type="button" @click="logout">
        <v-icon icon="mdi-logout" size="20" />{{ t('profile.actions.logout') }}
      </button>
    </aside>
    <div class="account-main">
      <div v-if="!setup" class="section-header">
        <RouterLink v-if="!home" :aria-label="t('profile.actions.back')" class="back" :to="sectionLink(route, 'overview')">
          <v-icon icon="mdi-arrow-left" />
        </RouterLink>
        <div class="title-block">
          <h1 id="account-title" tabindex="-1">{{ t(sections.find(([key]) => key === active)[2]) }}</h1>
          <p v-if="home && user.vards">{{ t('dashboard.hello', { name: user.vards }) }}</p>
        </div>
        <slot name="action" />
      </div>
      <slot />
    </div>
  </div>
</template>
<script setup>
  import { computed, watch } from 'vue'
  import { useRoute } from 'vue-router'
  import { confirmUnsavedChanges } from '@/components/useUnsavedChanges'
  import { logoutRequest } from '@/services/auth'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'
  import { sectionLink } from './sections'

  const props = defineProps({
    user: { type: Object, required: true },
    active: { type: String, required: true },
    sections: { type: Array, required: true },
    setup: Boolean,
  })
  const { t } = useLocale()
  const { notifyError } = useNotifications()
  const route = useRoute()
  const home = computed(() => props.active === 'overview')
  const parts = computed(() => [props.user.vards, props.user.uzvards].filter(Boolean))
  const initials = computed(() => parts.value.map(part => part.trim()[0]).join('').toUpperCase() || 'ER')
  const name = computed(() => parts.value.join(' ') || t('app.auth.profile'))
  async function logout () {
    if (!await confirmUnsavedChanges()) return
    if (!await logoutRequest()) notifyError(t('common.logoutError'))
  }
  watch(() => props.active, () => {
    window.scrollTo({ top: 0, behavior: 'instant' })
    document.querySelector('#account-title')?.focus({ preventScroll: true })
  }, { flush: 'post' })
</script>
<style scoped>
.profile-content {
  color: var(--er-text); display: grid; align-items: start; gap: clamp(20px, 3vw, 42px);
  grid-template-columns: 276px minmax(0, 1fr); margin: auto; max-width: var(--er-content-width);
  padding: 36px 24px max(56px, env(safe-area-inset-bottom)); min-height: calc(100dvh - 74px);
  overflow-wrap: anywhere;
}
.account-side, .profile-content :deep(.surface), .back {
  background: var(--er-surface); border: 1px solid var(--er-stroke); border-radius: 20px;
}
.account-side { padding: 12px; }
.identity, nav a, button, .back, .section-header { display: flex; align-items: center; gap: 12px; }
.identity { padding: 12px 8px 20px; }
.identity strong { font-weight: 800; }
.identity p { color: var(--er-text-muted); font-size: .85rem; margin-top: 2px; }
nav { display: grid; gap: 4px; padding-block: 12px; border-block: 1px solid var(--er-stroke); }
nav a, button { padding: 10px 12px; min-height: 48px; font-size: .92rem; font-weight: 700; text-decoration: none; border-radius: 12px; }
nav a:hover, button:hover, .back:hover { background: var(--er-bg-soft); }
nav .selected { color: var(--er-secondary); background: var(--er-primary-soft); }
.selected .v-icon { color: var(--er-primary-strong); }
button { margin-top: 10px; width: 100%; color: var(--er-text-muted); }
.chevron, .back { display: none; }
.account-main { display: grid; grid-template-columns: minmax(0, 1fr); gap: 20px; }
.section-header { flex-wrap: wrap; min-height: 48px; }
.title-block { flex: 1 1 180px; }
.title-block p { margin-top: 4px; color: var(--er-text-muted); }
h1 { flex: 1 1 180px; font-size: clamp(1.45rem, 3vw, 2rem); line-height: 1.15; font-weight: 850; letter-spacing: -.03em; outline: none; }
.profile-content :deep(h2) { font-size: 1.16rem; font-weight: 800; line-height: 1.3; }
.profile-content :deep(.account-panel) { padding: clamp(16px, 2.2vw, 28px); }
.profile-content :deep(.v-btn:not(.v-btn--icon)) { height: auto; min-height: 44px; max-width: 100%; padding-block: 8px; }
.profile-content :deep(.v-btn__content) { white-space: normal; }
.profile-content :deep(.v-field-label--floating) { color: var(--er-text); opacity: 1; }
.profile-content :deep(.v-input__details .v-messages) { opacity: 1; }
.setup { max-width: 820px; grid-template-columns: minmax(0, 1fr); gap: 12px; align-content: start; }
.setup .account-side { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; }
.setup .identity { padding: 8px; }
.setup button { width: auto; margin: 0; }
@media (max-width: 959px) {
  .profile-content { grid-template-columns: minmax(0, 1fr); padding: 16px max(14px, env(safe-area-inset-left)) max(32px, env(safe-area-inset-bottom)) max(14px, env(safe-area-inset-right)); align-content: start; gap: 16px; }
  .account-main { gap: 14px; }
  .profile-content:not(.setup) .account-side { display: contents; }
  .profile-content:not(.setup,.home) .account-side, nav .selected { display: none; }
  .home:not(.setup) .identity { padding: 0 2px; }
  .home .title-block { flex-basis: 130px; }
  .home .title-block p { font-size: .88rem; }
  .home .section-header { gap: 8px; }
  .home .section-header :deep(.v-btn) { font-size: .86rem; padding-inline: 12px; }
  nav { grid-row: 3; background: var(--er-surface); padding: 4px 8px; border: 1px solid var(--er-stroke); border-radius: 16px; }
  nav a { min-height: 50px; }
  nav a + a:not(:nth-child(2)) { border-top: 1px solid var(--er-stroke); border-radius: 0; }
  .chevron { display: inline-flex; margin-left: auto; color: var(--er-text-muted); }
  .home:not(.setup) button { grid-row: 4; margin: 0; justify-content: center; }
  .back { display: grid; place-items: center; width: 44px; height: 44px; text-decoration: none; border-radius: 50%; }
}
</style>
