/**
 * Office Mail Connector - Admin Scripts v1.1.2
 */

(function($) {
    'use strict';

    $(document).ready(function() {

        // Dynamic populate assign dropdown
        $('#mb-assign-type').on('change', function() {
            var type = $(this).val();
            var $target = $('#mb-assign-target');

            $target.prop('disabled', true).html('<option>Loading...</option>');

            $.ajax({
                url: omc_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'omc_get_users_roles',
                    nonce: omc_ajax.nonce,
                    type: type
                },
                success: function(response) {
                    if (response.success && response.items) {
                        var html = '<option value="">-- Select ' + (type === 'user' ? 'User' : 'Role') + ' --</option>';
                        response.items.forEach(function(item) {
                            html += '<option value="' + item.id + '">' + item.name + '</option>';
                        });
                        $target.html(html).prop('disabled', false);
                    }
                },
                error: function() {
                    $target.html('<option>Error loading</option>').prop('disabled', false);
                }
            });
        });

        // Test connection button: the server tests every mailbox with its stored credentials
        $('#omc-test-all').on('click', function(e) {
            e.preventDefault();
            var $btn = $(this);
            $btn.text('Testing...').prop('disabled', true);
            $.post(omc_ajax.ajax_url, {action: 'omc_test_connection', nonce: omc_ajax.nonce}, function(response) {
                if (!response || !response.results) {
                    alert('Error: ' + ((response && response.error) || 'Test failed'));
                    return;
                }
                alert(response.results.map(function(r) {
                    return (r.ok ? 'OK      ' : 'FAILED  ') + r.name + ' <' + r.email + '>' + (r.ok ? '' : ' - ' + r.error);
                }).join('\n') || 'No mailboxes yet.');
            }).always(function() {
                $btn.text('Test All Connections').prop('disabled', false);
            });
        });

        // Fetch inbox
        $('.omc-fetch-inbox').on('click', function(e) {
            e.preventDefault();
            var mailboxId = $(this).data('mailbox');
            var $btn = $(this);

            $btn.text('Loading...').prop('disabled', true);

            $.ajax({
                url: omc_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'omc_fetch_inbox',
                    nonce: omc_ajax.nonce,
                    mailbox_id: mailboxId
                },
                success: function(response) {
                    if (response.messages) {
                        var html = '<table class="widefat"><thead><tr><th>From</th><th>Subject</th><th>Date</th><th>Actions</th></tr></thead><tbody>';
                        response.messages.forEach(function(msg) {
                            html += '<tr class="' + (msg.unread ? 'unread' : '') + '">';
                            html += '<td>' + msg.from + '</td>';
                            html += '<td>' + msg.subject + '</td>';
                            html += '<td>' + msg.date + '</td>';
                            html += '<td><button class="button omc-read-email" data-id="' + msg.id + '">Read</button></td>';
                            html += '</tr>';
                        });
                        html += '</tbody></table>';
                        $('#omc-inbox-' + mailboxId).html(html);
                    }
                    $btn.text('Refresh Inbox').prop('disabled', false);
                }
            });
        });

        // Send email form
        $('#omc-send-form, #omc-reply-form').on('submit', function(e) {
            e.preventDefault();
            var $form = $(this);
            var data = $form.serialize();

            $.ajax({
                url: omc_ajax.ajax_url,
                type: 'POST',
                data: data + '&action=omc_send_mail&nonce=' + omc_ajax.nonce,
                success: function(response) {
                    if (response.success) {
                        alert('Email sent successfully!');
                        $form[0].reset();
                    } else {
                        alert('Error: ' + (response.error || 'Failed to send'));
                    }
                }
            });
        });

        // Inbox viewer interactions
        $(document).on('click', '.omc-reply-btn', function() {
            var from = $(this).data('from');
            var subject = $(this).data('subject');
            $('#reply-to').val(from);
            $('#reply-to-display').val(from);
            $('#reply-subject').val(subject);
            $('.omc-reply-form').slideDown();
        });

        $(document).on('click', '.omc-cancel-reply', function() {
            $('.omc-reply-form').slideUp();
        });

        $(document).on('click', '.omc-compose-btn', function() {
            alert('Compose feature: Use the mailbox settings page to send new emails.');
        });

        $(document).on('click', '.omc-refresh-inbox', function() {
            var mailboxId = $(this).data('mailbox');
            $(this).text('Refreshing...').prop('disabled', true);
            location.reload();
        });

    });

})(jQuery);
