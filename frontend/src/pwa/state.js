import { defineAsyncComponent, shallowRef } from 'vue'

export const waitingWorker = shallowRef(null)
export const loadFailure = shallowRef(null)

export function reportLoadFailure (error, path = null) {
  console.error(error)
  loadFailure.value = { path }
}

export function loadComponent (loader, onFailure) {
  return defineAsyncComponent({
    loader,
    errorComponent: () => null,
    onError (error, _retry, fail) {
      reportLoadFailure(error)
      onFailure?.()
      fail()
    },
  })
}
