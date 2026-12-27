<template>
  <nav v-for="(links, group) in informationGroups" :key="group" :aria-label="t(`content.groups.${group}`)">
    <h2>{{ t(`content.groups.${group}`) }}</h2>
    <RouterLink
      v-for="link in links"
      :key="link"
      :to="contentDestinations[link] ?? contentPath(link)"
      @click="$emit('navigate')"
    >{{ t(`content.pages.${link}`) }}</RouterLink>
  </nav>
</template>

<script setup>
  import { contentDestinations, contentPath, informationGroups } from '@/router/content'
  import { useLocale } from '@/stores/locale'

  defineEmits(['navigate'])
  const { t } = useLocale()
</script>

<style scoped>
  nav { display: flex; flex-direction: column; align-items: flex-start; gap: var(--information-link-gap, 8px); min-width: 0; }
  h2 { margin: 0 0 4px; font-size: .75rem; text-transform: uppercase; letter-spacing: .1em !important; font-weight: 800; color: var(--information-heading, var(--er-primary-strong)); }
  a { max-width: 100%; color: inherit; text-decoration: none; font-size: .875rem; line-height: 1.6; overflow-wrap: anywhere; transition: color .18s; }
  a:hover, a[aria-current='page'] { color: var(--information-heading, var(--er-primary-strong)); text-decoration: underline; }
</style>
