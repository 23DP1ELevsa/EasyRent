import { onScopeDispose, watchEffect } from 'vue'

const forms = new Set()
let ask
const logoutRedirects = new Set()

export function setDiscardPrompt (prompt) {
  ask = prompt
}

export function confirmUnsavedChanges (to, from) {
  if (to && logoutRedirects.has(to.fullPath)) return true
  return [...forms].some(form => form.dirty() && (!to || form.leaves(to, from))) ? ask() : true
}

export async function finishLogoutNavigation (router, path, replace = false) {
  logoutRedirects.add(path)
  try {
    if (replace) await router.replace(path)
    else await router.push(path)
  } finally {
    logoutRedirects.delete(path)
  }
}

export function useUnsavedChanges (dirty, {
  leaves = (to, from) => to.path !== from.path || to.query.section !== from.query.section,
} = {}) {
  const form = { dirty, leaves }
  forms.add(form)
  onScopeDispose(() => forms.delete(form))

  watchEffect(cleanup => {
    if (!dirty()) return
    function beforeUnload (event) {
      event.preventDefault()
      event.returnValue = true
    }
    window.addEventListener('beforeunload', beforeUnload)
    cleanup(() => window.removeEventListener('beforeunload', beforeUnload))
  }, { flush: 'sync' })

  return function confirmDiscard () {
    return dirty() ? ask() : true
  }
}
