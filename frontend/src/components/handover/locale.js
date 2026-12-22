import { computed } from 'vue'
import messages from '@/lang/handover'
import { useLocale } from '@/stores/locale'

export function useHandoverLocale () {
  const { t, locale } = useLocale()
  return { t, h: computed(() => messages[locale.value]) }
}
