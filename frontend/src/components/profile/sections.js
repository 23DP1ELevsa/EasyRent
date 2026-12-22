export function profileSections (provider, identity = false) {
  return [
    ['overview', 'mdi-view-dashboard-outline', 'dashboard.overview'],
    ...(provider ? [['vehicles', 'mdi-car-multiple', 'dashboard.vehicles']] : []),
    ['reservations', 'mdi-calendar-check-outline', provider ? 'profile.reservations.title' : 'payment.bookings'],
    ...(provider
      ? [
          ['calendar', 'mdi-calendar-month-outline', 'dashboard.calendar'],
          ['statistics', 'mdi-chart-box-outline', 'dashboard.statistics'],
        ]
      : [
          ['favorites', 'mdi-heart-outline', 'favorites.title'],
          ['payments', 'mdi-credit-card-outline', 'payment.history'],
        ]),
    ['personal', 'mdi-account-outline', 'dashboard.personal'],
    ['notifications', 'mdi-bell-outline', 'notices.title'],
    ...(identity ? [['identity', 'mdi-card-account-details-outline', 'identity.title']] : []),
    ['security', 'mdi-shield-lock-outline', 'dashboard.security'],
  ]
}

export function sectionLink (route, section, tab) {
  const { hash } = route
  const query = { ...route.query }
  for (const key of ['notice', 'booking', 'target']) {
    delete query[key]
  }
  return {
    query: { ...query, section: section === 'overview' ? undefined : section, tab },
    hash: hash === '#profile-reservations' ? '' : hash,
  }
}
