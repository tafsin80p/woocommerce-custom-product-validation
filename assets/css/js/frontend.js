/**
 * Custom Product Validation - Frontend JavaScript
 */

(function ($) {
    'use strict';

    $(document).ready(function () {
        // Handle both widgets
        const $input = $('#cpv-validation-input, #icon-coa-input');
        const $button = $('#cpv-validation-btn, #icon-coa-verify-btn');
        const $message = $('#cpv-message, #icon-coa-message');
        const $wrapper = $('.cpv-validation-wrapper, .icon-coa-form');
        const $popup = $('#cpv-shared-popup');
        const $popupClose = $('.cpv-popup-close, .cpv-popup-overlay');
        const prefix = $input.data('prefix') || '';
        const successUrl = $wrapper.data('success-url') || '';
        const errorUrl = $wrapper.data('error-url') || '';

        // Close popup handlers
        $popupClose.on('click', function () {
            closePopup();
        });

        // Close popup on Escape key
        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' && $popup.is(':visible')) {
                closePopup();
            }
        });

        // Initialize input with prefix
        $input.each(function() {
            var $thisInput = $(this);
            var thisPrefix = $thisInput.data('prefix') || '';
            if (thisPrefix) {
                $thisInput.val(thisPrefix);

                // Prevent deleting the prefix
                $thisInput.on('keydown', function (e) {
                    const value = $thisInput.val();
                    const cursorPos = this.selectionStart;

                    // Prevent backspace/delete if it would remove the prefix
                    if ((e.key === 'Backspace' && cursorPos <= thisPrefix.length) ||
                        (e.key === 'Delete' && cursorPos < thisPrefix.length)) {
                        e.preventDefault();
                    }
                });

                // Ensure prefix is always there on input
                $thisInput.on('input', function () {
                    const value = $thisInput.val();
                    if (!value.startsWith(thisPrefix)) {
                        $thisInput.val(thisPrefix);
                        // Set cursor position after prefix
                        this.setSelectionRange(thisPrefix.length, thisPrefix.length);
                    }
                });

                // Set cursor after prefix when clicked
                $thisInput.on('click focus', function () {
                    const cursorPos = this.selectionStart;
                    if (cursorPos < thisPrefix.length) {
                        this.setSelectionRange(thisPrefix.length, thisPrefix.length);
                    }
                });

                // Prevent selection of prefix
                $thisInput.on('select', function () {
                    const start = this.selectionStart;
                    const end = this.selectionEnd;
                    if (start < thisPrefix.length) {
                        this.setSelectionRange(Math.max(start, thisPrefix.length), Math.max(end, thisPrefix.length));
                    }
                });
            }
        });

        // Validate on button click
        $button.on('click', function () {
            validateProduct($(this).closest('.cpv-validation-wrapper, .icon-coa-form'));
        });

        // Validate on Enter key press
        $input.on('keypress', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                validateProduct($(this).closest('.cpv-validation-wrapper, .icon-coa-form'));
            }
        });

        /**
         * Validate product ID via AJAX
         */
        function validateProduct($activeWrapper) {
            const $activeInput = $activeWrapper.find('input');
            const $activeMessage = $activeWrapper.find('.cpv-message, .icon-coa-message');
            const activePrefix = $activeInput.data('prefix') || '';
            const activeSuccessUrl = $activeWrapper.data('success-url') || '';
            const activeErrorUrl = $activeWrapper.data('error-url') || '';
            
            let validationId = $activeInput.val().trim();

            // Clear previous messages
            $activeMessage.removeClass('cpv-error cpv-success').hide();

            // Validation
            if (!validationId || validationId === activePrefix || validationId.length <= activePrefix.length) {
                showMessage($activeMessage, 'Please enter a validation ID.', 'error');
                return;
            }

            // Show loading screen
            showLoadingScreen();

            // AJAX request
            $.ajax({
                url: cpvAjax.ajax_url,
                type: 'POST',
                data: {
                    action: 'validate_product_id',
                    nonce: cpvAjax.nonce,
                    validation_id: validationId
                },
                success: function (response) {
                    if (response.success) {
                        // Redirect to success page or show popup
                        if (activeSuccessUrl) {
                            // Add validation data to URL
                            const url = new URL(activeSuccessUrl, window.location.origin);
                            url.searchParams.append('verified', 'true');
                            url.searchParams.append('validation_id', validationId);
                            url.searchParams.append('product_name', response.data.product_name);
                            window.location.href = url.toString();
                        } else {
                            // Show success popup
                            showSuccessPopup(response.data);
                            $activeInput.val(activePrefix); // Reset to just prefix
                        }
                    } else {
                        // Redirect to error page or show error message
                        if (activeErrorUrl) {
                            const url = new URL(activeErrorUrl, window.location.origin);
                            url.searchParams.append('verified', 'false');
                            url.searchParams.append('validation_id', validationId);
                            window.location.href = url.toString();
                        } else {
                            showMessage($activeMessage, response.data.message, 'error');
                        }
                    }
                },
                error: function () {
                    showMessage($activeMessage, 'An error occurred. Please try again.', 'error');
                },
                complete: function () {
                    // Hide loading screen
                    hideLoadingScreen();
                }
            });
        }

        /**
         * Show message
         */
        function showMessage($msgEl, message, type) {
            $msgEl
                .removeClass('cpv-error cpv-success')
                .addClass('cpv-' + type)
                .html(message)
                .slideDown(300);

            // Auto-hide after 5 seconds for error messages
            if (type === 'error') {
                setTimeout(function () {
                    $msgEl.slideUp(300);
                }, 5000);
            }
        }

        /**
         * Show success popup
         */
        function showSuccessPopup(data) {
            $('#cpv-popup-validation-id').text(data.validation_id);
            $('#cpv-popup-product-name').text(data.product_name);

            // Set product image if available
            if (data.product_image) {
                $('#cpv-popup-product-image')
                    .attr('src', data.product_image)
                    .attr('alt', data.product_name)
                    .show();
            } else {
                $('#cpv-popup-product-image').hide();
            }

            // Clear previous custom fields
            $('#cpv-popup-custom-fields').empty();

            // Show custom fields dynamically
            if (data.custom_fields && Object.keys(data.custom_fields).length > 0) {
                $.each(data.custom_fields, function (key, field) {
                    if (field.value) {
                        const fieldHtml = `
                            <div class="cpv-popup-detail-box" id="cpv-detail-${key}-box">
                                <div class="cpv-popup-detail-icon">
                                    <span class="dashicons dashicons-admin-generic"></span>
                                </div>
                                <div class="cpv-popup-detail-content">
                                    <div class="cpv-popup-detail-label">${(function () { var l = String(field.label || '').replace(/\s*:\s*$/, '').trim(); return l ? l.toUpperCase() + ':' : ''; })()}</div>
                                    <div class="cpv-popup-detail-value" id="cpv-popup-${key}">${field.value}</div>
                                </div>
                            </div>
                        `;
                        $('#cpv-popup-custom-fields').append(fieldHtml);
                    }
                });
            }

            // Show autograph if available (for backward compatibility)
            if (data.autograph) {
                $('#cpv-popup-autograph').text(data.autograph);
                $('#cpv-detail-autograph-box').show();
            } else {
                $('#cpv-detail-autograph-box').hide();
            }

            // Show date if available (for backward compatibility)
            if (data.date) {
                $('#cpv-popup-date').text(data.date);
                $('#cpv-detail-date-box').show();
            } else {
                $('#cpv-detail-date-box').hide();
            }

            // Show event if available
            if (data.event) {
                $('#cpv-popup-event').text(data.event);
                $('#cpv-detail-event-box').show();
            } else {
                $('#cpv-detail-event-box').hide();
            }

            $popup.addClass('cpv-popup-open').fadeIn(300);
            $('body, html').addClass('cpv-popup-active');
        }

        /**
         * Close popup
         */
        function closePopup() {
            $popup.removeClass('cpv-popup-open').fadeOut(300);
            $('body, html').removeClass('cpv-popup-active');
        }

        /**
         * Show loading screen
         */
        function showLoadingScreen() {
            $('#cpv-shared-loading').css('display', 'flex').hide().fadeIn(300);
            $('body, html').addClass('cpv-popup-active');
        }

        /**
         * Hide loading screen
         */
        function hideLoadingScreen() {
            $('#cpv-shared-loading').fadeOut(300);
            if (!$popup.hasClass('cpv-popup-open')) {
                $('body, html').removeClass('cpv-popup-active');
            }
        }
    });

})(jQuery);
