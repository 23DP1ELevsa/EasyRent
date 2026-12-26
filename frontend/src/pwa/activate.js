export function activateWaitingWorker (worker, timeoutMs = 15_000) {
  return new Promise(resolve => {
    function finish (activated) {
      clearTimeout(timeout)
      worker.removeEventListener('statechange', checkState)
      resolve(activated)
    }

    function checkState () {
      if (worker.state === 'activated') {
        finish(true)
      }
      if (worker.state === 'redundant') {
        finish(false)
      }
    }

    const timeout = setTimeout(() => finish(false), timeoutMs)
    worker.addEventListener('statechange', checkState)
    checkState()
    if (worker.state === 'installed') {
      try {
        worker.postMessage({ type: 'SKIP_WAITING' })
      } catch {
        finish(false)
      }
    }
  })
}
