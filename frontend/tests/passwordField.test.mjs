import assert from 'node:assert/strict'
import { readdir, readFile } from 'node:fs/promises'
import { test } from 'node:test'
import { parse } from 'vue/compiler-sfc'

test('all password fields share the accessible component and preserve autocomplete', async () => {
  const root = new URL('../src/', import.meta.url)
  const found = {}
  for (const file of await readdir(root, { recursive: true })) {
    if (!file.endsWith('.vue') || file.endsWith('PasswordField.vue')) {
      continue
    }
    const { descriptor } = parse(await readFile(new URL(file.replaceAll('\\', '/'), root), 'utf8'))
    const template = descriptor.template?.content || ''
    assert.doesNotMatch(template, /\btype=["']password["']/)
    for (const [field] of template.matchAll(/<PasswordField\b[^>]+/g)) {
      const model = field.match(/v-model="([^"]+)"/)[1]
      assert.match(field, /\bname="(?:current_password|password(?:_confirmation)?)"/)
      found[model] = field.match(/autocomplete="([^"]+)"/)[1]
    }
  }
  assert.deepEqual(found, {
    'login.password': 'current-password', 'linkPassword': 'current-password', 'deletionPassword': 'current-password',
    'form.currentPassword': 'current-password',
    'reg.password': 'new-password', 'reg.password_confirmation': 'new-password', 'form.password': 'new-password',
    'password': 'new-password', 'confirmation': 'new-password',
  })
})
