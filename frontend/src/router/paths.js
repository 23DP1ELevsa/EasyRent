export const HOME_ROUTE = '/'
export const MAP_ROUTE = '/map'
export const RENTAL_ASSISTANT_ROUTE = '/rental-assistant'
export const AUTH_ROUTE = '/auth'
export const FORGOT_PASSWORD_ROUTE = '/forgot-password'
export const RESET_PASSWORD_ROUTE = '/reset-password'
export const VERIFY_EMAIL_ROUTE = '/verify-email'
export const PROFILE_ROUTE = '/profile'
export const MESSAGES_ROUTE = '/messages'
export const ADMIN_ROUTE = '/admin'
export const SUPPORT_ROUTE = '/support'
export const FAQ_ROUTE = '/faq'
export const INVOICE_RECOVERY_ROUTE = { path: SUPPORT_ROUTE, hash: '#invoice-recovery' }

export function conversationRoute (id) {
  return { path: MESSAGES_ROUTE, query: id ? { conversation: id } : {} }
}

export function vehicleActionRoute (id, action, period = null) {
  return {
    path: MAP_ROUTE,
    query: {
      vehicle: id,
      vehicleAction: action,
      ...(period && { start: period[0], end: period[1] }),
    },
  }
}

export function isAdminPath (path) {
  return path === ADMIN_ROUTE || path.startsWith(`${ADMIN_ROUTE}/`)
}

export function accountHome (persona) {
  if (persona?.loma === 'administrators') return ADMIN_ROUTE
  return persona?.loma === 'pakalpojumu_sniedzejs' ? MAP_ROUTE : HOME_ROUTE
}

export function emailVerificationRoute (email, receipt = {}) {
  return {
    path: VERIFY_EMAIL_ROUTE,
    state: {
      emailVerification: {
        email,
        mailStatus: receipt.mail_status ?? null,
        cooldownUntil: Date.now() + (receipt.retry_after ?? 0) * 1000,
      },
    },
  }
}

export function buildCompanyRoute(companyId) {
	return `/company/${companyId}`
}
