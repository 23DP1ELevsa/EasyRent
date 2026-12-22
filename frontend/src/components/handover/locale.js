import { computed } from 'vue'
import messages from '@/lang/handover'
import returnAct from '@/lang/returnAct'
import { useLocale } from '@/stores/locale'

export function useHandoverLocale (returning = false) {
  const { t, locale } = useLocale()
  const h = computed(() => {
    const shared = messages[locale.value]
    if (!returning) {
      return shared
    }
    const copy = returnAct[locale.value]
    return { ...shared, ...copy, activity: { ...shared.activity, receive: copy.received, completed: copy.completed } }
  })
  return { t, h, locale }
}
