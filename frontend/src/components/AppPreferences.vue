<template>
  <v-dialog v-model="open" :aria-label="t('app.settings')" max-width="380" scrollable>
    <template #activator="{ props }">
      <v-btn
        v-bind="props"
        :aria-label="t('app.settings')"
        class="app-settings"
        icon="mdi-cog-outline"
        size="44"
        :title="t('app.settings')"
        variant="text"
      />
    </template>
    <v-card class="preferences">
      <header>
        <h2>{{ t('app.settings') }}</h2>
        <v-btn
          :aria-label="t('map.closePanel')"
          icon="mdi-close"
          size="44"
          variant="text"
          @click="open = false"
        />
      </header>
      <v-card-text class="preferences-body">
        <fieldset>
          <legend>{{ t('app.language.select') }}</legend>
          <button
            v-for="language in supportedLanguages"
            :key="language.code"
            :aria-pressed="language.code === locale"
            :lang="language.code"
            type="button"
            @click="setLocale(language.code)"
          >
            <span>{{ language.code.toUpperCase() }}</span>
            {{ language.nativeName }}
            <v-icon v-if="language.code === locale" icon="mdi-check" size="20" />
          </button>
        </fieldset>
        <fieldset>
          <legend>{{ t('app.appearance') }}</legend>
          <button
            v-for="mode in ['light', 'dark']"
            :key="mode"
            :aria-pressed="mode === themeMode"
            :data-mode="mode"
            type="button"
            @click="applyTheme(mode)"
          >
            <v-icon :icon="mode === 'light' ? 'mdi-weather-sunny' : 'mdi-weather-night'" size="20" />
            {{ t(`app.theme.${mode}`) }}
            <v-icon v-if="mode === themeMode" icon="mdi-check" size="20" />
          </button>
        </fieldset>
        <details class="preferences-information">
          <summary>{{ t('content.menu') }}</summary>
          <div class="preferences-information-links">
            <SiteInformationLinks @navigate="open = false" />
          </div>
        </details>
      </v-card-text>
    </v-card>
  </v-dialog>
</template>

<script setup>
  import { inject, ref } from 'vue'
  import SiteInformationLinks from '@/components/SiteInformationLinks.vue'
  import { useLocale } from '@/stores/locale'

  const { themeMode, applyTheme } = inject('easyRentAppearance')
  const { t, locale, supportedLanguages, setLocale } = useLocale()
  const open = ref(false)
</script>

<style scoped>
.app-settings { color: inherit; }
.preferences { padding-block: 14px 20px; }
header { display: flex; align-items: center; justify-content: space-between; padding-inline: 20px; }
.preferences-body { padding: 0 20px !important; }
h2 { font-size: 1.3rem; }
fieldset { margin-top: 16px; border: 0; min-width: 0; }
legend { margin-bottom: 6px; color: var(--er-text-muted); font-weight: 700; font-size: .86rem; }
fieldset button { display: grid; grid-template-columns: 24px 1fr 20px; align-items: center; gap: 10px; min-height: 48px; width: 100%; padding: 6px 12px; text-align: start; font-weight: 700; font-size: .93rem; border-radius: var(--er-radius-md); }
fieldset button span { font-size: .78rem; }
fieldset button:hover { background: var(--er-bg-soft); }
fieldset button[aria-pressed='true'] { background: var(--er-primary-soft); color: var(--er-secondary); }
.preferences-information { margin-top: 16px; border-top: 1px solid var(--er-stroke); }
.preferences-information summary { min-height: 44px; align-content: center; cursor: pointer; font-weight: 750; }
.preferences-information-links { display: grid; gap: 20px; padding-block: 8px; }
.preferences-information-links :deep(a) { min-height: 40px; align-content: center; }
</style>
