import { waitingWorker } from './state'

export async function registerPwa () {
  const { BASE_URL } = import.meta.env
  const registration = await navigator.serviceWorker.register(`${BASE_URL}sw.js`, { scope: BASE_URL })

  function showUpdate () {
    waitingWorker.value = registration.waiting
  }

  function observeInstallation () {
    registration.installing?.addEventListener('statechange', showUpdate)
  }

  registration.addEventListener('updatefound', observeInstallation)
  observeInstallation()
  showUpdate()
  navigator.serviceWorker.addEventListener('controllerchange', showUpdate)
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && navigator.onLine) {
      void registration.update().catch(console.error)
    }
  })
}
