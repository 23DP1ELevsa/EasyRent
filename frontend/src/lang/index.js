import admin from '@/lang/admin'
import en from '@/lang/en'
import lv from '@/lang/lv'
import rental from '@/lang/rental'

import ru from '@/lang/ru'
import turnstile from '@/lang/turnstile'
import vehicleListing from '@/lang/vehicleListing'

export const messages = {
  lv: { ...lv, rental: rental.lv, ...vehicleListing.lv, admin: admin.lv, turnstile: turnstile.lv },
  ru: { ...ru, rental: rental.ru, ...vehicleListing.ru, admin: admin.ru, turnstile: turnstile.ru },
  en: { ...en, rental: rental.en, ...vehicleListing.en, admin: admin.en, turnstile: turnstile.en },
}
