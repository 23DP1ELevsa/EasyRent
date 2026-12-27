<template>
  <v-app :class="['app-shell', themeModeClass, { 'app-shell--home': route.path === HOME_ROUTE, 'app-shell--map': route.path === MAP_ROUTE }]">
    <v-app-bar
      v-if="!administration"
      :absolute="route.path === HOME_ROUTE"
      class="appbar"
      :class="{ 'appbar--home': route.path === HOME_ROUTE }"
      flat
      :height="route.path === MAP_ROUTE ? 56 : (mdAndUp ? 72 : 60)"
    >
      <div class="appbar__inner">
        <div class="navigation-bar">
          <RouterLink aria-label="EasyRent" class="brand-wrap" :to="profileLocked ? PROFILE_ROUTE : HOME_ROUTE"><BrandLogo /></RouterLink>
          <nav :aria-label="t('app.nav.menu')" class="desktop-nav d-none d-md-flex">
            <RouterLink
              v-if="!profileLocked"
              class="nav-link"
              :class="{ 'is-active': route.path === HOME_ROUTE }"
              :to="HOME_ROUTE"
            >{{ t('app.nav.home') }}</RouterLink>
            <RouterLink
              v-if="!profileLocked"
              class="nav-link"
              :class="{ 'is-active': route.path === MAP_ROUTE || route.path.startsWith('/company/') }"
              :to="MAP_ROUTE"
            >{{ t('app.nav.map') }}</RouterLink>
            <RouterLink class="nav-link" :class="{ 'is-active': route.path === FAQ_ROUTE }" :to="FAQ_ROUTE">
              {{ t('faq.short') }}
            </RouterLink>
            <template v-if="user">
              <v-menu location="bottom end">
                <template #activator="{ props }">
                  <v-btn class="profile-menu-btn" v-bind="props" :class="{ 'is-active': route.path === PROFILE_ROUTE }" variant="text">
                    <v-icon size="20" start>mdi-account-circle-outline</v-icon>
                    <span class="profile-menu-name">{{ getUserDisplayName() }}</span>
                    <v-icon end size="16">mdi-chevron-down</v-icon>
                  </v-btn>
                </template>
                <v-list>
                  <v-list-item v-if="user.loma === 'administrators'" prepend-icon="mdi-shield-account-outline" :title="t('admin.administration')" :to="ADMIN_ROUTE" />
                  <v-list-item prepend-icon="mdi-account-circle-outline" :title="t('app.auth.profile')" @click="goProfile" />
                  <v-list-item v-if="user.loma === 'klients' && !profileLocked" prepend-icon="mdi-heart-outline" :title="t('favorites.title')" @click="navigateTo(favoritesRoute)" />
                  <v-list-item prepend-icon="mdi-logout" :title="t('app.auth.logout')" @click="logout" />
                </v-list>
              </v-menu>
            </template>
            <v-btn
              v-else-if="!profileLocked"
              class="auth-btn"
              color="primary"
              :href="AUTH_ROUTE"
              rounded="pill"
              variant="flat"
            >{{ t('app.auth.loginRegister') }}<v-icon end size="18">mdi-arrow-right</v-icon></v-btn>
          </nav>
          <v-btn
            v-if="chatAccount"
            :aria-label="t('chat.title') + ' · ' + t('chat.unread', { count: chatUnread })"
            class="messages-nav"
            icon
            size="44"
            :title="t('chat.title')"
            :to="MESSAGES_ROUTE"
            variant="text"
          >
            <v-badge color="error" :content="chatUnread" :max="99" :model-value="chatUnread > 0">
              <v-icon icon="mdi-message-text-outline" size="23" />
            </v-badge>
          </v-btn>
          <NotificationCenter v-if="user && !profileLocked" :key="user.persona_id" :admin="user.loma === 'administrators'" />
          <VehicleSelectionMenu v-if="!profileLocked" :can-reserve="!user || user.loma === 'klients'" />
          <AppPreferences />
          <v-btn
            ref="mobileMenuButton"
            :aria-expanded="drawer"
            :aria-label="t('app.nav.openMenu')"
            class="mobile-menu-toggle d-md-none"
            icon
            variant="text"
            @click="drawer = true"
          ><v-icon>mdi-menu</v-icon></v-btn>
        </div>
      </div>
    </v-app-bar>

    <v-navigation-drawer
      v-if="!administration"
      v-model="drawer"
      class="drawer"
      location="right"
      :retain-focus="route.path === MAP_ROUTE"
      temporary
      width="320"
      @keydown.esc="closeMapDrawer"
    >
      <div class="drawer-heading">
        <BrandLogo />
        <v-btn
          ref="drawerCloseButton"
          :aria-label="t('app.nav.closeMenu')"
          icon
          variant="text"
          @click="drawer = false"
        ><v-icon>mdi-close</v-icon></v-btn>
      </div>
      <v-divider />
      <v-list class="drawer-links" density="comfortable" nav>
        <v-list-item
          v-if="!profileLocked"
          :active="route.path === HOME_ROUTE"
          prepend-icon="mdi-home-outline"
          :title="t('app.nav.home')"
          @click="goHomeFromDrawer"
        />
        <v-list-item
          v-if="!profileLocked"
          :active="route.path === MAP_ROUTE"
          prepend-icon="mdi-map-outline"
          :title="t('app.nav.map')"
          @click="goMapFromDrawer"
        />
        <v-list-item
          :active="route.path === FAQ_ROUTE"
          prepend-icon="mdi-help-circle-outline"
          :title="t('faq.short')"
          @click="closeDrawerAndRun(() => navigateTo(FAQ_ROUTE))"
        />
        <template v-if="user">
          <v-list-item
            v-if="user.loma === 'administrators'"
            prepend-icon="mdi-shield-account-outline"
            :title="t('admin.administration')"
            :to="ADMIN_ROUTE"
            @click="drawer = false"
          />
          <v-list-item :active="route.path === PROFILE_ROUTE" prepend-icon="mdi-account-circle-outline" :title="t('app.auth.profile')" @click="goProfileFromDrawer" />
          <v-list-item
            v-if="chatAccount"
            :active="route.path === MESSAGES_ROUTE"
            prepend-icon="mdi-message-text-outline"
            :title="t('chat.title')"
            @click="closeDrawerAndRun(() => navigateTo(MESSAGES_ROUTE))"
          />
          <v-list-item v-if="user.loma === 'klients' && !profileLocked" prepend-icon="mdi-heart-outline" :title="t('favorites.title')" @click="closeDrawerAndRun(() => navigateTo(favoritesRoute))" />
          <v-list-item prepend-icon="mdi-logout" :title="t('app.auth.logout')" @click="logout" />
        </template>
        <v-list-item v-else-if="!profileLocked" :href="AUTH_ROUTE" prepend-icon="mdi-login" :title="t('app.auth.loginRegister')" />
      </v-list>
    </v-navigation-drawer>

    <RouterView v-if="administration" />
    <v-main v-else id="page-start" class="app-main" tabindex="-1">
      <RouterView :key="[PROFILE_ROUTE, MESSAGES_ROUTE].includes(route.path) ? user?.persona_id : undefined" />
      <AppFooter v-if="!profileLocked && ![MAP_ROUTE, MESSAGES_ROUTE].includes(route.path)" />
    </v-main>

    <BackToTop v-if="![MAP_ROUTE, MESSAGES_ROUTE].includes(route.path)" :visible="!drawer" />
    <AppReloadNotice />
    <DiscardChanges ref="discardChanges" />
    <v-snackbar
      v-model="notificationVisible"
      class="app-notification"
      :content-props="{ class: 'app-notification__content' }"
      location="bottom"
      :timeout="notificationState.timeout"
    >
      <div aria-live="polite" class="app-notification__body" :class="`is-${notificationState.color}`" role="status">
        <v-icon size="21">{{ { success: 'mdi-check-circle-outline', error: 'mdi-alert-circle-outline', warning: 'mdi-alert-outline', info: 'mdi-information-outline' }[notificationState.color] || 'mdi-information-outline' }}</v-icon>
        <div class="app-notification__text">{{ notificationState.text }}</div>
      </div>
    </v-snackbar>
  </v-app>
  <LoadingScreen :active="isLoading" :label="t('app.loading')" />
