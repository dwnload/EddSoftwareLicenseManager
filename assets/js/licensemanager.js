/* global jQuery, ajaxurl, EddLicenseManager */
(function ($) {
  'use strict'

  $(document).ready(function () {
    $('a[id^="EddSoftwareLicenseManagerButton"]:not(.disabled)').on('click', function (e) {
      e.preventDefault()
      const $this = $(this)
      const $element = $('input[name$="[' + $this.data('plugin_id') + ']"]')

      if ($this.attr('disabled') === 'disabled' || $element.val().length === 0) {
        return
      }

      $.ajax({
        method: 'POST',
        url: ajaxurl,
        data: {
          action: EddLicenseManager.action,
          license_key: $element.val(),
          nonce: EddLicenseManager.nonce,
          plugin_action: $this.data('action'),
          plugin_id: $this.data('plugin_id')
        },
        beforeSend: function () {
          $this.attr('disabled', true)
          $('<img class="EddLicenseLoader" src="' + EddLicenseManager.loading + '" height="16" width="16">').insertAfter($this)
        },
        success: function (response) {
          if (typeof response.success !== 'undefined' && response.success) {
            if ($this.data('action') === 'check_license') {
              $this.closest('.EddSoftwareLicenseManager').next().html(response.data)
              return
            }
            $('input#submit').trigger('click')
          }
        },
        error: function (jqXHR, textStatus, errorThrown) {
          window.alert(errorThrown || textStatus)
        },
        complete: function () {
          $this.next('img.EddLicenseLoader').remove()
          $this.removeAttr('disabled')
        }
      })
    })
  })
}(jQuery))
