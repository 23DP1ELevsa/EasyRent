const title = document.querySelector('#offline-title')
const detail = document.querySelector('#offline-detail')
const retry = document.querySelector('#offline-retry')

retry.hidden = false
retry.addEventListener('click', () => location.reload())

const translations = {
  en: ['No internet connection', 'Check your connection and try again.', 'Try again'],
  ru: ['Нет подключения к интернету', 'Проверьте соединение и повторите попытку.', 'Повторить попытку'],
}

try {
  const locale = localStorage.getItem('easy-rent-locale')
  if (Object.hasOwn(translations, locale)) {
    const [heading, description, action] = translations[locale]
    document.documentElement.lang = locale
    title.textContent = heading
    detail.textContent = description
    retry.textContent = action
  }
  document.documentElement.dataset.theme = localStorage.getItem('theme-mode') === 'dark' ? 'dark' : 'light'
} catch {
  // The default language and theme also work when storage is disabled.
}
