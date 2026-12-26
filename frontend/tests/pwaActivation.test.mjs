import assert from 'node:assert/strict'
import { test } from 'node:test'
import { activateWaitingWorker } from '../src/pwa/activate.js'

class WorkerFixture extends EventTarget {
  state = 'installed'
  messages = []

  postMessage (message) {
    this.messages.push(message)
  }

  changeState (state) {
    this.state = state
    this.dispatchEvent(new Event('statechange'))
  }
}

test('a confirmed refresh stays pending until the selected worker is activated', async () => {
  const worker = new WorkerFixture()
  let canReload = false
  const result = activateWaitingWorker(worker).then(activated => {
    canReload = activated
  })

  assert.deepEqual(worker.messages, [{ type: 'SKIP_WAITING' }])
  worker.changeState('activating')
  await Promise.resolve()
  assert.equal(canReload, false)

  worker.changeState('activated')
  await result
  assert.equal(canReload, true)
})

test('a discarded worker or activation timeout never authorizes a reload', async () => {
  const discarded = new WorkerFixture()
  const result = activateWaitingWorker(discarded)
  discarded.changeState('redundant')
  assert.equal(await result, false)
  assert.equal(await activateWaitingWorker(new WorkerFixture(), 1), false)
})
