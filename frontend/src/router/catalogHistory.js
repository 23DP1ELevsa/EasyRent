import { buildCompanyRoute, MAP_ROUTE } from './paths'

let sequence = 0
const entries = new Map()

export function catalogEntry () {
  const state = window.history.state
  const key = state?.easyRentCatalog ?? `${Date.now()}-${++sequence}`
  if (!state?.easyRentCatalog) window.history.replaceState({ ...state, easyRentCatalog: key }, '')
  return {
    snapshot: entries.get(key),
    save (snapshot) {
      entries.delete(key)
      entries.set(key, snapshot)
      if (entries.size > 12) entries.delete(entries.keys().next().value)
    },
  }
}

export function companyFromCatalog (id) {
  return { path: buildCompanyRoute(id), state: { easyRentReturnToCatalog: true } }
}

export function returnToCatalog (router) {
  const state = window.history.state
  if (state?.easyRentReturnToCatalog && state.back && router.resolve(state.back).path === MAP_ROUTE) {
    router.back()
  } else {
    router.push(MAP_ROUTE)
  }
}
