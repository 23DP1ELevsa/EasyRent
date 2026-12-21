import admin from '@/lang/admin'
import calendar from '@/lang/calendar'
import dashboard from '@/lang/dashboard'
import en from '@/lang/en'
import identity from '@/lang/identity'
import insurance from '@/lang/insurance'
import lv from '@/lang/lv'
import payment from '@/lang/payment'
import rental from '@/lang/rental'

import ru from '@/lang/ru'
import turnstile from '@/lang/turnstile'
import vehicleListing from '@/lang/vehicleListing'

export const messages = {
  lv: { ...lv, insurance: insurance.lv, identity: identity.lv, dashboard: dashboard.lv, calendar: calendar.lv, rental: rental.lv, payment: payment.lv, ...vehicleListing.lv, admin: admin.lv, turnstile: turnstile.lv },
  ru: { ...ru, insurance: insurance.ru, identity: identity.ru, dashboard: dashboard.ru, calendar: calendar.ru, rental: rental.ru, payment: payment.ru, ...vehicleListing.ru, admin: admin.ru, turnstile: turnstile.ru },
  en: { ...en, insurance: insurance.en, identity: identity.en, dashboard: dashboard.en, calendar: calendar.en, rental: rental.en, payment: payment.en, ...vehicleListing.en, admin: admin.en, turnstile: turnstile.en },
}
