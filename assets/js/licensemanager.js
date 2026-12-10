/* global EddLicenseManager */
(() => {
  'use strict'

  const BUTTON_SELECTOR = '.EddSoftwareLicenseManagerButton'
  const CONTAINER_SELECTOR = '.EddSoftwareLicenseManager'
  const MESSAGE_SELECTOR = '.EddSoftwareLicenseManagerMessage'
  const STATUS_SELECTOR = '.license-status'
  const EXPIRES_SELECTOR = '.EddSoftwareLicenseManagerExpires'
  const WARNING_SELECTOR = '.dashicons-warning'
  const CHECK_LICENSE = 'check_license'
  const CLEAR = 'clear'

  const getInput = (pluginId) => document.querySelector(`input[name$="[${CSS.escape(pluginId)}]"]`)

  // Every license key input on the page, found through its buttons.
  const getInputs = () => [...new Set(
    [...document.querySelectorAll(BUTTON_SELECTOR)].map((button) => getInput(button.dataset.plugin_id))
  )].filter(Boolean)

  const isDirty = () => getInputs().some((input) => input.value !== input.defaultValue)

  const setMessage = (container, html) => {
    const message = container?.querySelector(MESSAGE_SELECTOR)
    if (message) {
      message.innerHTML = html
    }
  }

  const setStatus = (container, status) => {
    const element = container?.querySelector(STATUS_SELECTOR)
    if (element && status) {
      element.className = `${STATUS_SELECTOR.slice(1)} ${status}`
      element.textContent = status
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
    const input = getInput(pluginId)

    if (!input) {
      return
    }

    if (action === CLEAR) {
      // Clearing removes the stored license data, so make sure it's intended.
      if (!window.confirm(EddLicenseManager.confirmClear)) {
        return
      }
    } else {
      if (input.value.trim() === '') {
        return
      }

      // The button doesn't submit the form, so run the field's constraint validation (e.g. `pattern`) ourselves.
      if (!input.reportValidity()) {
        return
      }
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
        setMessage(container, json.data?.message ?? EddLicenseManager.error)
        return
      }

      if (action === CLEAR) {
        input.value = ''
        container?.querySelector(EXPIRES_SELECTOR)?.remove()
        container?.querySelector(WARNING_SELECTOR)?.remove()
        button.remove()
      }

      setStatus(container, json.data.status)
      // These actions don't save the form; remind the user to save the key (or its removal) themselves.
      const saveReminder = action === CLEAR ? EddLicenseManager.saveChangesClear : EddLicenseManager.saveChanges
      const reminder = action !== CHECK_LICENSE && isDirty() ? ` ${saveReminder}` : ''
      setMessage(container, `${json.data.message}${reminder}`)
    } catch {
      setMessage(container, EddLicenseManager.error)
    } finally {
      spinner.remove()
      button.disabled = false
    }
  })

  // Warn before leaving the page with an unsaved license key; saving the form clears the warning.
  let isSubmitting = false
  document.addEventListener('submit', () => {
    isSubmitting = true
  })
  window.addEventListener('beforeunload', (event) => {
    if (!isSubmitting && isDirty()) {
      event.preventDefault()
      event.returnValue = ''
    }
  })
})()
