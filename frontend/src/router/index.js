/**
 * router/index.ts
 *
 * Automatic routes for `./src/pages/*.vue`
 */

// Composables
import { createRouter, createWebHistory } from 'vue-router'
import { routes } from 'vue-router/auto-routes'
import { confirmUnsavedChanges } from '@/components/useUnsavedChanges'
import { loadFailure, reportLoadFailure } from '@/pwa/state'
import { googlePending, syncCurrentUser } from '@/services/auth'
import { isRentalAssistantEnabled } from '@/services/rentalAssistant'
import { startLoading } from '@/stores/loading'
import { isContentPath } from './content'
import { accountHome, AUTH_ROUTE, FAQ_ROUTE, FORGOT_PASSWORD_ROUTE, INVOICE_RECOVERY_ROUTE, isAdminPath, MAP_ROUTE, MESSAGES_ROUTE, PROFILE_ROUTE, RENTAL_ASSISTANT_ROUTE, RESET_PASSWORD_ROUTE, SUPPORT_ROUTE, VERIFY_EMAIL_ROUTE } from './paths'

// The return URL is navigation only. Drop Stripe redirect parameters before any API call.
const returned = new URL(window.location.href)
if (returned.searchParams.has('payment_intent_client_secret')) {
  for (const key of ['payment_intent_client_secret', 'payment_intent', 'redirect_status']) {
    returned.searchParams.delete(key)
  }
  window.history.replaceState(window.history.state, '', returned)
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
  scrollBehavior (to, from, savedPosition) {
    if (savedPosition) return savedPosition
    if (to.path === SUPPORT_ROUTE && to.hash === INVOICE_RECOVERY_ROUTE.hash) {
      return { el: to.hash, top: 84 }
    }
    return to.path !== from.path ? { top: 0 } : false
  },
})

const navigationTasks = new WeakMap()
router.beforeEach((to, from) => confirmUnsavedChanges(to, from))
router.beforeEach(async to => {
  if (to.name === RENTAL_ASSISTANT_ROUTE && !await isRentalAssistantEnabled()) {
    return { path: MAP_ROUTE, replace: true }
  }
})
router.beforeEach(async to => {
  if (isContentPath(to.path) || [FORGOT_PASSWORD_ROUTE, RESET_PASSWORD_ROUTE, VERIFY_EMAIL_ROUTE, SUPPORT_ROUTE, FAQ_ROUTE].includes(to.path)) {
    return
  }

  const googleCallback = ['ok', 'role', 'link', 'blocked'].includes(to.query.google)
  const administration = isAdminPath(to.path)
  const persona = await syncCurrentUser({ useBearer: !googleCallback, allowStoredUser: !administration })
  const pending = googlePending.value

  if (pending?.purpose === 'role' || persona?.profile_completed === false) {
    if (to.path !== PROFILE_ROUTE || to.query.google) {
      return { path: PROFILE_ROUTE, replace: true }
    }
    return
  }

  if (administration && persona?.loma !== 'administrators') {
    return { path: persona ? accountHome(persona) : AUTH_ROUTE, replace: true }
  }
  if (to.path === PROFILE_ROUTE && to.query.google === 'ok' && persona) {
    return { path: accountHome(persona), replace: true }
  }
  if (to.path === PROFILE_ROUTE && !persona) {
    return { path: AUTH_ROUTE, query: googleCallback ? { google: 'invalid' } : {}, replace: true }
  }
  if (to.path === MESSAGES_ROUTE && !['klients', 'pakalpojumu_sniedzejs'].includes(persona?.loma)) {
    return { path: persona ? accountHome(persona) : AUTH_ROUTE, replace: true }
  }
})

router.beforeEach(to => {
  navigationTasks.set(to, startLoading())
})
router.afterEach((to, _from, failure) => {
  navigationTasks.get(to)?.()
  navigationTasks.delete(to)
  if (!failure && loadFailure.value?.path) {
    loadFailure.value = null
  }
})

router.onError((err, to) => {
  navigationTasks.get(to)?.()
  navigationTasks.delete(to)
  if (/dynamically imported|dynamic import|module script|preload CSS/i.test(err?.message)) {
    reportLoadFailure(err, router.resolve(to.fullPath).href)
  } else {
    console.error(err)
  }
})

export default router
