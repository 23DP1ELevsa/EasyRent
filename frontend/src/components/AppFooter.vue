<template>
  <footer class="site-footer">
    <div class="site-footer__grid">
      <div class="site-footer__intro">
        <RouterLink aria-label="EasyRent" class="site-footer__brand" :to="HOME_ROUTE"><BrandLogo /></RouterLink>
        <p>{{ t('app.footer.summary') }}</p>
        <a
          aria-label="EasyRent GitHub"
          class="site-footer__github"
          href="https://github.com/23DP1ELevsa/EasyRent"
          rel="noopener noreferrer"
          target="_blank"
        ><v-icon size="21">mdi-github</v-icon><span>GitHub</span><v-icon size="14">mdi-arrow-top-right</v-icon></a>
      </div>
      <SiteInformationLinks />
    </div>
    <div class="site-footer__copyright">© {{ year }} EasyRent</div>
  </footer>
</template>

<script setup>
  import BrandLogo from '@/components/BrandLogo.vue'
  import SiteInformationLinks from '@/components/SiteInformationLinks.vue'
  import { HOME_ROUTE } from '@/router/paths'
  import { useLocale } from '@/stores/locale'

  const { t } = useLocale()
  const year = new Date().getFullYear()
</script>

<style scoped>
.site-footer { --information-heading: var(--er-primary); --information-link-gap: 12px; background: var(--er-night); color: var(--er-night-text); }
.site-footer__grid { max-width: var(--er-content-width); margin: auto; padding: 56px 20px; display: grid; grid-template-columns: 1.25fr repeat(4, minmax(0, 1fr)); gap: clamp(20px, 3vw, 40px); }
.site-footer__brand { display: inline-flex; text-decoration: none; margin-bottom: 20px; }
.site-footer__intro p { max-width: 280px; color: var(--er-night-muted); font-size: .875rem; line-height: 1.8; }
.site-footer__github:hover { color: var(--er-primary); }
.site-footer__github { display: inline-flex; align-items: center; gap: 8px; text-decoration: none; font-size: .75rem; margin-top: 20px; transition: color .18s; }
.site-footer__copyright { border-top: 1px solid var(--er-night-border); padding: 22px 20px; text-align: center; color: var(--er-night-muted); font-size: .75rem; }
@media (max-width: 959px) { .site-footer__grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 32px 20px; padding-block: 40px; } .site-footer__intro { grid-column: 1 / -1; } }
</style>
