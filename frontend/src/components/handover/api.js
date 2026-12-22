import { apiFetch } from '@/services/auth'

export async function read (url, options) {
  const response = await apiFetch(url, { cache: 'no-store', ...options })
  if (!response.ok) {
    throw response
  }
  return response.json()
}

export async function privateFile (url, mime, hash, signal) {
  const response = await apiFetch(url, { cache: 'no-store', signal })
  if (!response.ok || !response.headers.get('Content-Type')?.startsWith(mime)) {
    throw response
  }
  const blob = await response.blob()
  const expected = hash || response.headers.get('X-Content-SHA256')
  if (expected && globalThis.crypto?.subtle) {
    const digest = await crypto.subtle.digest('SHA-256', await blob.arrayBuffer())
    const actual = Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('')
    if (expected !== actual) {
      throw new Error('integrity')
    }
  }
  signal.throwIfAborted()
  return URL.createObjectURL(blob)
}

export function message (error) {
  if (error?.message === 'integrity' || error?.status === 409) {
    return 'conflict'
  }
  if (error?.status === 422) {
    return 'invalid'
  }
  return 'failed'
}
