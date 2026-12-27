import { readonly, ref } from 'vue'

export const comparisonLimit = 3
const historyLimit = 30

function storedIds (key, limit) {
  function read () {
    try {
      const saved = JSON.parse(window.localStorage.getItem(key))
      return Array.isArray(saved)
        ? [...new Set(saved.filter(id => Number.isSafeInteger(id) && id > 0))].slice(0, limit)
        : []
    } catch {
      return []
    }
  }

  const ids = ref(read())
  function save (next) {
    ids.value = next
    try {
      window.localStorage.setItem(key, JSON.stringify(next))
    } catch {
      // The list remains usable in this tab when storage is disabled.
    }
  }

  return { ids: readonly(ids), save }
}

const history = storedIds('easy-rent-recent-vehicles', historyLimit)
const comparison = storedIds('easy-rent-compared-vehicles', comparisonLimit)
export const recentVehicleIds = history.ids
export const comparedVehicleIds = comparison.ids
export const comparisonPeriod = ref(null)

export function recordVehicleView (id) {
  if (recentVehicleIds.value[0] !== id) {
    history.save([id, ...recentVehicleIds.value.filter(item => item !== id)].slice(0, historyLimit))
  }
}

export function removeRecentVehicle (id) {
  history.save(recentVehicleIds.value.filter(item => item !== id))
}

export function clearRecentVehicles () {
  history.save([])
}

export function toggleComparedVehicle (id) {
  if (comparedVehicleIds.value.includes(id)) {
    removeComparedVehicle(id)
  } else if (comparedVehicleIds.value.length < comparisonLimit) {
    comparison.save([...comparedVehicleIds.value, id])
  } else {
    return false
  }
  return true
}

export function removeComparedVehicle (id) {
  comparison.save(comparedVehicleIds.value.filter(item => item !== id))
}

export function pruneComparedVehicles (requested, visible) {
  const next = comparedVehicleIds.value.filter(id => !requested.includes(id) || visible.has(id))
  if (next.length !== comparedVehicleIds.value.length) {
    comparison.save(next)
  }
}