</template>

<script setup>
  import { computed, nextTick, onBeforeUnmount, onMounted, provide, ref, watch } from 'vue'
  import { useRoute, useRouter } from 'vue-router'
  import { useDisplay, useTheme, useLocale as useVuetifyLocale } from 'vuetify'
  import AppFooter from '@/components/AppFooter.vue'
  import AppPreferences from '@/components/AppPreferences.vue'
  import AppReloadNotice from '@/components/AppReloadNotice.vue'
  import BackToTop from '@/components/BackToTop.vue'
  import BrandLogo from '@/components/BrandLogo.vue'
  import DiscardChanges from '@/components/DiscardChanges.vue'
  import LoadingScreen from '@/components/LoadingScreen.vue'
  import { confirmUnsavedChanges, finishLogoutNavigation, setDiscardPrompt } from '@/components/useUnsavedChanges'
  import VehicleSelectionMenu from '@/components/VehicleSelectionMenu.vue'
  import { loadComponent } from '@/pwa/state'
  import { isContentPath } from '@/router/content'
  import { ADMIN_ROUTE, AUTH_ROUTE, FAQ_ROUTE, HOME_ROUTE, isAdminPath, MAP_ROUTE, MESSAGES_ROUTE, PROFILE_ROUTE, SUPPORT_ROUTE } from '@/router/paths'
  import { clearAuthSession, getStoredUser, googlePending, logoutRequest, syncCurrentUser } from '@/services/auth'
  import { chatUnread, chatUpdates, resetChatActivity, useChatPolling } from '@/stores/chat'
  import { syncFavorites } from '@/stores/favorites'
  import { useLoading } from '@/stores/loading'
  import { useLocale } from '@/stores/locale'
  import { useNotifications } from '@/stores/notifications'

  const NotificationCenter = loadComponent(() => import('@/components/NotificationCenter.vue'))
  const router = useRouter()
  const route = useRoute()
  const discardChanges = ref(null)
  setDiscardPrompt(() => discardChanges.value?.request() ?? false)
  const administration = computed(() => isAdminPath(route.path))
  const theme = useTheme()
  const { isLoading } = useLoading()
  const { mdAndUp } = useDisplay()
  const { locale, t } = useLocale()
  const { current: vuetifyLocale } = useVuetifyLocale()
  watch(locale, language => {
    document.documentElement.lang = language
    vuetifyLocale.value = language
  }, { immediate: true })
  const drawer = ref(false)
  const mobileMenuButton = ref(null)
  const drawerCloseButton = ref(null)

  watch(drawer, async open => {
    if (route.path !== MAP_ROUTE) return
    await nextTick()
    const button = open ? drawerCloseButton.value : mobileMenuButton.value
    button?.$el.focus({ preventScroll: true })
  })

  function closeMapDrawer (event) {
    if (route.path === MAP_ROUTE && !event.defaultPrevented) drawer.value = false
  }
  const user = ref(null)
  provide('easyRentUser', user)
  watch(user, syncFavorites, { immediate: true, flush: 'sync' })
  const favoritesRoute = { path: PROFILE_ROUTE, query: { section: 'favorites' } }
  const profileLocked = computed(() => user.value?.profile_completed === false || googlePending.value?.purpose === 'role')
  const chatAccount = computed(() => !profileLocked.value && ['klients', 'pakalpojumu_sniedzejs'].includes(user.value?.loma)
    ? user.value.persona_id
    : null)
  watch(chatAccount, resetChatActivity, { flush: 'sync' })
  useChatPolling(() => route.path !== MESSAGES_ROUTE && chatAccount.value, chatUpdates, () => document.hidden ? 120_000 : 25_000)
  const themeMode = ref('light')
  const themeModeClass = computed(() => `theme-${themeMode.value}`)
  const { notificationState, notifyError, setNotificationVisible } = useNotifications()
  const notificationVisible = computed({
    get: () => notificationState.visible,
    set: value => setNotificationVisible(value),
  })

  function applyTheme (mode) {
    themeMode.value = mode === 'dark' ? 'dark' : 'light'
    theme.change(themeMode.value === 'dark' ? 'easyRentDark' : 'easyRent')
    document.documentElement.dataset.theme = themeMode.value
    localStorage.setItem('theme-mode', themeMode.value)
  }

  provide('easyRentAppearance', { themeMode, applyTheme })

  function syncUserFromStorage () {
    user.value = getStoredUser()
  }

  function navigateTo (path) {
    router.push(path)
  }

  function closeDrawerAndRun (callback) {
    drawer.value = false
    setTimeout(callback, 50)
  }

  function handleUserUpdated (event) {
    user.value = event.detail
  }

  function handleUserLoggedOut () {
    user.value = null
    void finishLogoutNavigation(router, HOME_ROUTE)
  }

  function redirectLockedProfile () {
    if (profileLocked.value && !isContentPath(route.path) && ![PROFILE_ROUTE, SUPPORT_ROUTE, FAQ_ROUTE].includes(route.path)) {
      router.replace(PROFILE_ROUTE)
    }
  }

  function handleAuthStorage (event) {
    if (event.key === null && !getStoredUser()) {
      clearAuthSession({ emitLogout: false })
      if (route.path === PROFILE_ROUTE) router.replace(HOME_ROUTE)
    } else if (event.key === 'user') {
      syncUserFromStorage()
      redirectLockedProfile()
    }
  }

  async function handlePageRestore (event) {
    if (event.persisted) {
      user.value = await syncCurrentUser()
      redirectLockedProfile()
    }
  }

  onMounted(() => {
    syncUserFromStorage()
    applyTheme(localStorage.getItem('theme-mode') || 'light')
    window.addEventListener('user-updated', handleUserUpdated)
    window.addEventListener('user-logged-out', handleUserLoggedOut)
    window.addEventListener('storage', handleAuthStorage)
    window.addEventListener('pageshow', handlePageRestore)
  })

  onBeforeUnmount(() => {
    window.removeEventListener('user-updated', handleUserUpdated)
    window.removeEventListener('user-logged-out', handleUserLoggedOut)
    window.removeEventListener('storage', handleAuthStorage)
    window.removeEventListener('pageshow', handlePageRestore)
  })

  function goHome () {
    navigateTo(HOME_ROUTE)
  }

  function goMap () {
    navigateTo(MAP_ROUTE)
  }

  function goProfile () {
    if (user.value) {
      navigateTo(PROFILE_ROUTE)
    }
  }

  function goProfileFromDrawer () {
    closeDrawerAndRun(goProfile)
  }

  function goMapFromDrawer () {
    closeDrawerAndRun(goMap)
  }

  function goHomeFromDrawer () {
    closeDrawerAndRun(goHome)
  }

  async function logout () {
    if (!await confirmUnsavedChanges()) return
    if (!await logoutRequest()) {
      notifyError(t('common.logoutError'))
      return
    }
    drawer.value = false
  }

  function getUserDisplayName () {
    if (!user.value) return t('app.auth.profile')

    // Ja klients, rādi lietotajvardu
    if (user.value.loma === 'klients' && user.value.klients?.lietotajvards) {
      return user.value.klients.lietotajvards
    }

    // Ja pakalpojumu sniedzējs, rādi vārdu
    return user.value.vards || t('app.auth.profile')
  }
