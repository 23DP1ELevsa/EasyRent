<template>
  <div class="site-content-body">
    <template v-for="(block, index) in blocks" :key="index">
      <component :is="heading" v-if="block.type === 'heading'">{{ block.text }}</component>
      <component :is="block.type" v-else-if="block.items">
        <li v-for="(item, position) in block.items" :key="position">{{ item }}</li>
      </component>
      <p v-else>{{ block.text }}</p>
    </template>
  </div>
</template>

<script setup>
  import { computed } from 'vue'

  const props = defineProps({
    body: { type: String, required: true },
    heading: { type: String, default: 'h2' },
  })

  // Keep the text in Vue interpolation, including any pasted HTML or URLs.
  const blocks = computed(() => {
    const result = []
    let active
    for (const raw of props.body.split('\n')) {
      const line = raw.trim()
      if (!line) {
        active = undefined
        continue
      }
      const match = /^(##|-|\d+\.)\s+(.+)$/.exec(line)
      const type = match ? { '##': 'heading', '-': 'ul' }[match[1]] ?? 'ol' : 'p'
      const value = match?.[2] ?? line
      if (type !== 'heading' && active?.type === type) {
        if (active.items) active.items.push(value)
        else active.text += `\n${value}`
      } else {
        active = ['ul', 'ol'].includes(type) ? { type, items: [value] } : { type, text: value }
        result.push(active)
      }
    }
    return result
  })
</script>

<style scoped>
  .site-content-body { display: grid; gap: 14px; line-height: 1.75; overflow-wrap: anywhere; }
  :is(h2,h3) { margin-top: 12px; font-size: clamp(1.13rem, 3vw, 1.45rem); line-height: 1.35; }
  :is(h2,h3):first-child { margin-top: 0; }
  p { white-space: pre-line; }
  ul, ol { padding-inline-start: 1.65rem; }
  li + li { margin-top: 9px; }
</style>
