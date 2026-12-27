import { AUTH_ROUTE, FAQ_ROUTE, INVOICE_RECOVERY_ROUTE, MAP_ROUTE, MESSAGES_ROUTE, PROFILE_ROUTE, SUPPORT_ROUTE } from './paths'

export const contentPath = slug => `/info/${slug}`
export const isContentPath = path => path.startsWith('/info/')
const profile = section => ({ path: PROFILE_ROUTE, query: { section } })

export const contentDestinations = {
  catalog: MAP_ROUTE,
  auth: AUTH_ROUTE,
  identity: profile('identity'),
  bookings: profile('reservations'),
  fleet: profile('vehicles'),
  calendar: profile('calendar'),
  messages: MESSAGES_ROUTE,
  support: SUPPORT_ROUTE,
  invoice: INVOICE_RECOVERY_ROUTE,
  faq: FAQ_ROUTE,
  rentalTerms: contentPath('rental-terms'),
  listingGuide: contentPath('how-to-list'),
  providerGuide: contentPath('for-providers'),
  privacy: contentPath('privacy-policy'),
  cookies: contentPath('cookie-policy'),
}

export const contentPages = {
  'about': ['catalog', 'faq'],
  'how-to-rent': ['catalog', 'bookings', 'rentalTerms'],
  'how-to-list': ['fleet', 'providerGuide'],
  'for-providers': ['bookings', 'calendar', 'listingGuide'],
  'safety': ['messages', 'support'],
  'terms-of-use': ['privacy', 'support'],
  'rental-terms': ['bookings', 'support'],
  'privacy-policy': ['cookies', 'support'],
  'cookie-policy': ['privacy', 'support'],
}

export const informationGroups = {
  platform: ['about', 'support', 'faq'],
  renters: ['how-to-rent', 'rental-terms', 'safety'],
  providers: ['how-to-list', 'for-providers'],
  legal: ['terms-of-use', 'privacy-policy', 'cookie-policy'],
}