</script>

<style>
.app-shell { background: var(--er-bg); color: var(--er-text); }
.appbar { color: var(--er-night-text) !important; background: var(--er-night) !important; box-shadow: none !important; }
.appbar--home { background: transparent !important; }
.appbar .v-toolbar__content { align-items: stretch; }
.appbar__inner { width: 100%; max-width: var(--er-content-width); margin: 0 auto; padding: 0 20px; }
.navigation-bar { display: flex; align-items: center; justify-content: space-between; gap: 8px; height: 72px; }
.brand-wrap { display: inline-flex; text-decoration: none; border-radius: 4px; flex-shrink: 0; }
.desktop-nav { align-items: center; gap: 32px; font-size: .875rem; font-weight: 600; }
.nav-link { text-decoration: none; color: var(--er-night-text); padding-block: 12px; transition: color .18s; }
.nav-link:hover, .nav-link.is-active { color: var(--er-primary); }
.messages-nav { color: inherit; }
.messages-nav.v-btn--active { color: var(--er-primary); }
.auth-btn { padding-inline: 22px !important; height: 42px !important; }
.mobile-menu-toggle, .profile-menu-btn { color: var(--er-night-text) !important; }
.profile-menu-btn { padding-inline: 12px !important; }
.profile-menu-btn.is-active { color: var(--er-primary) !important; }
.profile-menu-name { max-width: 180px; overflow: hidden; text-overflow: ellipsis; }
.app-main { min-width: 0; }
html:has(.app-shell--map) { overflow: hidden; }
.app-shell--map .app-main { display: flex; flex-direction: column; height: 100vh; height: 100dvh; overflow: hidden; }
.app-shell--map .navigation-bar { height: 56px; gap: 6px; }
.navigation-bar .brand-wrap { margin-inline-end: auto; }
.navigation-bar .desktop-nav { margin-inline-end: 14px; }
.navigation-bar .mobile-menu-toggle { width: 44px; height: 44px; }
.app-shell--map .brand-logo { gap: 5px; }
.app-shell--map .brand-logo__word { font-size: 22px; }
.app-shell--map .auth-btn { height: 44px !important; }
.app-shell--home .app-main { padding-top: 0 !important; }
.drawer { --er-text: var(--er-night-text); --er-text-muted: var(--er-night-muted); --er-surface: var(--er-night); --er-stroke: var(--er-night-border); --er-stroke-strong: rgb(255 255 255 / 24%); background: var(--er-night) !important; color: var(--er-night-text) !important; }
.drawer-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 28px 20px; }
.drawer-links { margin: 12px; background: transparent !important; border: 0 !important; }
.drawer-links .v-list-item { margin-block: 4px; border-radius: 12px; min-height: 48px; }
.app-notification { z-index: 2400 !important; }
.app-notification .v-snackbar__wrapper { background: transparent; box-shadow: none; }
.app-notification__content { padding: 0 !important; }
.app-notification__body { display: flex; align-items: center; gap: 12px; width: min(520px, calc(100vw - 32px)); padding: 16px 20px; background: var(--er-surface); color: var(--er-text); border: 1px solid var(--er-stroke); border-radius: 16px; box-shadow: var(--er-shadow-lg); line-height: 1.6; font-size: .875rem; }
.app-notification__body.is-success > .v-icon, .app-notification__body.is-info > .v-icon { color: var(--er-primary); }
.app-notification__body.is-error > .v-icon { color: rgb(var(--v-theme-error)); }
.app-notification__body.is-warning > .v-icon { color: rgb(var(--v-theme-warning)); }
.app-notification__text { min-width: 0; overflow-wrap: anywhere; }
@media (max-width: 959px) {
  .navigation-bar { height: 60px; }
  .navigation-bar .brand-wrap + .desktop-nav { margin: 0; }
  .appbar__inner { padding-inline: max(16px, env(safe-area-inset-left)) max(16px, env(safe-area-inset-right)); }
}
@media (max-width: 374px) {
  .appbar__inner { padding-inline: 8px; }
  .navigation-bar { gap: 2px; }
  .navigation-bar .brand-logo__word { font-size: 20px; }
}
</style>
