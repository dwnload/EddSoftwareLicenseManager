/* global EddLicenseManager */
(() => {
  'use strict'

  const BUTTON_SELECTOR = '.EddSoftwareLicenseManagerButton'
  const CONTAINER_SELECTOR = '.EddSoftwareLicenseManager'
  const MESSAGE_SELECTOR = '.EddSoftwareLicenseManagerMessage'
  const CHECK_LICENSE = 'check_license'

  const setMessage = (container, html) => {
    const message = container?.querySelector(MESSAGE_SELECTOR)
    if (message) {
      message.innerHTML = html
    }
  }

  document.addEventListener('click', async (event) => {
    const button = event.target.closest(BUTTON_SELECTOR)
    if (!button || button.disabled) {
      return
    }

    event.preventDefault()
    const container = button.closest(CONTAINER_SELECTOR)
    const { action, plugin_id: pluginId } = button.dataset
    const input = document.querySelector(`input[name$="[${CSS.escape(pluginId)}]"]`)

    if (!input || input.value.trim() === '') {
      return
    }

    // The button doesn't submit the form, so run the field's constraint validation (e.g. `pattern`) ourselves.
    if (!input.reportValidity()) {
      return
    }

    const spinner = document.createElement('span')
    spinner.className = 'spinner is-active'
    button.disabled = true
    button.after(spinner)
    setMessage(container, '')

    try {
      const response = await fetch(EddLicenseManager.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: new URLSearchParams({
          action: EddLicenseManager.action,
          license_key: input.value,
          nonce: EddLicenseManager.nonce,
          plugin_action: action,
          plugin_id: pluginId
        })
      })
      const json = await response.json()

      if (!json.success) {
        setMessage(container, EddLicenseManager.error)
        return
      }

      if (action === CHECK_LICENSE) {
        setMessage(container, json.data)
        return
      }

      document.getElementById('submit')?.click()
    } catch {
      setMessage(container, EddLicenseManager.error)
    } finally {
      spinner.remove()
      button.disabled = false
    }
  })
})()
