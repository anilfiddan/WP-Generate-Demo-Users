(function ($) {
    'use strict';

    $(function () {
        var $generateButton = $('#wp-gdu-generate-now');
        var $startCommentsButton = $('#wp-gdu-start-comments');
        var $result = $('#wp-gdu-generate-result');
        var $contextField = $('#wp-gdu-comment-context');

        function triggerGeneration($btn, intent) {
            if (! $btn.length) {
                return;
            }

            var $label = $btn.find('.wp-gdu-button-label');
            var labelTarget = $label.length ? $label : $btn;
            var originalText = $btn.data('original-text');
            if (! originalText) {
                originalText = labelTarget.text();
                $btn.data('original-text', originalText);
            }

            $btn.prop('disabled', true).addClass('is-busy');
            labelTarget.text('• • •');
            $result.removeClass('notice notice-error notice-success').empty();

            $.post(
                WP_GDU.ajaxUrl,
                {
                    action: 'wp_gdu_generate',
                    nonce: WP_GDU.nonce,
                    intent: intent || 'users'
                }
            )
                .done(function (response) {
                    var message = WP_GDU.successMessage;

                    if (response && response.data && response.data.data) {
                        var users = response.data.data.users || [];
                        var comments = response.data.data.comments || [];
                        message += ' Toplam ' + users.length + ' kullanıcı ve ' + comments.length + ' yorum üretildi.';
                    }

                    $result
                        .addClass('notice notice-success')
                        .text(message);
                })
                .fail(function (xhr) {
                    var text = WP_GDU.errorMessage;
                    if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                        text = xhr.responseJSON.data.message;
                    }

                    $result
                        .addClass('notice notice-error')
                        .text(text);
                })
                .always(function () {
                    $btn.prop('disabled', false).removeClass('is-busy');
                    labelTarget.text(originalText);
                });
        }

        $generateButton.on('click', function () {
            triggerGeneration($generateButton, 'users');
        });

        $startCommentsButton.on('click', function () {
            triggerGeneration($startCommentsButton, 'comments');
        });

        $(document).on('click', '.wp-gdu-fill-context', function () {
            if (! $contextField.length) {
                return;
            }

            var data = $(this).data('context');
            if (! data) {
                return;
            }

            var current = $contextField.val();
            var glue = current ? '\n\n' : '';
            $contextField.val((current || '') + glue + data).trigger('change');
        });
    });
})(jQuery);
